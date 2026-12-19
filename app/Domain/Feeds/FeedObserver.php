<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Selection\InstanceRules;
use App\Enums\ContentFormat;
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

    public function observe(ParsedFeed $feed, ?FetchResult $fetch, DateTimeImmutable $now): FeedObservation
    {
        $stats = array_fill_keys(['emptyExcerpts', 'fullTexts', 'withCategories', 'withImage', 'withGuid', 'trackingLinks', 'missingDates', 'futureDates', 'outOfOrder', 'paywallMarked', 'freeMarked', 'audio', 'video', 'otherLanguage', 'sponsored'], 0);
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
            $stats['paywallMarked'] += $this->matcher->hasPaywallMarker(implode(' ', $categoryValues)) ? 1 : 0;
            $stats['freeMarked'] += $this->matcher->hasFreeMarker($categoryValues) ? 1 : 0;
            $stats['sponsored'] += $this->matcher->hasSponsoredMarker($this->normalizer->text($item->title).' '.implode(' ', $categoryValues)) ? 1 : 0;
            // Comme à la collecte : xml:lang de l'article, puis l'adresse ; jamais la langue déclarée du flux (ADR 026).
            $stats['otherLanguage'] += $rules->admitsLanguage($this->language->resolve($item->language, null, $item->link)) ? 0 : 1;

            $format = $item->formatFromEnclosures();
            $stats['audio'] += $format === ContentFormat::Podcast ? 1 : 0;
            $stats['video'] += $format === ContentFormat::Video ? 1 : 0;

            foreach ($categoryValues as $value) {
                $categories[mb_strtolower($value)] = true;
            }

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
            hasLastModified: $fetch !== null && ($fetch->lastModified ?? '') !== '',
            hasLogo: $feed->logoUrl !== null,
            packedKeywords: $feed->packedKeywords,
            otherLanguage: $stats['otherLanguage'],
            sponsored: $stats['sponsored'],
            volatileLastModified: $this->volatile($fetch?->lastModified, $now),
        );
    }

    /**
     * Date de modification égale (à deux minutes près) à l'heure de la lecture : le serveur la
     * recalcule à chaque requête, et ne répondra jamais « rien de nouveau » (304).
     */
    private function volatile(?string $lastModified, DateTimeImmutable $now): bool
    {
        $time = $lastModified === null ? false : strtotime($lastModified);

        return $time !== false && abs($time - $now->getTimestamp()) <= 120;
    }
}
