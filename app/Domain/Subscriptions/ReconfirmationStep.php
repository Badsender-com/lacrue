<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

/** Où en est un abonné dans le calendrier de reconfirmation (T36, ADR 018). */
enum ReconfirmationStep: string
{
    /** Jamais confirmé (inscription en attente) : la reconfirmation ne le concerne pas. */
    case NotConfirmed = 'not_confirmed';

    /** Pause volontaire en cours : aucune lettre, donc aucune question posée ni aucun délai qui court. */
    case VoluntaryPause = 'voluntary_pause';

    /** Moins de N jours depuis la dernière confirmation : rien à demander. */
    case UpToDate = 'up_to_date';

    /** Le bandeau « Vous lisez toujours ? » s'affiche en tête des lettres. */
    case Banner = 'banner';

    /** Sans clic dans le délai : mettre en pause et envoyer le dernier message. */
    case Pause = 'pause';

    /** En pause faute de réponse : rien ne part, on attend une reprise. */
    case AwaitingResume = 'awaiting_resume';

    /** En pause faute de réponse depuis N mois : effacer l'adresse. */
    case Erase = 'erase';

    /** Le bandeau figure dans les lettres planifiées (une lettre qui part avant la pause le garde). */
    public function showsBanner(): bool
    {
        return $this === self::Banner || $this === self::Pause;
    }
}
