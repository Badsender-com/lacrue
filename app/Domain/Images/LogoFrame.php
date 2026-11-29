<?php

declare(strict_types=1);

namespace App\Domain\Images;

use GdImage;

/**
 * Cadre d'un logo (ADR 019) : le logo, posé sur un fond blanc s'il est transparent, est recadré sur
 * son contenu (tout ce qui diffère de la couleur de son pourtour), puis entouré d'une marge égale sur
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

    /** Distance au bord de l'anneau où se lit la couleur du fond, en pixels. */
    public const RING_INSET = 2;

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
     * Boîte du contenu, cherchée à l'intérieur de l'anneau du bord : les premières rangées d'un JPEG
     * portent souvent un liseré plus clair qui n'est pas du logo. Quand le contenu atteint l'anneau,
     * c'est que le logo touche le bord : la boîte s'étend alors jusqu'au bord de ce côté.
     *
     * @param  array{int, int, int}  $background
     * @return array{int, int, int, int} gauche, haut, droite, bas (droite < gauche si vide)
     */
    private static function contentBox(GdImage $image, int $width, int $height, array $background): array
    {
        $inset = min(self::RING_INSET, intdiv($width - 1, 2), intdiv($height - 1, 2));
        $left = $width;
        $top = $height;
        $right = -1;
        $bottom = -1;
        for ($y = $inset; $y < $height - $inset; $y++) {
            for ($x = $inset; $x < $width - $inset; $x++) {
                [$r, $g, $b] = self::rgb($image, $x, $y);
                if (abs($r - $background[0]) + abs($g - $background[1]) + abs($b - $background[2]) > self::TOLERANCE) {
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                }
            }
        }
        if ($right < $left) {
            return [$left, $top, $right, $bottom];
        }

        return [
            $left === $inset ? 0 : $left,
            $top === $inset ? 0 : $top,
            $right === $width - 1 - $inset ? $width - 1 : $right,
            $bottom === $height - 1 - $inset ? $height - 1 : $bottom,
        ];
    }

    /**
     * Couleur du fond : la médiane, canal par canal, des pixels d'un anneau pris à quelques pixels du
     * bord. Un bout de logo qui touche le bord n'y pèse pas tant qu'il n'en couvre pas la moitié ; le
     * bruit d'un JPEG (coins qui dérivent, première rangée de pixels plus claire) ne décale pas la
     * marge par rapport à l'aplat réel.
     *
     * @return array{int, int, int}
     */
    private static function background(GdImage $image, int $width, int $height): array
    {
        $inset = min(self::RING_INSET, intdiv($width - 1, 2), intdiv($height - 1, 2));
        [$x0, $y0, $x1, $y1] = [$inset, $inset, $width - 1 - $inset, $height - 1 - $inset];
        $channels = [[], [], []];
        $add = static function (int $x, int $y) use ($image, &$channels): void {
            foreach (self::rgb($image, $x, $y) as $i => $value) {
                $channels[$i][] = $value;
            }
        };
        for ($x = $x0; $x <= $x1; $x++) {
            $add($x, $y0);
            $add($x, $y1);
        }
        for ($y = $y0 + 1; $y < $y1; $y++) {
            $add($x0, $y);
            $add($x1, $y);
        }

        return [self::median($channels[0]), self::median($channels[1]), self::median($channels[2])];
    }

    /** @param  list<int>  $values */
    private static function median(array $values): int
    {
        sort($values);

        return $values[intdiv(count($values), 2)] ?? 0;
    }

    /** @return array{int, int, int} */
    private static function rgb(GdImage $image, int $x, int $y): array
    {
        $rgb = imagecolorat($image, $x, $y);

        return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
    }
}
