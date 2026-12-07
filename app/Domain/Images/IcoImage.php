<?php

declare(strict_types=1);

namespace App\Domain\Images;

/**
 * Fichier ICO (favicon.ico) : beaucoup de sites, WordPress en tête, n'ont pas d'autre icône, et un
 * ICO récent contient souvent un PNG entier (256 × 256 px chez Bon Pote). On en tire le plus grand
 * PNG, qui passe ensuite par la même inspection que toute image (ImageInspector) ; un ICO qui ne
 * contient que des images BMP reste refusé. Lecture bornée : chaque entrée est vérifiée contre la
 * taille du fichier, rien n'est décodé ici.
 */
final class IcoImage
{
    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    private const MAX_ENTRIES = 64;

    /** Le plus grand PNG contenu dans un ICO, ou null : pas un ICO, ou aucun PNG dedans. */
    public static function largestPng(string $bytes): ?string
    {
        $length = strlen($bytes);
        // En-tête : réservé (0), type (1 = icône), nombre d'images.
        if ($length < 6 || substr($bytes, 0, 4) !== "\x00\x00\x01\x00") {
            return null;
        }
        $count = unpack('v', substr($bytes, 4, 2))[1] ?? 0;
        if ($count < 1 || $count > self::MAX_ENTRIES || $length < 6 + 16 * $count) {
            return null;
        }

        $best = null;
        $bestSize = -1;
        for ($i = 0; $i < $count; $i++) {
            $entry = unpack('Cwidth/Cheight/x6/Vsize/Voffset', substr($bytes, 6 + 16 * $i, 16));
            if ($entry === false) {
                continue;
            }
            $size = (int) $entry['size'];
            $offset = (int) $entry['offset'];
            if ($size < 8 || $offset < 6 + 16 * $count || $offset + $size > $length) {
                continue;
            }
            if (substr($bytes, $offset, 8) !== self::PNG_SIGNATURE) {
                continue; // image BMP : non reprise
            }
            $side = ($entry['width'] === 0 ? 256 : (int) $entry['width']) * ($entry['height'] === 0 ? 256 : (int) $entry['height']);
            if ($side > $bestSize) {
                $best = substr($bytes, $offset, $size);
                $bestSize = $side;
            }
        }

        return $best;
    }
}
