<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statut d'une correspondance catégorie vers thème (category_mappings.statut) : proposée, validée
 * (avec un thème), écartée (ignorée : elle ne range rien), ou hors sélection (ADR 027 : elle ne
 * range rien, et un article qui la porte n'entre jamais dans une lettre, comme les appels aux dons).
 */
enum MappingStatus: string
{
    case Proposed = 'proposed';
    case Validated = 'validated';
    case Rejected = 'rejected';
    case Excluded = 'excluded';
}
