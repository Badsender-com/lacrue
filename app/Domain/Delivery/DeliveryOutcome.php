<?php

declare(strict_types=1);

namespace App\Domain\Delivery;

/** Ce que fait un événement de remise à l'abonné concerné (T35). */
enum DeliveryOutcome: string
{
    /** Adresse morte ou plainte : l'abonné est effacé. */
    case Erase = 'erase';
    /** Refus passager : un jour de rebond temporaire de plus. */
    case Soft = 'soft';
    /** Refus dû à l'expéditeur (authentification, réputation, blocage) : l'abonné n'y est pour rien. */
    case SenderSide = 'sender_side';
    /** Événement qu'on ne suit pas. */
    case Ignore = 'ignore';
}
