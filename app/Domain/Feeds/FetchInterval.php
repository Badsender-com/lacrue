<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\FetchPace;
use DateTimeImmutable;

/**
 * Relève adaptative (T40, ADR 021) : intervalle avant la prochaine lecture d'un flux. Sans base de données.
 *
 * 1. Palier cible : on compte, sur l'historique récent (7 jours par défaut), le plus grand nombre d'articles
 *    parus dans une même fenêtre de la durée de chaque palier. Le palier cible est le plus long pour lequel
 *    ce nombre ne dépasse jamais la moitié des articles que le flux affiche : entre deux lectures, le flux
 *    garde toujours au moins la moitié de ses articles déjà connus. Une rafale publiée d'un coup (dans la
 *    durée du plus petit palier) ne rapproche pas les lectures : lire plus souvent ne la verrait pas mieux.
 * 2. Hystérésis : plus souvent tout de suite (un palier par lecture ; directement au palier cible si tous
 *    les articles lus étaient nouveaux, signe qu'on a pu en manquer, ou à la première lecture) ; moins
 *    souvent seulement après N lectures de suite qui le permettent, et d'un seul palier.
 * 3. Toujours entre la borne basse et la borne haute de la configuration.
 */
final class FetchInterval
{
    /** Une date de publication jusqu'à une heure après la collecte passe (horloges décalées) ; au-delà, elle est fausse. */
    public const CLOCK_TOLERANCE_SECONDS = 3600;

    public function __construct(private readonly FetchPolicy $policy = new FetchPolicy) {}

    public function policy(): FetchPolicy
    {
        return $this->policy;
    }

    /**
     * Moment de parution retenu pour mesurer le rythme : la date du flux, sauf si elle manque ou tombe
     * après la collecte (dates dans le futur vues à l'audit) ; alors l'heure de collecte.
     */
    public static function moment(?DateTimeImmutable $published, DateTimeImmutable $seen): DateTimeImmutable
    {
        if ($published === null || $published->getTimestamp() > $seen->getTimestamp() + self::CLOCK_TOLERANCE_SECONDS) {
            return $seen;
        }

        return $published;
    }

    public function decide(FetchHistory $history, DateTimeImmutable $now): FetchDecision
    {
        $policy = $this->policy;
        $current = $policy->snap($history->currentMinutes);
        $target = $this->target($history->moments, $history->feedSize, $now);
        $fullRead = ! $history->notModified && ! $history->firstRead;

        // Tous les articles lus sont nouveaux : le flux s'est entièrement renouvelé depuis la lecture
        // précédente, des articles ont pu passer sans être vus. On rapproche tout de suite.
        $loss = $fullRead && $history->feedSize > 0 && $history->newCount > 0 && $history->knownCount === 0;
        if ($loss) {
            return new FetchDecision(min($target, $policy->below($current)), FetchPace::Loss, 0, $target);
        }

        // Première lecture : l'intervalle de départ n'a rien d'observé, on va droit au palier cible s'il est plus court.
        if ($history->firstRead && $target < $current) {
            return new FetchDecision($target, FetchPace::Busy, 0, $target);
        }

        // Plus de la moitié du flux renouvelée depuis la lecture précédente : trop juste, un palier plus souvent.
        $tight = $fullRead && $history->newCount > $this->capacity($history->feedSize);
        if ($tight || $target < $current) {
            return new FetchDecision($policy->below($current), FetchPace::Busy, 0, $target);
        }

        if ($target > $current) {
            $reads = $history->slowerReads + 1;
            if ($reads >= $policy->slowerAfterReads) {
                return new FetchDecision($policy->above($current), FetchPace::Calm, 0, $target);
            }

            return new FetchDecision($current, FetchPace::Calm, $reads, $target);
        }

        return new FetchDecision($current, FetchPace::Steady, 0, $target);
    }

    /**
     * Le plus long palier que le rythme observé permet.
     *
     * @param  list<DateTimeImmutable>  $moments
     */
    public function target(array $moments, int $feedSize, DateTimeImmutable $now): int
    {
        $steps = $this->policy->steps;
        if ($feedSize <= 0) {
            return $this->policy->maxMinutes; // flux vide : rien à manquer
        }

        $to = $now->getTimestamp() + self::CLOCK_TOLERANCE_SECONDS;
        $from = $now->getTimestamp() - $this->policy->historyDays * 86400;
        $timestamps = [];
        foreach ($moments as $moment) {
            $t = $moment->getTimestamp();
            if ($t >= $from && $t <= $to) {
                $timestamps[] = $t;
            }
        }
        sort($timestamps);

        $limit = max($this->capacity($feedSize), self::mostWithin($timestamps, $steps[0] * 60));
        $best = $steps[0];
        foreach ($steps as $step) {
            if (self::mostWithin($timestamps, $step * 60) > $limit) {
                break;
            }
            $best = $step;
        }

        return $best;
    }

    /**
     * Reprise après une erreur : l'attente double à chaque échec, jusqu'au plafond de la configuration
     * (ou l'intervalle normal du flux s'il est plus long : une erreur ne fait jamais lire plus souvent).
     * Une attente demandée par le serveur (Retry-After) est respectée, dans la limite de son plafond.
     */
    public function afterError(int $currentMinutes, int $consecutiveErrors, ?int $retryAfterSeconds = null): int
    {
        $policy = $this->policy;
        $factor = 2 ** min(max($consecutiveErrors - 1, 0), 5);
        $wait = max($policy->minMinutes, min(max($policy->errorMaxMinutes, $currentMinutes), $currentMinutes * $factor));

        if ($retryAfterSeconds !== null && $retryAfterSeconds > 0) {
            $wait = max($wait, min($policy->retryAfterMaxMinutes, (int) ceil($retryAfterSeconds / 60)));
        }

        return $wait;
    }

    /** Articles nouveaux qu'un flux peut recevoir entre deux lectures sans risque : la moitié de ce qu'il affiche. */
    private function capacity(int $feedSize): int
    {
        return max(1, intdiv($feedSize, 2));
    }

    /**
     * Le plus grand nombre de moments compris dans une même fenêtre de $seconds secondes.
     *
     * @param  list<int>  $sorted  horodatages triés
     */
    private static function mostWithin(array $sorted, int $seconds): int
    {
        $most = 0;
        $start = 0;
        $count = count($sorted);
        for ($end = 0; $end < $count; $end++) {
            while ($seconds <= $sorted[$end] - $sorted[$start]) {
                $start++;
            }
            $most = max($most, $end - $start + 1);
        }

        return $most;
    }
}
