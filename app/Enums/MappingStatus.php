<?php

declare(strict_types=1);

namespace App\Enums;

/** Statut d'une correspondance catégorie vers thème (category_mappings.statut). */
enum MappingStatus: string
{
    case Proposed = 'proposed';
    case Validated = 'validated';
    case Rejected = 'rejected';
}
