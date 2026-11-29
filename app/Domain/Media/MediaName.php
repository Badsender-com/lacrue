<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Le nom d'un média dans une phrase : « d’Acrimed », « du Média », « aux Jours ».
 *
 * L'article d'un titre se contracte avec « de » et « à » (« Le Monde diplomatique » donne « du Monde
 * diplomatique »), « de » s'élide devant une voyelle. « La » et « L’ » restent tels quels. Devant un h,
 * pas d'élision : la plupart des titres en h (« Hors-Série ») se lisent avec un h aspiré.
 * Un nom qui commence déjà par « À » ou « Au » ne prend pas « à » devant lui (« à À bâbord ! ») :
 * il devient « au média À bâbord ! ».
 */
final class MediaName
{
    private const VOWELS = 'aàâäeéèêëiîïoôöuùûüyœæ';

    /** « de » suivi du nom : « d’Acrimed », « du Média », « des Jours », « de La Brèche ». */
    public static function of(string $name): string
    {
        $name = trim($name);
        if (preg_match('/^le\s+(.+)$/iu', $name, $m) === 1) {
            return 'du '.$m[1];
        }
        if (preg_match('/^les\s+(.+)$/iu', $name, $m) === 1) {
            return 'des '.$m[1];
        }

        return self::startsWithVowel($name) ? 'd’'.$name : 'de '.$name;
    }

    /** « à » suivi du nom : « à Acrimed », « au Média », « aux Jours », « à La Brèche », « au média À bâbord ! ». */
    public static function to(string $name): string
    {
        $name = trim($name);
        if (preg_match('/^(à|au|aux)(\s|$)/iu', $name) === 1) {
            return 'au média '.$name;
        }
        if (preg_match('/^le\s+(.+)$/iu', $name, $m) === 1) {
            return 'au '.$m[1];
        }
        if (preg_match('/^les\s+(.+)$/iu', $name, $m) === 1) {
            return 'aux '.$m[1];
        }

        return 'à '.$name;
    }

    private static function startsWithVowel(string $name): bool
    {
        $first = mb_strtolower(mb_substr($name, 0, 1));

        return $first !== '' && mb_strpos(self::VOWELS, $first) !== false;
    }
}
