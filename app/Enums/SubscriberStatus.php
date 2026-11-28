<?php

declare(strict_types=1);

namespace App\Enums;

/** Statut d'un abonné. */
enum SubscriberStatus: string
{
    /** Inscrit, pas encore confirmé : seule la lettre de bienvenue part (ADR 007). */
    case Pending = 'pending';
    case Active = 'active';
    case Paused = 'paused';
    case Unsubscribed = 'unsubscribed';
}
