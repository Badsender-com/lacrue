<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Logiciel qui produit un flux, lu dans sa balise `<generator>` (RSS) ou `<generator uri="…">`
 * (Atom), ramené à un nom stable (« WordPress », « SPIP ») pour le champ `cms` du flux.
 * Les numéros de version et les adresses sont retirés ; un logiciel inconnu garde son nom lu.
 */
final class FeedGenerator
{
    /** Fragment cherché dans la balise (en minuscules) => nom gardé. Les plus précis d'abord. */
    private const KNOWN = [
        'wordpress' => 'WordPress',
        'spip' => 'SPIP',
        'ghost' => 'Ghost',
        'joomla' => 'Joomla',
        'drupal' => 'Drupal',
        'substack' => 'Substack',
        'castopod' => 'Castopod',
        'peertube' => 'PeerTube',
        'ausha' => 'Ausha',
        'acast' => 'Acast',
        'audiomeans' => 'Audiomeans',
        'podcloud' => 'Podcloud',
        'captivate' => 'Captivate',
        'castos' => 'Castos',
        'buzzsprout' => 'Buzzsprout',
        'anchor' => 'Spotify for Creators',
        'spotify' => 'Spotify for Creators',
        'libsyn' => 'Libsyn',
        'podbean' => 'Podbean',
        'webflow' => 'Webflow',
        'wix' => 'Wix',
        'squarespace' => 'Squarespace',
        'processwire' => 'ProcessWire',
        'roadiz' => 'Roadiz',
        'narval' => 'Narval',
        'astro' => 'Astro',
        'hugo' => 'Hugo',
        'jekyll' => 'Jekyll',
        'eleventy' => 'Eleventy',
        'rss for node' => 'RSS for Node',
        'jpmonette/feed' => 'jpmonette/feed',
        'blogger' => 'Blogger',
        'medium' => 'Medium',
    ];

    /** Nom du logiciel déclaré par le flux, ou null s'il n'en déclare pas. */
    public function detect(string $body): ?string
    {
        // La balise est dans l'en-tête du flux, avant les articles.
        $head = substr($body, 0, 20000);
        $declared = null;
        if (preg_match('~<generator\b([^>]*)>(.*?)</generator>~is', $head, $m) === 1) {
            $declared = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            if ($declared === '' && preg_match('~\buri=["\']([^"\']+)~i', $m[1], $uri) === 1) {
                $declared = $uri[1];
            }
        } elseif (preg_match('~<generator\b[^>]*\buri=["\']([^"\']+)~i', $head, $m) === 1) {
            $declared = $m[1];
        }

        return $declared === null || $declared === '' ? null : $this->name($declared);
    }

    /** Nom stable d'une valeur lue (« https://wordpress.org/?v=6.8.3 » => « WordPress »). */
    public function name(string $declared): ?string
    {
        $lower = mb_strtolower($declared);
        foreach (self::KNOWN as $fragment => $name) {
            if (str_contains($lower, $fragment)) {
                return $name;
            }
        }

        // Inconnu : le nom sans adresse ni numéro de version, court.
        $name = (string) preg_replace(['~https?://\S+~i', '~\s*\(?v?\.?\s*\d+(\.\d+)+\S*\)?~i'], '', $declared);
        $name = trim((string) preg_replace('/\s+/', ' ', $name), " \t\n\r\0\x0B-–|:");

        return $name === '' ? null : mb_substr($name, 0, 60);
    }
}
