<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Rôle d'un flux (ADR 033).
 *
 * - Letters : ses articles sont collectés et peuvent entrer dans les lettres (le cas général).
 * - Listen : flux de podcast qui double le site du média. Il est montré sur la fiche publique pour
 *   l'écoute, et lu par la collecte, mais n'y crée aucun article : un épisode dont la page est déjà
 *   un article connu du média donne à cet article son fichier son et le format podcast. La lettre
 *   renvoie toujours vers la page.
 */
enum FeedRole: string
{
    case Letters = 'letters';
    case Listen = 'listen';

    public function label(): string
    {
        return match ($this) {
            self::Letters => 'Lettres : ses articles sont collectés',
            self::Listen => 'Écoute : podcast qui double le site, montré sur la fiche, sans article créé',
        };
    }
}
