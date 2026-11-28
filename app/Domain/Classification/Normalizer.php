<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use Illuminate\Support\Str;

/**
 * Forme comparable d'un texte : minuscules, sans accents, ponctuation remplacée par des espaces.
 * « Répression - Prisons » devient « repression prisons ».
 */
final class Normalizer
{
    public function normalize(string $text): string
    {
        $ascii = Str::ascii($text, 'fr');
        $lower = strtolower($ascii);
        $spaced = (string) preg_replace('/[^a-z0-9]+/', ' ', $lower);

        return trim($spaced);
    }
}
