<?php

declare(strict_types=1);

namespace App\Domain\Selection;

use App\Domain\Classification\Classifier;
use App\Domain\Classification\Dictionary;
use App\Domain\Classification\RegionDirectory;
use App\Domain\Feeds\ArticleLanguage;
use App\Domain\Feeds\ArticleNormalizer;
use App\Domain\Feeds\FeedCollector;
use App\Domain\Feeds\FetchPolicy;
use App\Domain\Reports\MediaReports;
use App\Domain\Reputation\ReputationList;
use App\Domain\Subscriptions\ReconfirmationCalendar;
use App\Domain\Subscriptions\Timezones;
use App\Enums\FollowStatus;
use App\Enums\MappingStatus;
use App\Models\CategoryMapping;
use App\Models\Media;

/**
 * Les chiffres de la page « La règle » (T32), lus dans le code, la configuration et la base :
 * jamais recopiés à la main, pour que la page dise toujours ce que fait le logiciel.
 */
final class RuleFacts
{
    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly RegionDirectory $places,
    ) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        $windows = (array) config('lacrue.freshness.window_days');
        $fetch = FetchPolicy::fromConfig();

        return [
            'included' => Media::query()->where('follow_status', FollowStatus::Included)->count(),
            'toFollow' => Media::query()->where('follow_status', FollowStatus::ToFollow)->count(),
            'themes' => array_values($this->dictionary->themeLabels()),
            'maxThemes' => Classifier::MAX_THEMES,
            'wordRoots' => array_sum(array_map('count', $this->dictionary->themeWords())),
            'mappings' => CategoryMapping::query()->where('status', MappingStatus::Validated)->count(),
            'placeNames' => count($this->places->subdivisionNames()),
            'regions' => count($this->places->labels()),
            'excerptLength' => ArticleNormalizer::EXCERPT_LENGTH,
            // Règles de l'instance, avant les réglages du lecteur (ADR 026 et 027).
            'languages' => array_map(ArticleLanguage::label(...), InstanceRules::fromConfig()->languages),
            'sponsoredMarkers' => $this->dictionary->sponsoredMarkers,
            'sponsoredOpenings' => $this->dictionary->sponsoredOpenings,
            'agencies' => $this->dictionary->agencies,
            'excludedCategories' => CategoryMapping::query()->where('status', MappingStatus::Excluded)->count(),
            // Images servies par l'instance (T39, ADR 019).
            'imageWidth' => (int) config('lacrue.images.max_width'),
            'imageRetentionDays' => (int) config('lacrue.images.retention_days'),
            // Relève adaptative (T40, ADR 021) : bornes et paliers effectifs (remis en ordre par FetchPolicy).
            'fetchMin' => FetchPolicy::label($fetch->minMinutes),
            'fetchMax' => FetchPolicy::label($fetch->maxMinutes),
            'fetchSteps' => array_map(FetchPolicy::label(...), $fetch->steps),
            'fetchHistoryDays' => $fetch->historyDays,
            'fetchSlowerAfterReads' => $fetch->slowerAfterReads,
            'olderPages' => FeedCollector::OLDER_PAGES,
            'shortFeedHours' => FeedCollector::SHORT_FEED_HOURS,
            'fetchErrorMax' => FetchPolicy::label($fetch->errorMaxMinutes),
            'fetchRetryAfterMax' => FetchPolicy::label($fetch->retryAfterMaxMinutes),
            'errorThreshold' => (int) config('lacrue.fetch.error_threshold'),
            'silentDays' => (int) config('lacrue.fetch.silent_after_days'),
            'windowDaily' => (int) ($windows['daily'] ?? 3),
            'windowTwiceDaily' => (int) ($windows['twice_daily'] ?? 3),
            'windowWeekly' => (int) ($windows['weekly'] ?? 10),
            'halfLifeHours' => (float) config('lacrue.freshness.half_life_hours'),
            'randomSharePercent' => (int) config('lacrue.selection.random_share_percent'),
            // Valeurs effectives du tirage (bornées), pas la configuration brute.
            'priorityMaxPerSection' => app(DiversityPicker::class)->priorityCap(),
            'priorityLetterSharePercent' => app(DiversityPicker::class)->priorityLetterSharePercent(),
            'volumes' => array_map('intval', (array) config('lacrue.volumes')),
            // Listes de réputation des domaines (T37, ADR 047).
            'reputationLists' => array_values(array_map(
                static fn (string $n): string => ReputationList::LABELS[$n],
                array_filter((array) config('lacrue.reputation.lists'), static fn (mixed $n): bool => is_string($n) && isset(ReputationList::LABELS[$n])),
            )),
            'reputationTtlHours' => max(1, (int) config('lacrue.reputation.ttl_hours')),
            'pendingDays' => (int) config('lacrue.signup.pending_days'),
            // Rapport mensuel aux médias (T38) : seuil effectif (jamais sous 1) et nombre de mois.
            'reportMinCount' => app(MediaReports::class)->threshold(),
            'reportMonths' => app(MediaReports::class)->months(),
            // Reconfirmation (T36) : délais réellement appliqués par le calendrier.
            'reconfirmBannerDays' => ReconfirmationCalendar::fromConfig()->bannerAfterDays,
            'reconfirmPauseDays' => ReconfirmationCalendar::fromConfig()->pauseAfterDays,
            'reconfirmEraseMonths' => ReconfirmationCalendar::fromConfig()->eraseAfterMonths,
            // Fuseau par abonné (T41, ADR 022) : le tirage se compte dans le fuseau de l'instance.
            'instanceZone' => Timezones::shortLabel(Timezones::instance()),
            'proposedZones' => count(Timezones::proposed()),
        ];
    }
}
