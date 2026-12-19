<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Selection\InstanceRules;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use DateTimeImmutable;

/** Mesure la qualité d'un flux lu (T29), sans base de données. */
final class FeedObserver
{
    /** Au-delà, l'extrait du flux est considéré comme le texte intégral de l'article. */
    public const FULL_TEXT_LENGTH = 1500;

    public function __construct(
        private readonly ArticleNormalizer $normalizer,
        private readonly DictionaryMatcher $matcher,
        private readonly ArticleLanguage $language = new ArticleLanguage,
        private readonly ?InstanceRules $rules = null,
    ) {}

    /**
     * @param  bool  $knownValidators  le flux a déjà donné un ETag ou un Last-Modified : certains serveurs
     *                                 (Pratiques, SPIP) répondent 200 sans aucun en-tête à une requête qui
     *                                 renvoie leur date ; le flux en a pourtant, et ne répond jamais 304.
     */
    public function observe(ParsedFeed $feed, ?FetchResult $fetch, DateTimeImmutable $now, bool $knownValidators = false): FeedObservation
    {
        $stats = array_fill_keys(['emptyExcerpts', 'fullTexts', 'withCategories', 'withImage', 'withGuid', 'trackingLinks', 'missingDates', 'futureDates', 'outOfOrder', 'paywallMarked', 'freeMarked', 'audio', 'video', 'otherLanguage', 'sponsored', 'mismatchedEnclosures', 'noiseOnlyCategories'], 0);
        $categoryCounts = [];
        $itemCategories = [];
        $rules = $this->rules ?? InstanceRules::fromConfig();
        $categories = [];
        $dates = [];
        $previous = null;

        foreach ($feed->items as $item) {
            $categoryValues = $this->normalizer->categories($item->categories);
            $longest = max(mb_strlen($this->normalizer->text($item->summary)), mb_strlen($this->normalizer->text($item->content)));

            $stats['emptyExcerpts'] += $this->normalizer->excerpt($item, $this->normalizer->text($item->title), $feed->title) === null ? 1 : 0;
            $stats['fullTexts'] += $longest >= self::FULL_TEXT_LENGTH ? 1 : 0;
            $stats['withCategories'] += $categoryValues === [] ? 0 : 1;
            $stats['withImage'] += $item->imageUrl === null ? 0 : 1;
            $stats['withGuid'] += $item->hasGuid ? 1 : 0;
            $stats['trackingLinks'] += $this->normalizer->cleanUrl($item->link) !== trim(html_entity_decode($item->link, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ? 1 : 0;
            // Comme à la collecte (ADR 042) : catégorie, indication propre à l'élément, message d'accès réservé.
            $stats['paywallMarked'] += $this->matcher->hasPaywallMarker(implode(' ', $categoryValues)) || $item->paywalled === Paywalled::Yes
                || $this->normalizer->normalize($item)->paywalled === Paywalled::Yes ? 1 : 0;
            $stats['freeMarked'] += $this->matcher->hasFreeMarker($categoryValues) || $item->paywalled === Paywalled::No ? 1 : 0;
            $stats['sponsored'] += $this->matcher->hasSponsoredMarker($this->normalizer->text($item->title).' '.implode(' ', $categoryValues)) ? 1 : 0;
            // Comme à la collecte : xml:lang de l'article, puis l'adresse ; jamais la langue déclarée du flux (ADR 026).
            $stats['otherLanguage'] += $rules->admitsLanguage($this->language->resolve($item->language, null, $item->link)) ? 0 : 1;

            foreach ($item->enclosures as $enclosure) {
                $stats['mismatchedEnclosures'] += self::mismatched($enclosure) ? 1 : 0;
            }

            $format = $item->formatFromEnclosures();
            $stats['audio'] += $format === ContentFormat::Podcast ? 1 : 0;
            $stats['video'] += $format === ContentFormat::Video ? 1 : 0;

            $keys = [];
            foreach ($categoryValues as $value) {
                $categories[mb_strtolower($value)] = true;
                $keys[mb_strtolower($value)] = true;
            }
            foreach (array_keys($keys) as $key) {
                $categoryCounts[$key] = ($categoryCounts[$key] ?? 0) + 1;
            }
            $itemCategories[] = array_map(strval(...), array_keys($keys)); // « 12 » devient une clé entière
            $stats['noiseOnlyCategories'] += $categoryValues !== [] && array_filter($categoryValues, fn (string $v): bool => ! $this->matcher->isNoise($v)) === [] ? 1 : 0;

            $date = $item->publishedAt;
            if ($date === null) {
                $stats['missingDates']++;
            } else {
                $stats['futureDates'] += $date->getTimestamp() > $now->getTimestamp() + 86400 ? 1 : 0;
                // Un flux liste ses articles du plus récent au plus ancien : une date plus récente que la précédente
                // est hors d'ordre. Moins d'une heure d'écart ne compte pas (Politique : une inversion de 31 minutes).
                if ($previous !== null && $date->getTimestamp() > $previous->getTimestamp() + 3600) {
                    $stats['outOfOrder']++;
                }
                $previous = $date;
                $dates[] = $date->getTimestamp();
            }
        }

        $sameDate = $dates === [] ? 0 : max(array_count_values($dates));

        return new FeedObservation(
            items: count($feed->items),
            emptyExcerpts: $stats['emptyExcerpts'],
            fullTexts: $stats['fullTexts'],
            withCategories: $stats['withCategories'],
            distinctCategories: count($categories),
            withImage: $stats['withImage'],
            withGuid: $stats['withGuid'],
            trackingLinks: $stats['trackingLinks'],
            missingDates: $stats['missingDates'],
            futureDates: $stats['futureDates'],
            outOfOrder: $stats['outOfOrder'],
            largestSameDate: $sameDate,
            paywallMarked: $stats['paywallMarked'],
            freeMarked: $stats['freeMarked'],
            audio: $stats['audio'],
            video: $stats['video'],
            hasEtag: $fetch !== null && ($fetch->etag ?? '') !== '',
            hasLastModified: $fetch !== null && (($fetch->lastModified ?? '') !== '' || ($knownValidators && ($fetch->etag ?? '') === '')),
            hasLogo: $feed->logoUrl !== null,
            packedKeywords: $feed->packedKeywords,
            otherLanguage: $stats['otherLanguage'],
            sponsored: $stats['sponsored'],
            volatileLastModified: $this->volatile($fetch?->lastModified, $now),
            spaceBeforeXml: $fetch?->body !== null && preg_match('/^\s+<\?xml/', $fetch->body) === 1,
            movedPermanently: $fetch?->movedTo !== null,
            mismatchedEnclosures: $stats['mismatchedEnclosures'],
            noiseOnlyCategories: $stats['noiseOnlyCategories'],
            withDistinctiveCategory: $this->withDistinctiveCategory($itemCategories, $categoryCounts, count($feed->items)),
        );
    }

    /** Familles de fichiers par extension, pour comparer au type déclaré. */
    private const EXTENSION_KINDS = [
        'mp3' => 'audio', 'm4a' => 'audio', 'ogg' => 'audio', 'oga' => 'audio', 'opus' => 'audio', 'wav' => 'audio', 'aac' => 'audio', 'flac' => 'audio',
        'mp4' => 'video', 'm4v' => 'video', 'webm' => 'video', 'mov' => 'video',
        'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'webp' => 'image', 'avif' => 'image',
    ];

    /** Type MIME déclaré (audio, vidéo, image) qui contredit l'extension du fichier. */
    private static function mismatched(Enclosure $enclosure): bool
    {
        $declared = explode('/', strtolower(trim((string) $enclosure->type)))[0];
        $path = parse_url($enclosure->url, PHP_URL_PATH);
        $byExtension = self::EXTENSION_KINDS[strtolower(pathinfo(is_string($path) ? $path : '', PATHINFO_EXTENSION))] ?? null;

        return in_array($declared, ['audio', 'video', 'image'], true) && $byExtension !== null && $byExtension !== $declared;
    }

    /**
     * Date de modification égale (à deux minutes près) à l'heure de la lecture : le serveur la
     * recalcule à chaque requête, et ne répondra jamais « rien de nouveau » (304).
     */
    /**
     * Articles qui ont au moins une catégorie que n'ont pas plus de 80 % des articles du flux : une
     * étiquette posée partout (« Actualités », le nom du site) ne range rien (La lettre à Lulu).
     *
     * @param  list<list<string>>  $itemCategories
     * @param  array<string, int>  $counts
     */
    private function withDistinctiveCategory(array $itemCategories, array $counts, int $items): int
    {
        $limit = $items < 5 ? $items : (int) floor(0.8 * $items);
        $with = 0;
        foreach ($itemCategories as $keys) {
            foreach ($keys as $key) {
                if (($counts[$key] ?? 0) <= $limit && ! $this->matcher->isNoise($key)) {
                    $with++;
                    break;
                }
            }
        }

        return $with;
    }

    private function volatile(?string $lastModified, DateTimeImmutable $now): bool
    {
        $time = $lastModified === null ? false : strtotime($lastModified);

        return $time !== false && abs($time - $now->getTimestamp()) <= 120;
    }
}
