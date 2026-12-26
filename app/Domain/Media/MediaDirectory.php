<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Feeds\Diagnostic\Diagnostic;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Models\Article;
use App\Models\Feed;
use App\Models\Media;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Données des pages publiques des médias (T31) : la liste des médias repris, la fiche et le diagnostic de chacun. */
final class MediaDirectory
{
    /** Libellés des étiquettes de format. */
    public const FORMAT_LABELS = ['article' => 'Articles', 'video' => 'Vidéo', 'podcast' => 'Podcast', 'magazine' => 'Revue'];

    private const FORMAT_DAYS = 90;

    /** Un flux sans rien de nouveau depuis ce nombre de mois est dit inactif sur la fiche. */
    public const INACTIVE_MONTHS = 6;

    /**
     * Mois de la dernière publication d'un flux inactif (« mars 2024 »), ou null s'il a publié depuis
     * moins de INACTIVE_MONTHS mois, ou si on ne sait pas quand il a publié pour la dernière fois.
     */
    public static function inactiveSince(Feed $feed, ?CarbonInterface $now = null): ?string
    {
        $last = $feed->last_published_at;
        if ($last === null || $last->greaterThan(($now ?? now())->copy()->subMonths(self::INACTIVE_MONTHS))) {
            return null;
        }

        return $last->copy()->timezone((string) config('lacrue.timezone'))->locale('fr')->isoFormat('MMMM YYYY');
    }

    /** Clé du cache de l'annuaire public (entrées et raisons), vidé après chaque collecte. */
    // Version dans la clé : une entrée de l'ancienne forme (avec les médias pas encore repris, ADR 051) n'est jamais relue.
    public const CACHE_KEY = 'media-directory.entries.v2';

    /** Durée de vie du cache de l'annuaire, en secondes. */
    public const CACHE_SECONDS = 600;

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function __construct(
        private readonly MediaDiagnostic $mediaDiagnostic,
    ) {}

    /** @return Collection<int, Media> */
    public function all(): Collection
    {
        return Media::query()
            ->with(['feeds', 'organizations', 'themes' => fn ($q) => $q->orderBy('rank')])
            ->orderBy('name')
            ->get();
    }

    public function diagnose(Media $media): Diagnostic
    {
        return $this->mediaDiagnostic->diagnose($media);
    }

    /**
     * La liste publique : les médias repris, par ordre alphabétique. Ni les écartés ni les médias pas
     * encore repris n'y sont (ADR 051).
     *
     * @param  Collection<int, Media>  $media  médias chargés avec leurs flux et thèmes (all())
     * @param  array<string, string>  $themes  slug => libellé
     * @param  array<string, string>  $regions  slug => libellé
     * @return list<DirectoryEntry>
     */
    public function entries(Collection $media, array $themes, array $regions): array
    {
        $formats = $this->formats($media);
        $countries = (array) config('lacrue.country_labels');
        $zones = app(Subdivisions::class);
        $entries = [];
        foreach ($media as $item) {
            // Seuls les médias repris : un média pas encore repris n'a pas été relu par l'équipe (ADR 051).
            if ($item->follow_status !== FollowStatus::Included) {
                continue;
            }
            $itemThemes = [];
            foreach ($item->themes as $theme) {
                $itemThemes[$theme->theme] = $themes[$theme->theme] ?? $theme->theme;
            }
            // Flux lus par l'instance : le premier de chaque sorte (écrit, podcast, vidéo).
            $feeds = self::publicFeeds($item);
            $main = self::mainFeed($feeds);
            $podcast = $feeds->first(fn ($f): bool => $f->default_format === ContentFormat::Podcast);
            $video = $feeds->first(fn ($f): bool => $f->default_format === ContentFormat::Video);
            $entries[] = new DirectoryEntry(
                id: $item->id,
                slug: $item->slug,
                name: $item->name,
                themes: $itemThemes,
                formats: $formats[$item->id] ?? [],
                region: $item->region,
                regionLabel: $item->region === null ? null : ($regions[$item->region] ?? $item->region),
                countryLabel: $item->country === null || $item->country === 'FR' ? null : ($countries[$item->country] ?? $item->country),
                paywall: $item->paywall_status,
                hasNewsletter: $item->has_newsletter || $item->newsletter_url !== null,
                newsletterUrl: DirectoryEntry::webUrl($item->newsletter_url),
                included: true,
                feedUrl: $main?->url,
                podcastUrl: $podcast?->url,
                videoUrl: $video?->url,
                mastodonUrl: DirectoryEntry::webUrl($item->mastodon_url),
                websiteUrl: DirectoryEntry::webUrl($item->website_url),
                organizations: $item->organizations->pluck('name', 'slug')->all(),
                localZones: array_combine($local = $zones->localZones($item->subdivisions), $zones->labels($local)),
            );
        }
        usort($entries, static fn (DirectoryEntry $a, DirectoryEntry $b): int => strcmp($a->searchKey(), $b->searchKey()));

        return $entries;
    }

    /**
     * Le flux d'articles à proposer pour suivre le média (fiche publique, lettre) : le premier flux
     * public qui n'est ni un podcast ni une chaîne vidéo. Null si le média n'a que ceux-là.
     *
     * @param  Collection<int, Feed>  $publicFeeds  flux publics, dans l'ordre (publicFeeds)
     */
    public static function mainFeed(Collection $publicFeeds): ?Feed
    {
        return $publicFeeds->first(fn (Feed $f): bool => $f->default_format !== ContentFormat::Podcast && $f->default_format !== ContentFormat::Video);
    }

    /**
     * Flux actifs d'un média dont l'adresse est une page web, dans l'ordre d'ajout : ceux que
     * l'annuaire et la fiche montrent aux lecteurs.
     *
     * @return Collection<int, Feed>
     */
    public static function publicFeeds(Media $media): Collection
    {
        return $media->feeds
            ->filter(fn (Feed $f): bool => $f->is_active && DirectoryEntry::webUrl($f->url) !== null)
            ->sortBy('id')
            ->values();
    }

    /**
     * Formats de chaque média : ceux d'au moins un article sur dix des 90 derniers jours,
     * plus le format déclaré de ses flux (podcast, vidéo…).
     *
     * @param  Collection<int, Media>  $media
     * @return array<int, array<string, string>> média => (format => libellé), dans l'ordre de ContentFormat
     */
    private function formats(Collection $media): array
    {
        $rows = Article::query()
            ->selectRaw('media_id, format, count(*) as n')
            ->where('first_seen_at', '>=', now()->subDays(self::FORMAT_DAYS))
            ->groupBy('media_id', 'format')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $format = $row->getAttribute('format');
            $format = $format instanceof ContentFormat ? $format->value : (string) $format;
            $counts[(int) $row->getAttribute('media_id')][$format] = (int) $row->getAttribute('n');
        }

        $found = [];
        foreach ($counts as $mediaId => $byFormat) {
            $total = array_sum($byFormat);
            foreach ($byFormat as $format => $n) {
                if ($n * 10 >= $total) {
                    $found[$mediaId][$format] = true;
                }
            }
        }
        foreach ($media as $item) {
            foreach ($item->feeds as $feed) {
                if ($feed->default_format !== null) {
                    $found[$item->id][$feed->default_format->value] = true;
                }
            }
        }

        $result = [];
        foreach ($found as $mediaId => $formats) {
            foreach (ContentFormat::cases() as $case) {
                if (isset($formats[$case->value])) {
                    $result[$mediaId][$case->value] = self::FORMAT_LABELS[$case->value];
                }
            }
        }

        return $result;
    }
}
