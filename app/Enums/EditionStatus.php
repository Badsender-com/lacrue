<?php

declare(strict_types=1);

namespace App\Enums;

/** Statut d'une édition (un envoi composé pour un abonné). */
enum EditionStatus: string
{
    case Composed = 'composed';
    case Sent = 'sent';
    case Empty = 'empty';
    case Failed = 'failed';
    /** L'abonné s'est désinscrit ou mis en pause entre la composition et l'envoi. */
    case Cancelled = 'cancelled';
}
