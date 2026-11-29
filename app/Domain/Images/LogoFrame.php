<?php

declare(strict_types=1);

namespace App\Domain\Images;

use GdImage;

/**
 * Cadre d'un logo (ADR 019) : le logo, posé sur un fond blanc s'il est transparent, est recadré sur
 * son contenu (tout ce qui diffère de la couleur de la plupart de ses coins), puis entouré d'une marge égale sur
 * les quatre côtés, de la couleur de son fond. Un logo collé au bord devient ainsi une plaque aérée,
 * et un logo déjà entouré de vide n'en garde que la marge voulue.
 */
final class LogoFrame
{
    /** Écart de couleur (somme des trois canaux) au-delà duquel un pixel n'est plus du fond. */
    public const TOLERANCE = 48;

    /** Marge, en part du plus petit côté du contenu. */
    public const MARGIN_SHARE = 0.25;

    /** Marge minimale, en pixels. */
    public const MIN_MARGIN = 8;

    /** @throws ImageCopyFailed quand le logo n'a aucun contenu visible sur son fond */
    public static function apply(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $background = self::background($image, $width, $height);

        [$left, $top, $right, $bottom] = self::contentBox($image, $width, $height, $background);
        if ($right < $left || $bottom < $top) {
            throw new ImageCopyFailed('Logo invisible sur un fond blanc (logo clair sur fond transparent ?) : il en faut une version foncée.');
        }

        $contentWidth = $right - $left + 1;
        $contentHeight = $bottom - $top + 1;
        $margin = max(self::MIN_MARGIN, (int) round(min($contentWidth, $contentHeight) * self::MARGIN_SHARE));

        $framed = imagecreatetruecolor($contentWidth + 2 * $margin, $contentHeight + 2 * $margin);
        if (! $framed instanceof GdImage) {
            throw new ImageCopyFailed('Cadre du logo impossible.');
        }
        imagefill($framed, 0, 0, (int) imagecolorallocate($framed, ...$background));
        imagecopy($framed, $image, $margin, $margin, $left, $top, $contentWidth, $contentHeight);

        return $framed;
    }

    /**
     * Marge réelle d'une image autour de son contenu : [gauche, haut, droite, bas] en pixels, ou null
     * quand rien ne se détache du fond. Sert aux tests et au contrôle des copies.
     *
     * @return array{int, int, int, int}|null
     */
    public static function margins(GdImage $image): ?array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        [$left, $top, $right, $bottom] = self::contentBox($image, $width, $height, self::background($image, $width, $height));

        return $right < $left ? null : [$left, $top, $width - 1 - $right, $height - 1 - $bottom];
    }

    /**
     * @param  array{int, int, int}  $background
     * @return array{int, int, int, int} gauche, haut, droite, bas (droite < gauche si vide)
     */
    private static function contentBox(GdImage $image, int $width, int $height, array $background): array
    {
        $left = $width;
        $top = $height;
        $right = -1;
        $bottom = -1;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                [$r, $g, $b] = self::rgb($image, $x, $y);
                if (abs($r - $background[0]) + abs($g - $background[1]) + abs($b - $background[2]) > self::TOLERANCE) {
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                }
            }
        }

        return [$left, $top, $right, $bottom];
    }

    /**
     * Couleur du fond : celle que partagent le plus de coins (un coin peut porter un bout du logo).
     *
     * @return array{int, int, int}
     */
    private static function background(GdImage $image, int $width, int $height): array
    {
        $corners = [self::rgb($image, 0, 0), self::rgb($image, $width - 1, 0), self::rgb($image, 0, $height - 1), self::rgb($image, $width - 1, $height - 1)];
        $votes = array_count_values(array_map(static fn (array $c): string => implode(',', $c), $corners));
        arsort($votes);

        return array_map('intval', explode(',', (string) array_key_first($votes))) + [0, 0, 0];
    }

    /** @return array{int, int, int} */
    private static function rgb(GdImage $image, int $x, int $y): array
    {
        $rgb = imagecolorat($image, $x, $y);

        return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
    }
}
