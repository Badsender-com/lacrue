<?php

declare(strict_types=1);

namespace App\Domain\Sending;

use App\Domain\Subscriptions\NextSend;
use App\Domain\Subscriptions\SendSlots;
use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Models\Subscriber;
use App\Models\SubscriberPreference;
use Carbon\CarbonImmutable;

/**
 * Quand part la lettre d'un abonné (T22, T41), dans son fuseau : les heures dues pendant une
 * passe d'envoi, et la prochaine heure affichée dans le centre de préférences.
 */
final class SendPlan
{
    /**
     * Heures d'envoi dues pour cet abonné dans ]$from, $now] (rattrapage d'une passe manquée),
     * plus l'heure manquée le jour d'un changement de réglages ; sans celles déjà enregistrées ni
     * celles d'une journée locale qui a déjà reçu ses lettres.
     *
     * @return list<CarbonImmutable> en UTC
     */
    public function due(Subscriber $subscriber, SubscriberPreference $preferences, CarbonImmutable $from, CarbonImmutable $now): array
    {
        $timezone = $preferences->zone();
        $receivingSince = $this->receivingSince($subscriber, $now);
        $changedAt = $preferences->updated_at?->toImmutable();

        // Le rattrapage ne sert qu'à une passe manquée : une heure tombée avant la confirmation,
        // pendant une pause ou avant le dernier changement de réglages n'était pas due.
        $notBefore = max(array_filter([$from, $receivingSince, $changedAt]));
        $slots = SendSlots::between($preferences->frequency, $preferences->send_times, $preferences->weekly_day, $notBefore, $now, $timezone);

        // Changement de réglages récent (dans la fenêtre de rattrapage) : l'heure du jour passée juste avant.
        if ($changedAt !== null && $changedAt->gte($from) && $changedAt->lte($now) && $receivingSince !== null) {
            $missed = SendSlots::missedOnChange($preferences->frequency, $preferences->send_times, $preferences->weekly_day, $changedAt, $receivingSince, $timezone);
            if ($missed !== null) {
                array_unshift($slots, $missed);
            }
        }

        return array_values(array_filter($slots, fn (CarbonImmutable $slot): bool => $this->isDue($subscriber, $preferences, $slot)));
    }

    /**
     * Une heure est due si elle n'a pas déjà son édition et si sa journée locale a reçu moins de
     * lettres que son rang (une par jour, deux pour « deux fois par jour »). À appeler juste avant
     * d'enregistrer l'édition : le décompte suit les éditions de la passe en cours.
     */
    public function isDue(Subscriber $subscriber, SubscriberPreference $preferences, CarbonImmutable $slot): bool
    {
        if ($subscriber->editions()->where('scheduled_for', $slot)->exists()) {
            return false;
        }
        $timezone = $preferences->zone();

        // Hebdomadaire : une lettre au plus sur les 6 derniers jours, quel que soit le fuseau (un
        // changement de fuseau vers l'ouest ferait sinon tomber un second lundi local le même jour).
        if ($preferences->frequency === Frequency::Weekly
            && $subscriber->editions()
                ->where('scheduled_for', '>', $slot->subDays(6))
                ->where('scheduled_for', '<', $slot)
                ->where('status', '!=', EditionStatus::Cancelled)
                ->exists()) {
            return false;
        }

        [$start, $end] = SendSlots::localDay($slot, $timezone);
        $received = $subscriber->editions()
            ->where('scheduled_for', '>=', $start)
            ->where('scheduled_for', '<', $end)
            ->where('status', '!=', EditionStatus::Cancelled)
            ->count();

        return $received < SendSlots::rankInDay($preferences->send_times, $slot, $timezone);
    }

    /**
     * Prochaine lettre affichée au lecteur : pendant une pause, la première heure d'envoi après
     * sa fin ; sinon l'heure manquée du jour de son changement si elle part à la passe suivante
     * (l'instant présent), ou la prochaine heure d'envoi qui sera vraiment due.
     */
    public function next(Subscriber $subscriber, SubscriberPreference $preferences, CarbonImmutable $now): ?CarbonImmutable
    {
        $paused = $subscriber->paused_until?->toImmutable();
        $cursor = $paused !== null && $paused->gt($now) ? $paused : $now;
        if ($cursor->eq($now)) {
            $catchUp = max(0, (int) config('lacrue.send.catch_up_minutes', 15));
            if ($this->due($subscriber, $preferences, $now->subMinutes($catchUp), $now) !== []) {
                return $now;
            }
        }

        $next = null;
        for ($i = 0; $i < 4; $i++) {
            $next = NextSend::after($preferences->frequency, $preferences->send_times, $preferences->weekly_day, $cursor, $preferences->zone());
            if ($next === null || $this->isDue($subscriber, $preferences, $next)) {
                return $next;
            }
            $cursor = $next;
        }

        return $next;
    }

    /** Depuis quand l'abonné reçoit les lettres : confirmation, ou fin d'une pause déjà passée. */
    private function receivingSince(Subscriber $subscriber, CarbonImmutable $now): ?CarbonImmutable
    {
        $confirmed = $subscriber->confirmed_at?->toImmutable();
        $paused = $subscriber->paused_until?->toImmutable();

        $dates = array_filter([$confirmed, $paused !== null && $paused->lte($now) ? $paused : null]);

        return $dates === [] ? null : max($dates);
    }
}
