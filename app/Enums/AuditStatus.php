<?php

declare(strict_types=1);

namespace App\Enums;

/** État d'un flux à l'audit du 7 novembre 2026 (etat_audit). */
enum AuditStatus: string
{
    case Ok = 'ok';
    case Broken = 'broken';
    case Dormant = 'dormant';
}
