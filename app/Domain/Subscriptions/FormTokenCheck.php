<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

/** Résultat de la vérification du jeton d'un formulaire public. */
enum FormTokenCheck
{
    case Valid;
    /** Envoyé avant le délai minimum : un robot. */
    case TooFast;
    /** Resté ouvert plus longtemps que permis : on redemande l'envoi. */
    case Expired;
    /** Absent, modifié, signé par une autre clé ou daté dans le futur. */
    case Invalid;
}
