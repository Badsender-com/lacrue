<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionView;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Mail\ShareLink;
use App\Domain\Mail\WelcomeProgram;
use App\Domain\Mail\WelcomeStep;
use App\Domain\Selection\EditionBuilder;
use App\Domain\Selection\ReaderSettings;
use App\Enums\FollowStatus;
use App\Mail\EditionMail;
use App\Models\Media;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Prévisualisation (T17) : compose une lettre à partir des vrais flux, sans l'envoyer et sans
 * rien écrire en base (ni édition, ni rotation des médias, ni articles parus), pour juger
 * une lettre avant d'avoir des abonnés.
 */
final class PreviewEdition extends Command
{
    protected $signature = 'lacrue:preview
        {cible : Fichier de profils (JSON, comme data/profils-exemple.json) ou adresse email d’un abonné}
        {--profil= : Nom ou numéro (à partir de 1) du profil à composer ; tous par défaut}
        {--date= : Date et heure de l’édition, heure de Paris (« 2026-11-21 07:00 ») ; maintenant par défaut}
        {--dossier= : Dossier où écrire les fichiers ; storage/previews par défaut}
        {--envoyer= : Envoyer aussi la lettre composée à cette adresse, objet préfixé « [Test] » (rien n’est enregistré, liens de démonstration)}
        {--rubrique=a : Style des rubriques : « a » (trait, retenu) ou « b » (surligné, non rendu par Gmail)}
        {--etape= : Encart du programme de bienvenue à montrer, à partir de 1 (aucun par défaut)}';

    protected $description = 'Compose une lettre sans l’envoyer : HTML et texte dans storage/previews, articles par rubrique et par média';

    public function handle(EditionBuilder $builder, EditionViewFactory $views): int
    {
        $timezone = (string) config('lacrue.timezone');
        $date = $this->option('date');
        $scheduledFor = (is_string($date) && $date !== ''
            ? CarbonImmutable::parse($date, $timezone)
            : CarbonImmutable::now($timezone)->startOfMinute())->utc();
        $dir = is_string($this->option('dossier')) && $this->option('dossier') !== '' ? $this->option('dossier') : storage_path('previews');

        $rubric = $this->option('rubrique') === 'b' ? 'b' : 'a';
        $sendTo = is_string($this->option('envoyer')) ? trim($this->option('envoyer')) : '';
        if ($sendTo !== '' && filter_var($sendTo, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Adresse d’envoi invalide.');

            return self::FAILURE;
        }

        try {
            $readers = $this->readers((string) $this->argument('cible'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($readers as $reader) {
            $this->newLine();
            $this->line("<options=bold>{$reader['label']}</> · édition du {$scheduledFor->setTimezone($timezone)->format('d/m/Y à H:i')}");

            $edition = $builder->build($reader['settings'], $scheduledFor);
            if ($edition->isEmpty()) {
                $this->warn('Cette lettre ne contiendrait aucun article : rien n’est écrit.');

                continue;
            }

            $urls = $this->urls();
            $view = $views->make($edition, $reader['settings'], $urls, $scheduledFor, $reader['times'], timezone: $reader['timezone'] ?? null, welcomeStep: $this->welcomeStep($urls));
            $files = $this->write($view, $dir, $reader['file'].'-'.$scheduledFor->setTimezone($timezone)->format('Y-m-d-Hi'), $rubric);
            $this->report($view);
            foreach ($files as $file) {
                $this->line("  {$file}");
            }
            if ($sendTo !== '') {
                // Envoi immédiat, hors file : une lettre de test n'est liée à aucun abonné et n'est pas enregistrée.
                Mail::to($sendTo)->send(new EditionMail(new EditionView(...['subject' => '[Test] '.$view->subject] + get_object_vars($view)), $rubric));
                $this->info('  Lettre de test envoyée.');
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{label: string, file: string, settings: ReaderSettings, times: list<string>, timezone?: string|null}>
     */
    private function readers(string $target): array
    {
        if (str_contains($target, '@') && ! str_ends_with(strtolower($target), '.json')) {
            $subscriber = Subscriber::query()->with(['preferences', 'mediaChoices'])->where('email', mb_strtolower(trim($target)))->first();
            $settings = $subscriber?->readerSettings();
            if (! $subscriber instanceof Subscriber || $settings === null) {
                throw new InvalidArgumentException('Aucun abonné avec des préférences pour cette adresse.');
            }

            // Le nom du fichier ne contient pas l'adresse : storage/previews peut être partagé.
            return [[
                'label' => "Abonné n° {$subscriber->id}",
                'file' => "abonne-{$subscriber->id}",
                'settings' => $settings,
                'times' => $subscriber->preferences->send_times ?? [],
                // Dates et heures de la lettre dans le fuseau de l'abonné (T41) ; --date reste en heure de l'instance.
                'timezone' => $subscriber->preferences?->zone(),
            ]];
        }

        if (! is_file($target)) {
            throw new InvalidArgumentException("Fichier introuvable : {$target}");
        }
        $decoded = json_decode((string) file_get_contents($target), true);
        if (! is_array($decoded)) {
            throw new InvalidArgumentException("Fichier illisible (JSON attendu) : {$target}");
        }
        /** @var list<array<string, mixed>> $profiles */
        $profiles = array_is_list($decoded) ? $decoded : [$decoded];

        $wanted = $this->option('profil');
        if (is_string($wanted) && $wanted !== '') {
            $profiles = array_values(array_filter(
                $profiles,
                static fn (array $p, int $i): bool => ($p['nom'] ?? null) === $wanted || (string) ($i + 1) === $wanted,
                ARRAY_FILTER_USE_BOTH,
            ));
            if ($profiles === []) {
                throw new InvalidArgumentException("Profil introuvable : {$wanted}");
            }
        }

        /** @var array<string, int> $mediaIds */
        $mediaIds = Media::query()->pluck('id', 'slug')->all();
        $readers = [];
        foreach ($profiles as $i => $profile) {
            $name = is_string($profile['nom'] ?? null) ? $profile['nom'] : 'Profil '.($i + 1);
            $readers[] = [
                'label' => $name,
                'file' => Str::slug($name) ?: 'profil-'.($i + 1),
                'settings' => ReaderSettings::fromProfile($profile, $mediaIds),
                'times' => array_values(array_filter((array) ($profile['heures'] ?? []), 'is_string')),
            ];
        }

        return $readers;
    }

    /** Adresses de démonstration : la prévisualisation n'est liée à aucun abonné. */
    private function urls(): EditionUrls
    {
        $base = rtrim((string) config('app.url'), '/');

        return new EditionUrls(
            preferences: $base.'/preferences/apercu',
            pause: $base.'/preferences/apercu#pause',
            unsubscribe: $base.'/desinscription/apercu',
            media: $base.'/medias',
            rule: $base.'/la-regle',
        );
    }

    /** @return list<string> */
    private function write(EditionView $view, string $dir, string $name, string $rubric = 'a'): array
    {
        File::ensureDirectoryExists($dir);
        $html = $dir.'/'.$name.'.html';
        $text = $dir.'/'.$name.'.txt';
        File::put($html, EditionMail::renderHtml($view, $rubric));
        File::put($text, view('mail.edition-text', ['view' => $view])->render());

        return [$html, $text];
    }

    private function report(EditionView $view): void
    {
        $this->line("Objet : {$view->subject}");
        $this->line("Préentête : {$view->preheader}");

        $this->table(['Rubrique', 'Articles'], array_map(
            static fn ($section): array => [$section->label, count($section->items)],
            $view->sections,
        ));

        $media = [];
        foreach ($view->sections as $section) {
            foreach ($section->items as $item) {
                $media[$item->mediaName] = ($media[$item->mediaName] ?? 0) + 1;
            }
        }
        uksort($media, static fn (string $a, string $b): int => [$media[$b], $a] <=> [$media[$a], $b]);
        $this->table(['Média', 'Articles'], array_map(
            static fn (string $name, int $count): array => [$name, $count],
            array_keys($media), $media,
        ));
    }

    /** Encart demandé par --etape (1 = annuaire), avec les vrais réglages de l'instance. */
    private function welcomeStep(EditionUrls $urls): ?WelcomeStep
    {
        $wanted = $this->option('etape');
        if (! is_string($wanted) || ! ctype_digit($wanted) || (int) $wanted < 1) {
            return null;
        }
        $name = (string) config('lacrue.instance_name');

        return WelcomeProgram::fromConfig()->stepFor(
            (int) $wanted - 1,
            false,
            Media::query()->where('follow_status', FollowStatus::Included)->count(),
            $urls,
            ShareLink::mailto($name, rtrim((string) config('app.url'), '/').'/'),
            $name,
        );
    }
}
