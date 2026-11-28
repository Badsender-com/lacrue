<?php

declare(strict_types=1);

namespace App\Http\Forms;

use Illuminate\Http\Request;

/**
 * Lit un champ texte d'un formulaire public. Un champ envoyé en tableau (« email[]=… », robots et
 * scanners) donne une chaîne vide au lieu d'une erreur « Array to string conversion » (erreur 500).
 */
final class Text
{
    public static function of(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }
}
