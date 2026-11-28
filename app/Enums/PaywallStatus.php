<?php

declare(strict_types=1);

namespace App\Enums;

/** Statut payant d'un média (statut_payant). */
enum PaywallStatus: string
{
    case Free = 'free';
    case Mixed = 'mixed';
    case Paid = 'paid';
}
