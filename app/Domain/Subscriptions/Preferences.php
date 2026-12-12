<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
use App\Models\Subscriber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ce que le centre de préférences change (T21) : réglages, pause, désinscription, effacement.
 * Chaque action enregistrée par un bouton est un clic déclaré de l'abonné : elle vaut réponse à
 * « Vous lisez toujours ? » (T36, ADR 018), et reprend les envois d'une pause faute de réponse.
 */
final class Preferences
{
    public function __construct(private readonly Reconfirmation $reconfirmation) {}

    /** Durées de pause proposées. */
    public const PAUSES = ['1w' => '1 semaine', '1m' => '1 mois', '3m' => '3 mois'];

    /**
     * @param  array{frequency: Frequency, send_times: list<string>, weekly_day: int|null, themes: list<string>, countries: list<string>, regions: list<string>, subdivisions?: list<string>|null, formats: list<string>, investigations_only: bool, exclude_paywalled: bool, other_local_media: bool, max_items: int, timezone?: string}  $settings
     * @param  list<int>  $priority
     * @param  list<int>  $excluded
     */
    public function update(Subscriber $subscriber, array $settings, array $priority, array $excluded, bool $clicksConsent): void
    {
        if (isset($settings['timezone']) && ! Timezones::isAllowed($settings['timezone'])) {
            throw new InvalidArgumentException('Fuseau horaire inconnu.');
        }
        DB::transaction(function () use ($subscriber, $settings, $priority, $excluded, $clicksConsent): void {
            $subscriber->preferences()->updateOrCreate([], $settings);
            $subscriber->update(['clicks_consent' => $clicksConsent]);
            $subscriber->mediaChoices()->delete();
            foreach ($priority as $id) {
                $subscriber->mediaChoices()->create(['media_id' => $id, 'mode' => SubscriberMediaMode::Priority]);
            }
            foreach (array_diff($excluded, $priority) as $id) {
                $subscriber->mediaChoices()->create(['media_id' => $id, 'mode' => SubscriberMediaMode::Excluded]);
            }
        });
        $this->reconfirmation->record($subscriber);
    }

    /**
     * Choix pour un seul média, depuis le lien de la lettre : prioritaire, exclu, ou normal (null).
     * Ne touche ni aux autres médias ni aux réglages (la date des réglages ne bouge pas).
     */
    public function setMediaChoice(Subscriber $subscriber, int $mediaId, ?SubscriberMediaMode $mode): void
    {
        // updateOrCreate plutôt que « supprimer puis créer » : un double clic ne heurte pas la clé unique.
        if ($mode === null) {
            $subscriber->mediaChoices()->where('media_id', $mediaId)->delete();
        } else {
            $subscriber->mediaChoices()->updateOrCreate(['media_id' => $mediaId], ['mode' => $mode]);
        }
        $this->reconfirmation->record($subscriber);
    }

    public function pause(Subscriber $subscriber, string $duration, ?Carbon $now = null): Carbon
    {
        $now ??= Carbon::now();
        $until = match ($duration) {
            '1w' => $now->copy()->addWeek(),
            '1m' => $now->copy()->addMonthNoOverflow(),
            '3m' => $now->copy()->addMonthsNoOverflow(3),
            default => throw new InvalidArgumentException("Durée de pause inconnue : {$duration}"),
        };
        // Choisir une pause est un clic déclaré : le calendrier de reconfirmation repart d'ici, et
        // ne court pas pendant la pause (aucune lettre, donc aucune question posée).
        $this->reconfirmation->record($subscriber, $now);
        $subscriber->update(['paused_until' => $until]);

        return $until;
    }

    /** Reprise : fin de la pause volontaire, et de la pause faute de réponse (T36). */
    public function resume(Subscriber $subscriber): void
    {
        $this->reconfirmation->record($subscriber);
        $subscriber->update(['paused_until' => null]);
    }

    /**
     * Désinscription : l'abonné est effacé aussitôt, avec ses réglages, ses choix de médias et
     * ses éditions (décision du 21 novembre 2026, docs/vie-privee.md). Rien n'est gardé ; une
     * nouvelle inscription repart de zéro et passe de nouveau par la lettre de bienvenue.
     */
    public function unsubscribe(Subscriber $subscriber): void
    {
        $this->erase($subscriber);
    }

    /** Effacement complet : l'abonné, ses réglages et ses choix de médias (cascade). */
    public function erase(Subscriber $subscriber): void
    {
        $subscriber->delete();
    }
}
