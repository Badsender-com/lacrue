<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\Frequency;
use Carbon\CarbonImmutable;

/**
 * Heures d'envoi d'un abonné dans son fuseau (T41, ADR 022), sans base ni horloge.
 *
 * - Une heure d'envoi est une heure locale (« 7 h à Montréal ») ; elle est convertie en UTC pour
 *   chaque jour, donc suit les changements d'heure du fuseau du lecteur, pas ceux de Paris.
 * - Heure locale qui n'existe pas (passage à l'heure d'été) : décalée de la durée du saut
 *   (2 h 30 devient 3 h 30), comme le fait PHP. Heure locale qui existe deux fois (retour à
 *   l'heure d'hiver) : la première seulement. Les heures proposées (6 h – 22 h) ne tombent dans
 *   aucun changement d'heure des fuseaux proposés ; la règle sert aux autres fuseaux et réglages.
 * - Une journée locale ne reçoit jamais plus de lettres que le rythme n'en prévoit (une, deux
 *   pour « deux fois par jour ») : c'est ce qui empêche un double envoi le jour où le lecteur
 *   change de fuseau ou d'heure (rankInDay).
 */
final class SendSlots
{
    /**
     * Heures d'envoi tombées dans [$from, $to], en UTC, dans l'ordre.
     *
     * @param  list<string>  $times  « 07:00 », heure locale du lecteur
     * @return list<CarbonImmutable>
     */
    public static function between(Frequency $frequency, array $times, ?int $weeklyDay, CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        $slots = [];
        $cursor = $from->subSecond();
        while (($next = NextSend::after($frequency, $times, $weeklyDay, $cursor, $timezone)) !== null && $next->lte($to)) {
            if ($next->gte($from)) {
                $slots[] = $next;
            }
            $cursor = $next;
        }

        return $slots;
    }

    /**
     * Journée locale d'un instant, [début, fin[ en UTC (23 ou 25 heures les jours de changement d'heure).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function localDay(CarbonImmutable $at, string $timezone): array
    {
        $start = $at->setTimezone($timezone)->startOfDay();

        return [$start->utc(), $start->addDay()->startOfDay()->utc()];
    }

    /**
     * Rang d'une heure d'envoi dans sa journée locale : 1 pour la première, 2 pour la seconde
     * (deux fois par jour). Une heure n'est due que si la journée a reçu moins de lettres que son rang.
     *
     * @param  list<string>  $times
     */
    public static function rankInDay(array $times, CarbonImmutable $slot, string $timezone): int
    {
        $date = $slot->setTimezone($timezone)->startOfDay();
        $rank = 0;
        foreach (array_values(array_unique($times)) as $time) {
            [$h, $m] = array_map('intval', explode(':', $time));
            if ($date->setTime($h, $m)->lte($slot)) {
                $rank++;
            }
        }

        return max(1, $rank);
    }

    /**
     * Le jour où le lecteur change ses réglages (fuseau ou heure) : la dernière heure d'envoi des
     * nouveaux réglages tombée plus tôt dans la même journée locale, avant le changement, alors
     * qu'il recevait déjà les lettres. Elle n'était pas due avec les anciens réglages ; sans elle,
     * le lecteur passé de Montréal à Paris à 10 h ne recevrait rien ce jour-là. Elle ne part que si
     * la journée n'a pas déjà reçu sa lettre (rankInDay).
     *
     * @param  list<string>  $times
     * @param  CarbonImmutable  $receivingSince  confirmation, fin de pause : rien n'est rattrapé avant
     */
    public static function missedOnChange(Frequency $frequency, array $times, ?int $weeklyDay, CarbonImmutable $changedAt, CarbonImmutable $receivingSince, string $timezone): ?CarbonImmutable
    {
        $last = NextSend::before($frequency, $times, $weeklyDay, $changedAt, $timezone);
        if ($last === null || ! $last->lt($changedAt)) {
            return null;
        }
        [$dayStart] = self::localDay($changedAt, $timezone);

        return $last->gte($dayStart) && $last->gt($receivingSince) ? $last : null;
    }
}
