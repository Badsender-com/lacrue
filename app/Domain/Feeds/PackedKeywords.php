<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Mots-clés collés dans une seule balise, séparés par des virgules (Mediapart :
 * `<dc:subject>A la Une, Gauche(s), Parti socialiste</dc:subject>`).
 *
 * Une virgule ne suffit pas à dire qu'une catégorie est une liste : beaucoup de rubriques
 * légitimes en contiennent (« Polices, violences policières, répression », « On a vu, lu, joué »).
 * Le découpage n'est donc décidé que pour un flux entier, par FeedParser (voir packsSubjects()),
 * ou pour un média choisi à la main (commande lacrue:split-packed-categories).
 */
final class PackedKeywords
{
    /**
     * Découpe aux virgules : chaque morceau sans espaces autour, morceaux vides écartés,
     * sans doublon, dans l'ordre.
     *
     * @return list<string>
     */
    public static function split(string $value): array
    {
        $parts = [];
        foreach (explode(',', $value) as $part) {
            $part = trim($part);
            if ($part !== '' && ! in_array($part, $parts, true)) {
                $parts[] = $part;
            }
        }

        return $parts;
    }
}
