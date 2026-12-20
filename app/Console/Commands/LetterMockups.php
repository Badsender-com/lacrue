<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionView;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Mail\ItemView;
use App\Domain\Mail\SectionView;
use App\Domain\Media\MediaDirectory;
use App\Domain\Selection\EditionBuilder;
use App\Domain\Selection\ReaderSettings;
use App\Mail\EditionMail;
use App\Mail\ReconfirmationPauseMail;
use App\Models\Article;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Maquettes de la lettre (T45a) : les cas qui font souffrir la mise en page, composés
 * à partir des vrais flux et rendus avec le nouveau gabarit. Rien n'est écrit en base ; les liens
 * personnels sont des liens de démonstration. Le gabarit est celui que reçoivent les abonnés.
 */
final class LetterMockups extends Command
{
    protected $signature = 'lacrue:maquette-lettre
        {profils=data/profils-exemple.json : Fichier de profils (le 1er : lettre courante, le 2e : deux lettres par jour, le 3e : lettre chargée)}
        {--dossier= : Dossier où écrire les fichiers ; storage/maquettes/lettre par défaut}
        {--date= : Jour des éditions, heure de Paris (« 2026-11-25 ») ; aujourd’hui par défaut}
        {--envoyer= : Envoyer aussi chaque cas à cette adresse, objet préfixé « [Maquette] »}';

    protected $description = 'Compose les cas de maquette de la lettre refondue (HTML et texte), sans rien enregistrer';

    /** Chiffres de démonstration de la jauge, repris du design system : la jauge n'est pas encore calculée. */
    private const DEMO_GAUGE = ['readers' => 12340, 'visits' => 48200, 'next' => 20000, 'percent' => 62];

    public function handle(EditionBuilder $builder, EditionViewFactory $views): int
    {
        $timezone = (string) config('lacrue.timezone');
        $day = is_string($this->option('date')) && $this->option('date') !== ''
            ? CarbonImmutable::parse((string) $this->option('date'), $timezone)->startOfDay()
            : CarbonImmutable::now($timezone)->startOfDay();
        $dir = is_string($this->option('dossier')) && $this->option('dossier') !== '' ? $this->option('dossier') : storage_path('maquettes/lettre');
        $sendTo = is_string($this->option('envoyer')) ? trim($this->option('envoyer')) : '';
        if ($sendTo !== '' && filter_var($sendTo, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Adresse d’envoi invalide.');

            return self::FAILURE;
        }

        try {
            $profiles = $this->profiles((string) $this->argument('profils'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $urls = $this->urls();

        $compose = function (array $profile, string $time, array $extra = []) use ($builder, $views, $day, $urls): ?EditionView {
            $at = CarbonImmutable::parse($day->format('Y-m-d').' '.$time, (string) config('lacrue.timezone'))->utc();
            $edition = $builder->build($profile['settings'], $at);
            if ($edition->isEmpty()) {
                return null;
            }

            return $views->make($edition, $profile['settings'], $extra['urls'] ?? $urls, $at, $profile['times'], ...array_diff_key($extra, ['urls' => 1]));
        };

        $usual = $compose($profiles[0], '08:00', ['recipient' => 'marie@exemple.fr', 'subscribedAt' => $day->subDays(14)]);
        $twice = $compose($profiles[1] ?? $profiles[0], '18:30', [
            'urls' => new EditionUrls(...['reconfirm' => rtrim((string) config('app.url'), '/').'/je-lis-toujours/apercu'] + get_object_vars($urls)),
            'reconfirmBy' => $day->addDays(16),
            'recipient' => 'marie@exemple.fr',
            'subscribedAt' => $day->subDays(80),
        ]);
        $loaded = $compose($profiles[2] ?? $profiles[0], '08:00', ['recipient' => 'marie@exemple.fr', 'subscribedAt' => $day->subDays(30)]);
        $welcome = $compose($profiles[0], '08:00', [
            'urls' => new EditionUrls(...[
                'confirm' => rtrim((string) config('app.url'), '/').'/confirmation/apercu',
                'welcomeUnsubscribe' => rtrim((string) config('app.url'), '/').'/desinscription/apercu',
            ] + get_object_vars($urls)),
            'welcome' => true,
            'recipient' => 'marie@exemple.fr',
            'subscribedAt' => $day,
        ]);
        if ($usual === null || $loaded === null || $welcome === null || $twice === null) {
            $this->error('Une des éditions serait vide : lancez une collecte (lacrue:fetch, lacrue:classify --all) ou changez de profils.');

            return self::FAILURE;
        }

        $cases = [
            '1-lettre-chargee' => [$this->with($loaded, ['gauge' => self::DEMO_GAUGE]), 'a', 'Lettre chargée, avec la jauge (chiffres de démonstration)'],
            '2-un-article' => [$this->oneArticle($usual), 'a', 'Un seul article'],
            '3-cas-limites' => [$this->edgeCases($usual), 'a', 'Titre très long, sans extrait, accès payant, mot de La Crue'],
            '4-premiere-lettre' => [$welcome, 'a', 'Première lettre'],
            '5-vous-lisez-toujours' => [$twice, 'a', '« Vous lisez toujours ? », deux lettres par jour (18 h 30)'],
            '7-sans-article' => [$this->with($usual, ['sections' => [], 'articleCount' => 0, 'mediaCount' => 0, 'discover' => null, 'leadId' => null]), 'a', 'Lettre sans article'],
        ];

        File::ensureDirectoryExists($dir);
        foreach ($cases as $name => [$view, $style, $label]) {
            File::put("{$dir}/{$name}.html", EditionMail::renderHtml($view, $style));
            File::put("{$dir}/{$name}.txt", view('mail.edition-text', ['view' => $view])->render());
            $this->line(sprintf('%-28s %s · objet : %s', $name, $label, $view->subject));
            if ($sendTo !== '') {
                Mail::to($sendTo)->send(new EditionMail($this->with($view, ['subject' => '[Maquette] '.$view->subject]), $style));
            }
        }

        $pause = new ReconfirmationPauseMail(
            instanceName: (string) config('lacrue.instance_name'),
            resumeUrl: rtrim((string) config('app.url'), '/').'/reprendre/apercu',
            unsubscribeUrl: $urls->unsubscribe,
            preferencesUrl: $urls->preferences,
            eraseOn: $day->addMonths(3)->locale('fr')->isoFormat('D MMMM YYYY'),
            recipient: 'marie@exemple.fr',
        );
        File::put("{$dir}/6-message-de-pause.html", $pause->renderHtml());
        File::put("{$dir}/6-message-de-pause.txt", view('mail.reconfirmation-pause-text', $pause->templateData())->render());
        $this->line(sprintf('%-28s %s', '6-message-de-pause', 'Message de pause'));
        if ($sendTo !== '') {
            Mail::to($sendTo)->send($pause->subject('[Maquette] Vos lettres '.config('lacrue.instance_name').' sont en pause'));
        }

        $this->newLine();
        $this->info("Fichiers dans {$dir}".($sendTo !== '' ? ", et envoyés à {$sendTo}." : '.'));

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $changes */
    private function with(EditionView $view, array $changes): EditionView
    {
        return new EditionView(...$changes + get_object_vars($view));
    }

    private function oneArticle(EditionView $view): EditionView
    {
        $section = $view->sections[0];
        $item = $section->items[0];

        return $this->with($view, [
            'sections' => [new SectionView(...['items' => [$item]] + get_object_vars($section))],
            'articleCount' => 1,
            'mediaCount' => 1,
            'discover' => null,
        ]);
    }

    /**
     * Cas limites sur de vrais articles : le titre le plus long de la base, un article sans extrait,
     * un article payant, et le mot de La Crue.
     */
    private function edgeCases(EditionView $view): EditionView
    {
        $longest = Article::query()->orderByRaw('LENGTH(title) DESC')->first();
        $sections = $view->sections;
        $items = $sections[0]->items;
        $media = $longest instanceof Article ? Media::query()->find($longest->media_id) : null;
        if ($longest instanceof Article && $media instanceof Media && isset($items[1])) {
            // Un vrai article, entier (titre, extrait, média), glissé en deuxième position, sans image.
            array_splice($items, 1, 0, [new ItemView(
                id: $longest->id,
                mediaName: $media->name,
                mediaId: $media->id,
                formatLabel: 'Article',
                dateLabel: $items[1]->dateLabel,
                title: $longest->title,
                excerpt: $longest->excerpt,
                url: $longest->url,
                readLabel: 'Lire sur '.$media->name,
                newsletterUrl: null,
                feedUrl: MediaDirectory::mainFeed(MediaDirectory::publicFeeds($media))?->url,
                paywalled: false,
            )]);
        }
        if (isset($items[2])) {
            $items[2] = new ItemView(...['excerpt' => null] + get_object_vars($items[1]));
        }
        $last = count($items) - 1;
        if ($last >= 2) {
            $items[$last] = new ItemView(...['paywalled' => true] + get_object_vars($items[$last]));
        }
        $sections[0] = new SectionView(...['items' => $items] + get_object_vars($sections[0]));

        return $this->with($view, [
            'sections' => $sections,
            'articleCount' => $view->articleCount + 1,
            'projectMessage' => "Merci d’être là pendant cette phase de test. Une question, une idée, un bug : répondez simplement à cette lettre.\nL’équipe de La Crue",
        ]);
    }

    /**
     * @return list<array{settings: ReaderSettings, times: list<string>}>
     */
    private function profiles(string $path): array
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Fichier introuvable : {$path}");
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || $decoded === []) {
            throw new InvalidArgumentException("Fichier illisible (JSON attendu) : {$path}");
        }
        /** @var list<array<string, mixed>> $list */
        $list = array_is_list($decoded) ? $decoded : [$decoded];
        /** @var array<string, int> $ids */
        $ids = Media::query()->pluck('id', 'slug')->all();

        return array_map(static fn (array $p): array => [
            'settings' => ReaderSettings::fromProfile($p, $ids),
            'times' => array_values(array_filter((array) ($p['heures'] ?? []), 'is_string')),
        ], $list);
    }

    /** Liens de démonstration : les maquettes ne sont liées à aucun abonné. */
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
}
