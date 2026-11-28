<?php

declare(strict_types=1);

namespace App\Enums;

/** Article réservé aux abonnés (payant) : oui, non, ou inconnu. */
enum Paywalled: string
{
    case Yes = 'yes';
    case No = 'no';
    case Unknown = 'unknown';
}
