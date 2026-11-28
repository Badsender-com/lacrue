<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\Frequency;
use Carbon\CarbonImmutable;

/**
 * Prochaine heure d'envoi d'après le rythme choisi (heure de l'instance), strictement après
 * un instant donné. Sert au centre de préférences ; les envois planifiés (T22) et l'en-tête
 * Expires (T23) s'appuieront dessus.
 */
final class NextSend
{
    /**
     * @param  list<string>  $times  « 07:00 »
     * @param  int|null  $weeklyDay  1 = lundi … 7 = dimanche
     */
    public static function after(Frequency $frequency, array $times, ?int $weeklyDay, CarbonImmutable $after, string $timezone): ?CarbonImmutable
    {
        if ($times === [] || ($frequency === Frequency::Weekly && $weeklyDay === null)) {
            return null;
        }
        sort($times);
        $local = $after->setTimezone($timezone);

        for ($day = 0; $day <= 7; $day++) {
            $date = $local->startOfDay()->addDays($day);
            if ($frequency === Frequency::Weekly && $date->dayOfWeekIso !== $weeklyDay) {
                continue;
            }
            foreach ($times as $time) {
                [$h, $m] = array_map('intval', explode(':', $time));
                $candidate = $date->setTime($h, $m);
                if ($candidate->greaterThan($local)) {
                    return $candidate->utc();
                }
            }
        }

        return null;
    }

    /**
     * Dernière heure d'envoi d'après le rythme choisi, au plus tard à l'instant donné (inclus).
     * Sert à la lettre de bienvenue : elle reprend l'édition de ce créneau (ADR 012).
     *
     * @param  list<string>  $times  « 07:00 »
     * @param  int|null  $weeklyDay  1 = lundi … 7 = dimanche
     */
    public static function before(Frequency $frequency, array $times, ?int $weeklyDay, CarbonImmutable $at, string $timezone): ?CarbonImmutable
    {
        if ($times === [] || ($frequency === Frequency::Weekly && $weeklyDay === null)) {
            return null;
        }
        rsort($times);
        $local = $at->setTimezone($timezone);

        for ($day = 0; $day <= 7; $day++) {
            $date = $local->startOfDay()->subDays($day);
            if ($frequency === Frequency::Weekly && $date->dayOfWeekIso !== $weeklyDay) {
                continue;
            }
            foreach ($times as $time) {
                [$h, $m] = array_map('intval', explode(':', $time));
                $candidate = $date->setTime($h, $m);
                if ($candidate->lessThanOrEqualTo($local)) {
                    return $candidate->utc();
                }
            }
        }

        return null;
    }
}
