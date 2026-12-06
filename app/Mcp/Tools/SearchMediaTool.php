<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Enums\FollowStatus;
use App\Enums\IndependenceStatus;
use App\Models\Media;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-media')]
#[Description('Cherche des médias par nom ou site, par statut (repris, pas encore repris, écarté) et par ce qui leur manque (thème, région, flux, infolettre, statut payant, description, Mastodon, revue), par résultat de la vérification d’indépendance et par date de dernière revue (suivi interne, jamais publié). Renvoie au plus 50 médias, avec leur identifiant pour les autres outils.')]
#[IsReadOnly]
final class SearchMediaTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:included,to_follow,excluded,all'],
            'missing' => ['nullable', 'in:theme,region,feed,newsletter,paywall,description,mastodon,reviewed'],
            'independence' => ['nullable', 'in:ok,watch,alert,unchecked'],
            'reviewed_before' => ['nullable', 'date_format:Y-m-d'],
            'local' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $status = $data['status'] ?? 'all';
        $query = trim((string) ($data['query'] ?? ''));

        $media = Media::query()
            ->with(['themes' => fn ($q) => $q->orderBy('rank')])
            ->withCount(['feeds', 'feeds as active_feeds_count' => fn ($q) => $q->where('is_active', true)])
            ->when($query !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($query, '%_\\').'%')->orWhere('website_url', 'like', '%'.addcslashes($query, '%_\\').'%')->orWhere('slug', 'like', '%'.addcslashes($query, '%_\\').'%')))
            ->when($status !== 'all', fn ($q) => $q->where('follow_status', FollowStatus::from($status)))
            ->when(($data['local'] ?? null) === true, fn ($q) => $q->whereNotNull('region'))
            ->when(($data['local'] ?? null) === false, fn ($q) => $q->whereNull('region'))
            ->when($data['missing'] ?? null, fn ($q, string $missing) => match ($missing) {
                'theme' => $q->doesntHave('themes'),
                'region' => $q->whereNull('region'),
                'feed' => $q->whereDoesntHave('feeds', fn ($f) => $f->where('is_active', true)),
                'newsletter' => $q->whereNull('newsletter_url'),
                'paywall' => $q->whereNull('paywall_status'),
                'description' => $q->whereNull('description'),
                'reviewed' => $q->whereNull('reviewed_at'),
                default => $q->whereNull('mastodon_url'),
            })
            ->when($data['independence'] ?? null, fn ($q, string $independence) => $independence === 'unchecked'
                ? $q->whereNull('independence_status')
                : $q->where('independence_status', IndependenceStatus::from($independence)))
            // Revues avant cette date, ou jamais revues.
            ->when($data['reviewed_before'] ?? null, fn ($q, string $date) => $q->where(fn ($w) => $w->whereNull('reviewed_at')->orWhere('reviewed_at', '<', $date)))
            ->orderBy('name')
            ->limit((int) ($data['limit'] ?? 30))
            ->get();

        return $this->json([
            'count' => $media->count(),
            'media' => $media->map(fn (Media $m): array => [
                'id' => $m->id,
                'slug' => $m->slug,
                'name' => $m->name,
                'website_url' => $m->website_url,
                'status' => $m->follow_status?->value,
                'themes' => $m->themes->pluck('theme')->all(),
                'region' => $m->region,
                'country' => $m->country,
                'active_feeds' => (int) $m->getAttribute('active_feeds_count'),
                'has_newsletter_url' => $m->newsletter_url !== null,
                'independence_status' => $m->independence_status?->value,
                'reviewed_at' => $m->reviewed_at?->format('Y-m-d'),
            ])->all(),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Morceau du nom, du site ou de l’identifiant.'),
            'status' => $schema->string()->enum(['included', 'to_follow', 'excluded', 'all'])->description('included : repris ; to_follow : pas encore repris ; excluded : écarté.')->default('all'),
            'missing' => $schema->string()->enum(['theme', 'region', 'feed', 'newsletter', 'paywall', 'description', 'mastodon', 'reviewed'])->description('Ne garder que les médias à qui ceci manque (reviewed : fiche jamais revue).'),
            'independence' => $schema->string()->enum(['ok', 'watch', 'alert', 'unchecked'])->description('Suivi interne : ok (rien à signaler), watch (à surveiller), alert (alerte), unchecked (pas encore vérifiée).'),
            'reviewed_before' => $schema->string()->description('AAAA-MM-JJ : fiches revues avant cette date, ou jamais revues.'),
            'local' => $schema->boolean()->description('true : médias locaux (avec une région) ; false : nationaux.'),
            'limit' => $schema->integer()->description('50 au plus.')->default(30),
        ];
    }
}
