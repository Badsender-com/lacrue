<?php

declare(strict_types=1);

namespace App\Domain\Images;

/**
 * Usage d'une copie d'image, qui décide de son allègement (ImageSlimmer).
 *
 * - Article : image de tête de la lettre, réduite et réencodée en JPEG.
 * - Logo : logo d'un média, recadré sur son contenu puis entouré d'une marge régulière de son
 *   propre fond, en PNG (texte net). Il reste lisible et aéré sur une page en mode sombre.
 * - Icon : favicon d'un média, carré réduit à 256 px au plus, en PNG avec sa transparence.
 */
enum ImagePurpose: string
{
    case Article = 'article';
    case Logo = 'logo';
    case Icon = 'icon';
}
