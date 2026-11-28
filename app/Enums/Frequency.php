<?php

declare(strict_types=1);

namespace App\Enums;

/** Rythme d'envoi choisi par l'abonné. */
enum Frequency: string
{
    case Daily = 'daily';
    case TwiceDaily = 'twice_daily';
    case Weekly = 'weekly';
}
