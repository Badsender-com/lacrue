<?php

declare(strict_types=1);

namespace App\Enums;

/** Média suivi en priorité ou écarté par l'abonné. */
enum SubscriberMediaMode: string
{
    case Priority = 'priority';
    case Excluded = 'excluded';
}
