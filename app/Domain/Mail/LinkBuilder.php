<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Liens sortants de la lettre. Aucun ne porte d'identifiant d'abonné (règle « pas de profilage »).
 * Deux implémentations : UtmLinkBuilder (lien direct) et RedirectLinkBuilder (lien compté, T25).
 */
interface LinkBuilder
{
    public function article(int $articleId, int $mediaId, string $url): string;

    public function newsletter(int $mediaId, string $url): string;
}
