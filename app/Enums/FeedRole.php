<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Rôle d'un flux (ADR 033).
 *
 * - Letters : ses articles sont collectés et peuvent entrer dans les lettres (le cas général).
 * - Listen : podcast ou chaîne vidéo à écouter ou regarder ailleurs que sur le site (hébergeur de
 *   podcast, PeerTube…), ou qui double le site. Il est montré sur la fiche publique, et lu par la
 *   collecte, mais n'y crée aucun article : un épisode de podcast dont la page est déjà un article
 *   connu du média donne à cet article son fichier son et le format podcast. La lettre renvoie
 *   toujours vers une page du média.
 */
enum FeedRole: string
{
    case Letters = 'letters';
    case Listen = 'listen';

    public function label(): string
    {
        return match ($this) {
            self::Letters => 'Lettres : ses articles sont collectés',
            self::Listen => 'Écoute : podcast ou chaîne vidéo montrés sur la fiche, sans article créé',
        };
    }
}
