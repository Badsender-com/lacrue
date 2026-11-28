<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Réglages de la relève adaptative (T40, ADR 021) : bornes, paliers, historique, hystérésis.
 *
 * Les valeurs sont remises en ordre à la construction : une configuration incohérente
 * (borne basse au-dessus de la borne haute, palier hors bornes, borne sous 5 minutes)
 * donne toujours une règle applicable, jamais une lecture plus fréquente que la borne basse.
 */
final readonly class FetchPolicy
{
    /** Plancher absolu, quelle que soit la configuration : un serveur de média n'est jamais lu plus souvent. */
    public const FLOOR_MINUTES = 5;

    public int $minMinutes;

    public int $maxMinutes;

    /** @var non-empty-list<int> paliers croissants, bornes comprises */
    public array $steps;

    public int $initialMinutes;

    public int $historyDays;

    public int $slowerAfterReads;

    public int $errorMaxMinutes;

    public int $retryAfterMaxMinutes;

    /** @param  list<int>  $steps */
    public function __construct(
        int $minMinutes = 15,
        int $maxMinutes = 720,
        array $steps = [15, 30, 60, 120, 240, 360, 720, 1440],
        int $initialMinutes = 360,
        int $historyDays = 7,
        int $slowerAfterReads = 3,
        int $errorMaxMinutes = 360,
        int $retryAfterMaxMinutes = 1440,
    ) {
        $min = max(self::FLOOR_MINUTES, $minMinutes);
        $max = max($min, $maxMinutes);
        $kept = array_filter(array_map('intval', $steps), static fn (int $s): bool => $s > $min && $s < $max);
        $all = array_values(array_unique([$min, ...$kept, $max]));
        sort($all);

        $this->minMinutes = $min;
        $this->maxMinutes = $max;
        $this->steps = $all;
        $this->initialMinutes = $this->snap($initialMinutes);
        $this->historyDays = max(1, $historyDays);
        $this->slowerAfterReads = max(1, $slowerAfterReads);
        $this->errorMaxMinutes = max($min, $errorMaxMinutes);
        $this->retryAfterMaxMinutes = max($min, $retryAfterMaxMinutes);
    }

    public static function fromConfig(): self
    {
        $c = (array) config('lacrue.fetch.interval', []);

        return new self(
            (int) ($c['min_minutes'] ?? 15),
            (int) ($c['max_minutes'] ?? 720),
            array_values(array_map('intval', (array) ($c['steps'] ?? [15, 30, 60, 120, 240, 360, 720, 1440]))),
            (int) ($c['initial_minutes'] ?? 360),
            (int) ($c['history_days'] ?? 7),
            (int) ($c['slower_after_reads'] ?? 3),
            (int) ($c['error_max_minutes'] ?? 360),
            (int) ($c['retry_after_max_minutes'] ?? 1440),
        );
    }

    /** Le palier le plus proche (le plus court en cas d'égalité), dans les bornes. */
    public function snap(int $minutes): int
    {
        $best = $this->steps[0];
        foreach ($this->steps as $step) {
            if (abs($step - $minutes) < abs($best - $minutes)) {
                $best = $step;
            }
        }

        return $best;
    }

    /** Le palier juste en dessous (plus souvent), ou la borne basse. */
    public function below(int $minutes): int
    {
        $previous = $this->steps[0];
        foreach ($this->steps as $step) {
            if ($step >= $minutes) {
                break;
            }
            $previous = $step;
        }

        return $previous;
    }

    /** Le palier juste au-dessus (moins souvent), ou la borne haute. */
    public function above(int $minutes): int
    {
        foreach ($this->steps as $step) {
            if ($step > $minutes) {
                return $step;
            }
        }

        return $this->maxMinutes;
    }

    /** « 15 min », « 1 h », « 1 h 30 », « 24 h » : pour l'administration et « La règle ». */
    public static function label(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }
        $rest = $minutes % 60;

        return intdiv($minutes, 60).' h'.($rest === 0 ? '' : ' '.str_pad((string) $rest, 2, '0', STR_PAD_LEFT));
    }
}
