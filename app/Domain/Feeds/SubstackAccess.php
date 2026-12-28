<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\Paywalled;

/**
 * Statut payant d'un article Substack, lu dans la fin de son texte (ADR 052).
 *
 * Le flux de Substack donne le texte entier des articles libres. Il coupe celui des articles réservés
 * et ajoute un dernier paragraphe : un lien « Read more » vers l'article lui-même. Aucune balise ne le
 * dit autrement. Ne vaut que pour un flux dont le logiciel déclaré est Substack : ailleurs, « Read
 * more » termine aussi les résumés des articles libres.
 */
final class SubstackAccess
{
    public const GENERATOR = 'Substack';

    private const LINK = '~<a\s[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>~isu';

    /**
     * Null quand rien ne permet de conclure : pas de texte, texte illisible, ou lien final qui ressemble
     * au signe sans l'être tout à fait (autre page, autre libellé). « Libre » ne se dit pas par défaut.
     */
    public function read(?string $content, string $link): ?Paywalled
    {
        if ($content === null || $this->text($content) === '') {
            return null;
        }
        if (preg_match_all(self::LINK, $content, $links, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return null;
        }
        $last = end($links);
        if ($last === false || $this->text(substr($content, $last[0][1] + strlen($last[0][0]))) !== '') {
            return Paywalled::No; // aucun lien, ou du texte après le dernier
        }

        $readMore = mb_strtolower($this->text($last[2][0])) === 'read more';
        $sameArticle = $this->page($last[1][0]) === $this->page($link);
        // Bouton « Partager » en fin de texte : un lien vers l'article, mais pas pour lire la suite.
        $share = str_contains($last[1][0], 'action=share');

        return match (true) {
            $readMore && $sameArticle => Paywalled::Yes,
            $readMore, $sameArticle && ! $share => null,
            default => Paywalled::No,
        };
    }

    private function text(string $html): string
    {
        return trim((string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** L'adresse sans paramètres, ancre ni barre finale. */
    private function page(string $url): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return rtrim((string) preg_replace('/[?#].*$/s', '', $url), '/');
    }
}
