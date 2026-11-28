<?php

declare(strict_types=1);

namespace App\Domain\Images;

use InvalidArgumentException;

/**
 * Dimensions de la copie : la lettre affiche l'image sur 520 px de large ; la copie en garde au plus
 * le double (écrans denses), sans jamais agrandir, et en gardant les proportions.
 */
final class ImageDimensions
{
    public const DISPLAY_WIDTH = 520;

    public const MAX_WIDTH = 2 * self::DISPLAY_WIDTH;

    /** @return array{0: int, 1: int} largeur et hauteur de la copie */
    public static function fit(int $width, int $height, int $maxWidth = self::MAX_WIDTH): array
    {
        if ($width < 1 || $height < 1 || $maxWidth < 1) {
            throw new InvalidArgumentException('Dimensions invalides.');
        }
        if ($width <= $maxWidth) {
            return [$width, $height];
        }

        return [$maxWidth, max(1, (int) round($height * $maxWidth / $width))];
    }
}
