<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Network\OutboundUrlGuard;
use DateTimeImmutable;
use SimplePie\Category;
use SimplePie\Enclosure as SimplePieEnclosure;
use SimplePie\Item;
use SimplePie\SimplePie;

/**
 * Lit un flux RSS ou Atom avec SimplePie : guid, lien, titre, dates, catégories
 * (category, dc:subject, term Atom, rubrique SPIP), extrait, contenu, image et fichiers joints.
 *
 * L'ordre du flux est gardé tel quel (les dates des flux ne sont pas fiables) ;
 * aucun nettoyage du texte ici, c'est le rôle d'ArticleNormalizer.
 */
final class FeedParser
{
    public function parse(string $body): ParsedFeed
    {
        $this->assertLooksLikeAFeed($body);

        $pie = new SimplePie;
        $pie->set_raw_data($this->repair($body));
        $pie->enable_cache(false);
        $pie->enable_order_by_date(false);
        $pie->set_autodiscovery_level(SimplePie::LOCATOR_NONE);
        // Pas de set_feed_url() : SimplePie téléchargerait alors lui-même le flux une seconde fois.

        // SimplePie signale un XML cassé en écrivant directement dans error_log (ou par une
        // notice, que Laravel transformerait en exception) : on baisse error_reporting le
        // temps de l'analyse. L'erreur reste lisible par $pie->error().
        $previousLevel = error_reporting(error_reporting() & ~(E_USER_NOTICE | E_USER_WARNING | E_NOTICE | E_WARNING));
        set_error_handler(static fn (int $level): bool => in_array($level, [E_USER_NOTICE, E_USER_WARNING, E_NOTICE, E_WARNING], true));
        try {
            $initialized = $pie->init();
        } finally {
            restore_error_handler();
            error_reporting($previousLevel);
        }

        if (! $initialized) {
            $error = $pie->error();
            $message = trim(is_array($error) ? implode(' ; ', $error) : (string) $error);
            // « is invalid XML, likely due to invalid characters. XML error: Mismatched tag at line 3 »
            $message = (string) preg_replace('/^.*?is invalid XML, likely due to invalid characters\.\s*XML error:\s*/s', 'XML invalide : ', $message);
            throw new InvalidFeedException('Flux illisible : '.$message);
        }

        $items = [];
        foreach ($pie->get_items() as $item) {
            $parsed = $this->item($item);
            if ($parsed !== null) {
                $items[] = $parsed;
            }
        }

        return new ParsedFeed(
            title: $this->text($pie->get_title()),
            link: $this->text($pie->get_link()),
            logoUrl: $this->text($pie->get_image_url()),
            items: $items,
        );
    }

    /**
     * Défauts fréquents qui cassent le XML sans rien changer au contenu, vus sur de vrais flux :
     * lignes vides ou BOM avant la déclaration XML (extensions WordPress), caractères de
     * contrôle interdits en XML, et du texte ajouté après la fin du document (Voxeurop : Cloudflare
     * y colle un <script> de détection des robots quand le flux est servi en text/html).
     */
    private function repair(string $body): string
    {
        $body = ltrim($body, " \t\n\r\0\x0B\u{FEFF}");
        // La dernière balise de fin de flux, quelle que soit sa sorte : un article Atom qui cite « </rss> »
        // dans son texte ne doit pas faire couper avant le vrai </feed>.
        $cut = null;
        foreach (['</rss>', '</feed>', '</rdf:RDF>'] as $close) {
            $end = strripos($body, $close);
            if ($end !== false && ($cut === null || $end + strlen($close) > $cut)) {
                $cut = $end + strlen($close);
            }
        }
        if ($cut !== null) {
            $body = substr($body, 0, $cut);
        }

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $body);
    }

    private function assertLooksLikeAFeed(string $body): void
    {
        $start = strtolower(ltrim(substr($body, 0, 512), " \t\n\r\0\x0B\u{FEFF}"));

        if ($start === '') {
            throw new InvalidFeedException('Flux vide');
        }
        if (str_starts_with($start, '<!doctype html') || str_starts_with($start, '<html')) {
            throw new InvalidFeedException('Réponse HTML, pas un flux');
        }
    }

    private function item(Item $item): ?FeedItem
    {
        $link = $this->webUrl($this->text($item->get_link()) ?? $this->text($item->get_permalink()));
        if ($link === null) {
            return null; // sans lien web, pas d'article à envoyer
        }

        $enclosures = $this->enclosures($item);
        $summary = $this->text($item->get_description(true)) ?? $this->mediaDescription($item);
        $content = $this->text($item->get_content(true));

        return new FeedItem(
            guid: $this->guid($item, $link),
            link: $link,
            title: $this->text($item->get_title()) ?? '',
            publishedAt: $this->date($item->get_date('U')),
            updatedAt: $this->date($item->get_updated_date('U')),
            categories: $this->categories($item, $summary),
            summary: $summary,
            content: $content,
            imageUrl: $this->image($item, $enclosures, [$content, $summary]),
            enclosures: $enclosures,
            hasGuid: $this->hasGuid($item),
        );
    }

    /**
     * Description Media RSS (`media:description`, seule ou dans `media:group`) : c'est là que
     * YouTube et d'autres plateformes mettent le résumé d'une vidéo, faute de `description`.
     */
    private function mediaDescription(Item $item): ?string
    {
        $ns = 'http://search.yahoo.com/mrss/';
        $direct = $item->get_item_tags($ns, 'description')[0]['data'] ?? null;
        $grouped = $item->get_item_tags($ns, 'group')[0]['child'][$ns]['description'][0]['data'] ?? null;
        $value = is_string($direct) ? $direct : (is_string($grouped) ? $grouped : null);

        return $this->text($value === null ? null : htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8'));
    }

    /** Le guid du flux s'il existe ; sinon le lien (SimplePie renvoie alors un hachage). */
    private function guid(Item $item, string $link): string
    {
        $raw = $item->get_id(false);
        $hash = $item->get_id(true);

        return ($raw === null || $raw === '' || $raw === $hash) ? $link : $raw;
    }

    private function hasGuid(Item $item): bool
    {
        $raw = $item->get_id(false);

        return $raw !== null && $raw !== '' && $raw !== $item->get_id(true);
    }

    /**
     * Catégories du flux, précédées de la rubrique SPIP : les squelettes SPIP ne la donnent pas en
     * catégorie, mais en lien rel="directory" à la fin de l'extrait. Elle est stable d'un article à
     * l'autre, contrairement aux mots-clés (dc:subject), et sert donc mieux au classement.
     *
     * @return list<string>
     */
    private function categories(Item $item, ?string $summary = null): array
    {
        $values = $this->spipSections($summary);
        foreach ($item->get_categories() ?? [] as $category) {
            /** @var Category $category */
            $value = $this->text($category->get_label()) ?? $this->text($category->get_term());
            if ($value !== null && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * Textes des liens rel="directory" (rubriques SPIP) d'un extrait HTML, décodés, sans doublon.
     *
     * @return list<string>
     */
    private function spipSections(?string $html): array
    {
        if ($html === null || stripos($html, 'directory') === false) {
            return [];
        }
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'); // extrait parfois échappé une fois de plus
        preg_match_all('/<a\b[^>]*\brel\s*=\s*["\']?directory\b[^>]*>(.*?)<\/a>/isu', $html, $matches);

        $values = [];
        foreach ($matches[1] as $label) {
            $value = $this->text(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($value !== null && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /** @return list<Enclosure> */
    private function enclosures(Item $item): array
    {
        $enclosures = [];
        $seen = [];
        foreach ($item->get_enclosures() ?? [] as $enclosure) {
            /** @var SimplePieEnclosure $enclosure */
            $candidates = [[$this->text($enclosure->get_link()), $this->text($enclosure->get_type()), $this->text($enclosure->get_medium())]];
            foreach ($enclosure->get_thumbnails() ?? [] as $thumbnail) {
                $candidates[] = [$this->text((string) $thumbnail), null, 'image'];
            }

            foreach ($candidates as [$url, $type, $medium]) {
                $url = $this->webUrl($url);
                if ($url === null || isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $enclosures[] = new Enclosure($url, $type, $medium);
            }
        }

        return $enclosures;
    }

    /**
     * Image de l'article : fichier joint image (media:content, media:thumbnail, enclosure),
     * puis élément « image » non standard, puis première image du contenu ou de l'extrait.
     *
     * @param  list<Enclosure>  $enclosures
     * @param  list<?string>  $html
     */
    private function image(Item $item, array $enclosures, array $html): ?string
    {
        foreach ($enclosures as $enclosure) {
            if ($enclosure->isImage()) {
                return $enclosure->url;
            }
        }

        foreach ([SimplePie::NAMESPACE_ATOM_10, SimplePie::NAMESPACE_RSS_20, ''] as $namespace) {
            $tags = $item->get_item_tags($namespace, 'image');
            $value = $this->text(isset($tags[0]['data']) && is_string($tags[0]['data']) ? $tags[0]['data'] : null);
            if ($value !== null && filter_var($value, FILTER_VALIDATE_URL) !== false && $this->webUrl($value) !== null) {
                return $value;
            }
        }

        foreach ($html as $fragment) {
            if ($fragment !== null && preg_match('/<img\b[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']/i', $fragment, $m) === 1) {
                return $this->webUrl(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        return null;
    }

    private function date(int|string|null $timestamp): ?DateTimeImmutable
    {
        if ($timestamp === null || $timestamp === '' || ! is_numeric($timestamp)) {
            return null;
        }

        return (new DateTimeImmutable)->setTimestamp((int) $timestamp);
    }

    /**
     * Garde une adresse seulement si c'est une adresse web (http ou https) : un lien ou une
     * image venus d'un flux finissent dans un attribut href ou src de l'email et des pages,
     * où « javascript: » ou « data: » seraient dangereux. Le contrôle porte sur la forme
     * décodée, puisque les entités sont décodées plus tard (ArticleNormalizer). Un lien vers un
     * hôte interne ou une IP privée (127.0.0.1…) est écarté aussi : il serait mort pour le lecteur.
     */
    private function webUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $decoded = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return preg_match('~^https?://[^\s/?#]+~i', $decoded) === 1 && OutboundUrlGuard::isReachableLink($decoded) ? $url : null;
    }

    private function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
