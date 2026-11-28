<?php

declare(strict_types=1);

namespace App\Enums;

/** Statut payant d'un média (statut_payant). */
enum PaywallStatus: string
{
    case Free = 'free';
    case Mixed = 'mixed';
    case Paid = 'paid';

    /** Phrase de la fiche publique du média. */
    public function sentence(): string
    {
        return match ($this) {
            self::Free => 'Accès libre à tous les articles',
            self::Mixed => 'Certains articles sont réservés aux abonnés',
            self::Paid => 'Tous les articles sont réservés aux abonnés',
        };
    }
}
