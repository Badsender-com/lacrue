<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Reputation\DnsLookup;
use App\Domain\Reputation\DomainChecker;
use App\Domain\Reputation\DomainNames;
use App\Domain\Reputation\ListedDomains;
use App\Domain\Reputation\ReputationList;
use App\Enums\FollowStatus;
use App\Mail\DomainReputationAlert;
use App\Models\Article;
use App\Models\DomainCheck;
use App\Models\Feed;
use App\Models\Media;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Vérifie à l'avance, sur les listes de réputation, les domaines vers lesquels les lettres
 * peuvent renvoyer (T37, ADR 047) : articles récents, sites, infolettres et flux des médias.
 * La composition lit seulement le résultat gardé en base.
 */
final class CheckDomains extends Command
{
    protected $signature = 'lacrue:check-domains {--all : revérifier tous les domaines, même vérifiés récemment}';

    protected $description = 'Vérifie les domaines des articles et des médias sur les listes de réputation (spam, hameçonnage)';

    public function handle(DnsLookup $dns): int
    {
        $checker = DomainChecker::fromConfig($dns);
        if (! $checker->enabled()) {
            $this->info('Aucune liste de réputation configurée : rien à vérifier.');

            return self::SUCCESS;
        }

        $now = Carbon::now();
        $this->remember($this->domains($now), $now);

        $ttl = max(1, (int) config('lacrue.reputation.ttl_hours'));
        $retry = max(5, (int) config('lacrue.reputation.retry_minutes'));
        $due = DomainCheck::query()
            ->when(! $this->option('all'), fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', $now->copy()->subHours($ttl)))
                ->where(fn ($q) => $q->whereNull('failed_at')->orWhere('failed_at', '<', $now->copy()->subMinutes($retry))))
            ->orderByRaw('checked_at is not null')
            ->orderBy('checked_at')
            ->limit(max(1, (int) config('lacrue.reputation.per_pass')))
            ->get();

        $deadline = microtime(true) + max(10, (int) config('lacrue.reputation.pass_seconds'));
        $checked = $unknown = 0;
        $newlyListed = $cleared = [];
        foreach ($due as $check) {
            if (microtime(true) > $deadline) {
                break;
            }
            $verdict = $checker->check($check->domain);
            $wasListed = $check->isListed();
            $checked++;

            if ($verdict->complete()) {
                $check->forceFill(['listed_on' => $verdict->listedOn ?: null, 'checked_at' => Carbon::now(), 'failed_at' => null]);
            } else {
                // Une liste n'a pas répondu : on garde ce qu'elle disait avant, et on réessaie plus tard.
                $unknown++;
                $kept = array_values(array_intersect($check->listed_on ?? [], $verdict->unknown));
                $check->forceFill(['listed_on' => array_values(array_unique([...$verdict->listedOn, ...$kept])) ?: null, 'failed_at' => Carbon::now()]);
            }
            $check->listed_since = $check->isListed() ? ($check->listed_since ?? Carbon::now()) : null;
            $check->save();

            if ($check->isListed() && ! $wasListed) {
                $newlyListed[] = $check;
                Log::warning('Domaine inscrit sur une liste de réputation : ses liens sortent des lettres', ['domain' => $check->domain, 'lists' => $check->listed_on]);
            } elseif ($wasListed && ! $check->isListed()) {
                $cleared[] = $check;
                Log::info('Domaine retiré des listes de réputation : ses liens reviennent dans les lettres', ['domain' => $check->domain]);
            }
        }

        $this->alertTeam($newlyListed, $cleared);

        $forgotten = DomainCheck::query()->where('seen_at', '<', $now->copy()->subDays(max(1, (int) config('lacrue.reputation.forget_days'))))->delete();
        if ($unknown > 0) {
            Log::warning('Listes de réputation : certaines n’ont pas répondu, nouvel essai plus tard', ['domains' => $unknown]);
        }

        $this->info(sprintf('%d domaine(s) vérifié(s), %d sans réponse complète, %d inscrit(s) en tout, %d oublié(s).',
            $checked, $unknown, DomainCheck::query()->whereNotNull('listed_on')->count(), $forgotten));

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function domains(Carbon $now): array
    {
        $media = Media::query()
            ->where(fn ($q) => $q->where('follow_status', '!=', FollowStatus::Excluded->value)->orWhereNull('follow_status'));
        $urls = [
            ...Article::query()->where('first_seen_at', '>=', $now->copy()->subDays(max(1, (int) config('lacrue.reputation.article_days'))))->whereNull('withdrawn_at')->distinct()->pluck('url')->all(),
            ...(clone $media)->pluck('website_url')->all(),
            ...(clone $media)->whereNotNull('newsletter_url')->pluck('newsletter_url')->all(),
            ...Feed::query()->where('is_active', true)->whereIn('media_id', (clone $media)->select('id'))->pluck('url')->all(),
        ];

        $domains = [];
        foreach ($urls as $url) {
            $host = DomainNames::fromUrl(is_string($url) ? $url : null);
            if ($host !== null) {
                $domains[$host] = true;
            }
        }

        return array_keys($domains);
    }

    /** @param  list<string>  $domains */
    private function remember(array $domains, Carbon $now): void
    {
        foreach (array_chunk($domains, 500) as $chunk) {
            DomainCheck::query()->upsert(
                array_map(static fn (string $d): array => ['domain' => $d, 'seen_at' => $now, 'created_at' => $now, 'updated_at' => $now], $chunk),
                ['domain'],
                ['seen_at', 'updated_at'],
            );
        }
    }

    /**
     * Un email aux comptes d'administration pour les domaines entrés ou sortis pendant la passe.
     *
     * @param  list<DomainCheck>  $listed
     * @param  list<DomainCheck>  $cleared
     */
    private function alertTeam(array $listed, array $cleared): void
    {
        $recipients = User::query()->orderBy('id')->pluck('email')->filter()->values()->all();
        if (($listed === [] && $cleared === []) || $recipients === []) {
            return;
        }

        $row = static function (DomainCheck $check): array {
            $media = ListedDomains::mediaFor($check->domain);

            return [
                'domain' => $check->domain,
                'lists' => array_map(static fn (string $n): string => ReputationList::LABELS[$n] ?? $n, $check->listed_on ?? []),
                'media' => $media?->name,
                'mediaUrl' => $media?->website_url,
                'editUrl' => $media === null ? null : route('admin.media.edit', $media),
            ];
        };

        $mail = new DomainReputationAlert((string) config('lacrue.instance_name'), array_map($row, $listed), array_map($row, $cleared), route('admin.feeds').'#reputation');
        foreach ($recipients as $email) {
            Mail::to((string) $email)->queue(clone $mail);
        }
    }
}
