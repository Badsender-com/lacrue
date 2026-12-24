<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Classification\Dictionary;
use App\Domain\Feeds\LinkPlatform;
use App\Domain\Images\ImageLibrary;
use App\Domain\Media\MediaDirectory;
use App\Domain\Media\Subdivisions;
use App\Domain\Reputation\ListedDomains;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Selection\ReaderSettings;
use App\Domain\Selection\Section;
use App\Domain\Subscriptions\Timezones;
use App\Enums\ContentFormat;
use App\Enums\Frequency;
use App\Enums\Paywalled;
use App\Models\Article;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Transforme une édition composée en ce que lit le gabarit : textes, dates, liens. */
final class EditionViewFactory
{
    private const FORMATS = ['article' => 'Article', 'podcast' => 'Podcast', 'video' => 'Vidéo', 'magazine' => 'Revue'];

    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly LetterTexts $texts,
        private readonly LinkBuilder $links,
        private readonly ImageLibrary $images,
    ) {}

    private ?ListedDomains $listed = null;

    private int $listedAt = 0;

    /** Domaines inscrits sur une liste de réputation (T37) : relus au plus toutes les 5 minutes. */
    private function listedDomains(): ListedDomains
    {
        if ($this->listed === null || time() - $this->listedAt > 300) {
            $this->listed = ListedDomains::load();
            $this->listedAt = time();
        }

        return $this->listed;
    }

    /**
     * @param  list<string>  $sendTimes  « 07:00 », heure locale du lecteur
     * @param  string|null  $timezone  fuseau du lecteur (T41) : dates de la lettre, heures d'envoi, expiration ;
     *                                 les dates de reconfirmation restent celles du calendrier de l'instance (ADR 018, 022)
     */
    public function make(
        ComposedEdition $edition,
        ReaderSettings $settings,
        EditionUrls $urls,
        CarbonImmutable $scheduledFor,
        array $sendTimes = [],
        bool $welcome = false,
        ?string $recipient = null,
        ?CarbonImmutable $subscribedAt = null,
        ?CarbonImmutable $expiresAt = null,
        ?LinkBuilder $links = null,
        ?CarbonImmutable $reconfirmBy = null,
        ?string $timezone = null,
        ?WelcomeStep $welcomeStep = null,
    ): EditionView {
        // Liens comptés pour les abonnés qui l'ont accepté (T25), liens directs sinon.
        $links ??= $this->links;
        $instanceZone = Timezones::instance();
        $timezone = $timezone === null ? $instanceZone : Timezones::resolve($timezone);
        $articles = Article::query()->whereIn('id', $edition->articleIds())->get()->keyBy('id');
        $mediaIds = array_values(array_unique(array_filter([...$articles->pluck('media_id')->all(), $edition->discoverMediaId])));
        $media = Media::query()->with('feeds:id,media_id,url,is_active,default_format')->whereIn('id', $mediaIds)->get()->keyBy('id');
        $regions = (array) config('lacrue.regions');
        $zones = app(Subdivisions::class);
        $themes = $this->dictionary->themeLabels();

        $sections = [];
        foreach ($edition->sections as $section) {
            $label = $section->kind === Section::REGION
                // Région française, ou zone d'un autre pays (« BE-BRU » : Bruxelles-Capitale, ADR 048).
                ? 'Local : '.($regions[$section->slug] ?? $zones->labels([$section->slug])[0])
                : ($themes[$section->slug] ?? $section->slug);
            $items = [];
            foreach ($section->items as $card) {
                $article = $articles->get($card->id);
                $item = $article instanceof Article ? $media->get($article->media_id) : null;
                if ($article instanceof Article && $item instanceof Media) {
                    // Un média local se signale par sa région, sauf dans la rubrique de cette région,
                    // qui la nomme déjà : le lecteur reconnaît le local où qu'il soit rangé.
                    $localZones = $zones->localZones($item->subdivisions);
                    $place = match (true) {
                        $item->region !== null => $section->kind === Section::REGION && $section->slug === $item->region ? null : (string) ($regions[$item->region] ?? $item->region),
                        // Média local d'un autre pays (ADR 048) : ses zones, sauf dans la rubrique de l'une d'elles.
                        $localZones !== [] => $section->kind === Section::REGION && in_array($section->slug, $localZones, true) ? null : implode(', ', $zones->labels($localZones)),
                        default => null,
                    };
                    $items[] = $this->item($article, $item, $card->id === $edition->lead?->id, $timezone, $links, $place);
                }
            }
            $sections[] = new SectionView(
                anchor: 'rubrique-'.$section->slug,
                label: $label,
                reason: $section->kind === Section::REGION ? 'Vous suivez ce territoire' : 'Vous suivez ce thème',
                items: $items,
            );
        }

        $labels = array_map(static fn (SectionView $s): string => $s->label, $sections);
        $discover = null;
        if ($edition->discoverMediaId !== null && ($found = $media->get($edition->discoverMediaId)) instanceof Media) {
            $discover = [
                'name' => $found->name,
                'url' => $found->website_url,
                'newsletterUrl' => $links->newsletter($found->id, $found->newsletter_url ?? $found->website_url),
                'description' => $found->description,
            ];
        }

        $local = $scheduledFor->setTimezone($timezone)->locale('fr');

        return new EditionView(
            instanceName: (string) config('lacrue.instance_name'),
            subject: $welcome
                ? 'Votre première lettre '.config('lacrue.instance_name').' : confirmez votre inscription'
                : $this->texts->subject($this->drawnMediaNames($edition, $articles, $media, $scheduledFor)),
            preheader: $welcome
                ? $this->texts->welcomePreheader($labels, $edition->articleCount(), (int) config('lacrue.signup.pending_days', 7))
                : $this->texts->preheader($labels, $edition->articleCount()),
            dateLabel: $local->isoFormat('dddd D MMMM YYYY'),
            articleCount: $edition->articleCount(),
            mediaCount: $edition->mediaCount(),
            sections: $sections,
            leadId: $edition->lead?->id,
            discover: $discover,
            projectMessage: $edition->projectMessage,
            settingsLine: $this->settingsLine($settings, $sendTimes, $media, $timezone === $instanceZone ? null : Timezones::shortLabel($timezone)),
            frequencyLine: $this->frequencyLine($settings->frequency),
            urls: $urls,
            welcome: $welcome,
            recipient: $recipient,
            subscribedOn: $subscribedAt?->setTimezone($timezone)->locale('fr')->isoFormat('D MMMM YYYY'),
            expiresOn: $expiresAt?->setTimezone($timezone)->locale('fr')->isoFormat('dddd D MMMM YYYY'),
            expiresAt: $expiresAt?->toDateTimeImmutable(),
            shareMailto: ShareLink::mailto((string) config('lacrue.instance_name'), rtrim((string) config('app.url'), '/').'/'),
            // Jour du calendrier de l'instance, où se comptent les délais de reconfirmation (ADR 018).
            reconfirmBy: $welcome ? null : $reconfirmBy?->setTimezone($instanceZone)->locale('fr')->isoFormat('D MMMM'),
            timeLabel: $settings->frequency === Frequency::TwiceDaily
                ? $local->hour.' h'.($local->minute === 0 ? '' : ' '.$local->format('i'))
                : null,
            // La lettre de bienvenue et celle qui pose « Vous lisez toujours ? » n'ont pas d'encart.
            welcomeStep: $welcome || $reconfirmBy !== null ? null : $welcomeStep,
        );
    }

    /**
     * Noms des médias de la lettre, dans un ordre tiré au sort pour l'objet. La graine tient à
     * l'édition (créneau et articles), jamais au lecteur : mêmes réglages, même objet.
     *
     * @param  Collection<int, Article>  $articles
     * @param  Collection<int, Media>  $media
     * @return list<string>
     */
    private function drawnMediaNames(ComposedEdition $edition, Collection $articles, Collection $media, CarbonImmutable $scheduledFor): array
    {
        $ids = $edition->articleIds();
        sort($ids);
        $seed = $scheduledFor->utc()->format('Y-m-d H:i').'|'.implode(',', $ids);
        $names = [];
        foreach ($ids as $id) {
            $article = $articles->get($id);
            $found = $article instanceof Article ? $media->get($article->media_id) : null;
            if ($found instanceof Media) {
                $names[$found->id] = $found->name;
            }
        }
        uksort($names, static fn (int $a, int $b): int => strcmp(hash('sha256', $seed.'|'.$a), hash('sha256', $seed.'|'.$b)));

        return array_values($names);
    }

    private function item(Article $article, Media $media, bool $isLead, string $timezone, LinkBuilder $links, ?string $placeLabel = null): ItemView
    {
        $date = ($article->published_at ?? $article->first_seen_at)->toImmutable()->setTimezone($timezone)->locale('fr');
        $format = $article->format;
        $newsletter = $media->newsletter_url ?? ($media->has_newsletter ? $media->website_url : null);
        // Domaine inscrit sur une liste de spam (T37) : ni infolettre ni flux proposés.
        $listed = $this->listedDomains();
        if ($listed->blocks($newsletter)) {
            $newsletter = null;
        }
        $feed = $newsletter === null ? MediaDirectory::mainFeed(MediaDirectory::publicFeeds($media))?->url : null;
        // Le lien mène-t-il sur une plateforme (YouTube, Ausha…) plutôt que chez le média (ADR 035) ?
        $destination = LinkPlatform::name($article->url, $media->website_url) ?? $media->name;

        return new ItemView(
            id: $article->id,
            mediaName: $media->name,
            mediaId: $media->id,
            formatLabel: $article->is_investigation && $format === ContentFormat::Article ? 'Enquête' : self::FORMATS[$format->value],
            dateLabel: $date->isoFormat('ddd D MMM'),
            title: $article->title,
            excerpt: $article->excerpt,
            url: $links->article($article->id, $media->id, $article->url),
            readLabel: match ($format) {
                ContentFormat::Podcast => 'Écouter sur '.$destination,
                ContentFormat::Video => 'Regarder sur '.$destination,
                default => 'Lire sur '.$destination,
            },
            newsletterUrl: $newsletter === null ? null : $links->newsletter($media->id, $newsletter),
            // Même flux que la fiche publique : celui des articles, jamais le podcast ni la chaîne vidéo.
            feedUrl: $listed->blocks($feed) ? null : $feed,
            paywalled: $article->paywalled === Paywalled::Yes,
            // Seulement la copie servie par l'instance (ADR 019) ; sans copie, pas d'image, jamais
            // l'adresse d'origine : le serveur du média ne voit pas l'adresse IP des lecteurs.
            imageUrl: $isLead ? $this->images->emailUrl($article->image_url) : null,
            placeLabel: $placeLabel,
        );
    }

    /**
     * « Votre lettre : chaque jour à 7 h, en France et en Belgique, avec Basta! en priorité, 2 médias écartés. »
     * Hors du fuseau de l'instance : « chaque jour à 7 h (heure de Montréal), … ».
     *
     * @param  list<string>  $sendTimes
     * @param  Collection<int, Media>  $media
     */
    private function settingsLine(ReaderSettings $settings, array $sendTimes, $media, ?string $zoneLabel = null): string
    {
        // « 07:00 » → « 7 h », « 18:30 » → « 18 h 30 »
        $times = array_map(static fn (string $t): string => preg_match('/^0?(\d+):(\d\d)$/', $t, $m) === 1 ? $m[1].' h'.($m[2] === '00' ? '' : ' '.$m[2]) : $t, $sendTimes);
        $rhythm = match ($settings->frequency) {
            Frequency::Daily => 'chaque jour',
            Frequency::TwiceDaily => 'deux fois par jour',
            Frequency::Weekly => 'chaque semaine',
        };
        $parts = [$rhythm.($times === [] ? '' : ' à '.$this->join($times).($zoneLabel === null ? '' : ' ('.$zoneLabel.')'))];

        $countries = (array) config('lacrue.country_labels');
        if ($settings->countries !== []) {
            $parts[0] .= ', '.$this->join(array_map(static fn (string $c): string => 'en '.($countries[$c] ?? $c), $settings->countries));
        }

        if ($settings->priorityMediaIds !== []) {
            $names = Media::query()->whereIn('id', $settings->priorityMediaIds)->orderBy('name')->pluck('name')->all();
            $parts[] = 'avec '.$this->join($names).' en priorité';
        }
        if ($settings->excludedMediaIds !== []) {
            $n = count($settings->excludedMediaIds);
            $parts[] = $n.' '.($n > 1 ? 'médias écartés' : 'média écarté');
        }
        if ($settings->excludePaywalled) {
            $parts[] = 'sans articles réservés aux abonnés';
        }
        if ($settings->investigationsOnly) {
            $parts[] = 'seulement les enquêtes';
        }

        return 'Votre lettre : '.implode(', ', $parts).'.';
    }

    private function frequencyLine(Frequency $frequency): string
    {
        return match ($frequency) {
            Frequency::Daily => 'chaque jour',
            Frequency::TwiceDaily => 'deux fois par jour',
            Frequency::Weekly => 'chaque semaine',
        };
    }

    /** @param  list<string>  $items */
    private function join(array $items): string
    {
        if (count($items) <= 1) {
            return $items[0] ?? '';
        }
        $last = array_pop($items);

        return implode(', ', $items).' et '.$last;
    }
}
