<?php

declare(strict_types=1);

namespace App\Domain\Reputation;

/** Ce qu'une liste de réputation répond pour un nom. */
enum ListAnswer: string
{
    case Listed = 'listed';
    case Clean = 'clean';
    /** Requête refusée (résolveur public, quota), réponse inattendue ou panne DNS : on ne sait pas. */
    case Unknown = 'unknown';
}
