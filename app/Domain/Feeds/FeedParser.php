<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Network\OutboundUrlGuard;
use App\Enums\Paywalled;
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

        $pieItems = $pie->get_items();
        $packedSubjects = $this->packsSubjects($pieItems);
        $channelLink = $this->text($pie->get_link());
        $generator = (new FeedGenerator)->detect($body);
        $items = [];
        $withoutLink = 0;
        foreach ($pieItems as $item) {
            $parsed = $this->item($item, $packedSubjects, $channelLink, $generator);
            if ($parsed !== null) {
                $items[] = $parsed;
            } else {
                $withoutLink++;
            }
        }

        return new ParsedFeed(
            title: $this->text($pie->get_title()),
            link: $channelLink,
            logoUrl: $this->text($pie->get_image_url()),
            items: $items,
            packedKeywords: $packedSubjects,
            itemsWithoutLink: $withoutLink,
            generator: $generator,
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

        $body = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $body);

        return self::withoutDangerousEntities($body);
    }

    /**
     * Retire les déclarations d'entités qui ne servent qu'à attaquer (T46), sans dépendre de la
     * version de libxml : entités externes (SYSTEM, PUBLIC : lecture de fichiers, requêtes vers le
     * réseau interne), entités paramètres (%), et entités qui en appellent d'autres (« billion
     * laughs » : quelques Ko qui se déplient en Go). Les déclarations simples, comme
     * <!ENTITY nbsp "&#160;">, restent : certains flux en ont besoin.
     */
    public static function withoutDangerousEntities(string $body): string
    {
        if (stripos($body, '<!ENTITY') === false) {
            return $body;
        }

        return (string) preg_replace([
            '/<!ENTITY\s+%[^>]*>/i',
            '/<!ENTITY\s+[^\s>]+\s+(?:SYSTEM|PUBLIC)\b[^>]*>/i',
            '/<!ENTITY\s+[^\s>]+\s+(["\'])[^"\']*&[A-Za-z_:][^"\']*\1\s*>/i',
        ], '', $body);
    }

    /** Marques des pages de vérification anti-robots : Anubis, Cloudflare, Sucuri, DDoS-Guard, hébergeurs. */
    /** Comptes techniques des sites, qui ne sont pas des signatures. */
    private const TECHNICAL_AUTHORS = ['dev', 'admin', 'administrateur', 'administrator', 'webmaster', 'wordpress', 'root'];

    private const BOT_WALL = '/anubis|within\\.website|challenge-platform|cf-chl-|just a moment\\.\\.\\.|checking your browser|sucuri website firewall|ddos-guard|making sure you(?:&#39;|\'|’)re not a bot/i';

    private function assertLooksLikeAFeed(string $body): void
    {
        $start = strtolower(ltrim(substr($body, 0, 512), " \t\n\r\0\x0B\u{FEFF}"));

        if ($start === '') {
            throw new InvalidFeedException('Flux vide');
        }
        if (str_starts_with($start, '<!doctype html') || str_starts_with($start, '<html')) {
            // Page de vérification d'une protection anti-robots (Anubis, Cloudflare…) à la place du flux.
            if (preg_match(self::BOT_WALL, substr($body, 0, 20000)) === 1) {
                throw new InvalidFeedException('Page anti-robots, pas un flux');
            }
            throw new InvalidFeedException('Réponse HTML, pas un flux');
        }
    }

    private function item(Item $item, bool $packedSubjects, ?string $channelLink, ?string $generator): ?FeedItem
    {
        // get_link() et pas get_permalink() : sans <link>, SimplePie prend l'adresse du fichier joint
        // (l'épisode en MP3) ; l'article renverrait alors vers un fichier, pas vers le site du média.
        $link = $this->itemLink($this->text($item->get_link()), $channelLink);
        if ($link === null) {
            $guid = $item->get_id(false);
            $link = $guid !== $item->get_id(true) ? $this->itemLink($this->text(is_string($guid) ? $guid : null), $channelLink) : null;
        }
        $enclosures = $this->enclosures($item);
        $link ??= $this->episodePage($enclosures);
        if ($link === null) {
            return null; // sans lien vers une page du site, pas d'article à envoyer
        }

        $summary = $this->text($item->get_description(true)) ?? $this->mediaDescription($item);
        $content = $this->text($item->get_content(true));

        return new FeedItem(
            guid: $this->guid($item, $link),
            link: $link,
            title: $this->text($item->get_title()) ?? '',
            publishedAt: $this->date($item->get_date('U')),
            updatedAt: $this->date($item->get_updated_date('U')),
            categories: $this->categories($item, $summary, $packedSubjects),
            summary: $summary,
            content: $content,
            imageUrl: $this->image($item, $enclosures, [$content, $summary]),
            enclosures: $enclosures,
            hasGuid: $this->hasGuid($item),
            language: $this->itemLanguage($item),
            author: $this->authors($item),
            paywalled: $this->accessPermission($item)
                ?? ($generator === SubstackAccess::GENERATOR ? (new SubstackAccess)->read($content, $link) : null),
        );
    }

    /**
     * Noms des auteurs déclarés par le flux (dc:creator, author, itunes:author), sans adresse email :
     * en RSS, « author » tient souvent une adresse (« redaction@exemple.fr (Camille Martin) »), dont on
     * ne garde que le nom entre parenthèses. Sert à repérer les dépêches d'agence (ADR 040). Les comptes
     * techniques du site (« dev » chez lundimatin, « admin », « webmaster ») ne signent rien : ignorés.
     */
    private function authors(Item $item): ?string
    {
        $names = [];
        foreach ($item->get_authors() ?? [] as $author) {
            foreach ([$author->get_name(), $author->get_email()] as $value) {
                $value = $this->text($value === null ? null : html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($value === null) {
                    continue;
                }
                if (str_contains($value, '@')) {
                    $value = preg_match('/\(([^()@]+)\)/u', $value, $m) === 1 ? trim($m[1]) : '';
                }
                if ($value !== '' && ! in_array(mb_strtolower($value), self::TECHNICAL_AUTHORS, true)) {
                    $names[mb_strtolower($value)] = $value;
                    break;
                }
            }
        }

        return $names === [] ? null : mb_substr(implode(', ', $names), 0, 255);
    }

    /**
     * Statut payant que l'élément déclare lui-même : balise `accessPermission` sans espace de noms des
     * flux faits pour les applications (Politis : « free » ou « editorSubscribers », ADR 042).
     */
    private function accessPermission(Item $item): ?Paywalled
    {
        $value = $item->get_item_tags('', 'accessPermission')[0]['data'] ?? null;
        if (! is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            'free', 'public' => Paywalled::No,
            'editorsubscribers', 'subscribers', 'subscriber', 'premium', 'paid' => Paywalled::Yes,
            default => null,
        };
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

    /**
     * Le lien d'un élément, s'il mène à une page : un `<link/>` vide est résolu par SimplePie vers
     * l'adresse de la chaîne, et cette page d'accueil fusionnerait l'élément avec un autre
     * (FeedCollector::mergeSamePages), qui serait alors perdu.
     */
    private function itemLink(?string $link, ?string $channelLink): ?string
    {
        $link = $this->webUrl($link);
        if ($link === null || ($channelLink !== null && rtrim($link, '/') === rtrim($channelLink, '/'))) {
            return null;
        }

        return $link;
    }

    /** Le guid du flux s'il existe ; sinon le lien (SimplePie renvoie alors un hachage). */
    /**
     * Page d'un épisode déduite de l'adresse de son fichier son, pour les plateformes qui ne donnent pas
     * de `<link>` par épisode : chez Buzzsprout, « …/1865505/episodes/20275847-titre.mp3 » a sa page à
     * la même adresse sans « .mp3 ».
     *
     * @param  list<Enclosure>  $enclosures
     */
    private function episodePage(array $enclosures): ?string
    {
        foreach ($enclosures as $enclosure) {
            if (preg_match('#^(https://(?:www\.)?buzzsprout\.com/\d+/episodes/\d+[a-z0-9-]*)\.mp3$#i', $enclosure->url, $m) === 1) {
                return $this->webUrl($m[1]);
            }
        }

        return null;
    }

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
     * Le flux colle-t-il tous les mots-clés d'un article dans une seule balise dc:subject, séparés
     * par des virgules (Mediapart) ?
     *
     * La virgule seule ne le dit pas : les flux SPIP donnent un mot-clé par balise dc:subject, et
     * certains mots-clés contiennent eux-mêmes des virgules (« Psychiatrie, santé mentale,
     * psychiatrie de secteur » chez Pratiques). La règle porte donc sur le flux entier : on découpe
     * seulement si aucun article n'a plus d'une balise dc:subject, et qu'au moins une contient une
     * virgule. Un flux qui sait mettre plusieurs dc:subject à un article n'a pas besoin de les coller.
     *
     * @param  list<Item>  $items
     */
    private function packsSubjects(array $items): bool
    {
        $comma = false;
        foreach ($items as $item) {
            $subjects = $this->subjects($item);
            if (count($subjects) > 1) {
                return false;
            }
            if ($subjects !== [] && str_contains($subjects[0], ',')) {
                $comma = true;
            }
        }

        return $comma;
    }

    /**
     * Valeurs des balises dc:subject (Dublin Core 1.1 et 1.0) d'un article, entités décodées.
     *
     * @return list<string>
     */
    private function subjects(Item $item): array
    {
        $values = [];
        foreach ([SimplePie::NAMESPACE_DC_11, SimplePie::NAMESPACE_DC_10] as $namespace) {
            foreach ($item->get_item_tags($namespace, 'subject') ?? [] as $tag) {
                $value = is_string($tag['data'] ?? null) ? trim(html_entity_decode($tag['data'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
                if ($value !== '') {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }

    /**
     * Attribut xml:lang porté par l'élément de l'article lui-même (ADR 026). Pas celui hérité du flux
     * (SimplePie le recopie dans data['xml_lang']), ni la langue déclarée du flux : un site installé en
     * anglais (WordPress « en-US ») qui publie en français sortirait entièrement des lettres.
     */
    private function itemLanguage(Item $item): ?string
    {
        $lang = $item->data['attribs'][SimplePie::NAMESPACE_XML]['lang'] ?? null;

        return is_string($lang) ? $this->text($lang) : null;
    }

    /**
     * Catégories du flux, précédées de la rubrique SPIP : les squelettes SPIP ne la donnent pas en
     * catégorie, mais en lien rel="directory" à la fin de l'extrait. Elle est stable d'un article à
     * l'autre, contrairement aux mots-clés (dc:subject), et sert donc mieux au classement.
     *
     * Quand le flux colle les mots-clés dans une seule dc:subject (packsSubjects()), cette valeur
     * est découpée aux virgules : chaque mot-clé devient une catégorie.
     *
     * @return list<string>
     */
    private function categories(Item $item, ?string $summary = null, bool $packedSubjects = false): array
    {
        $values = $this->spipSections($summary);
        foreach ($item->get_categories() ?? [] as $category) {
            /** @var Category $category */
            $value = $this->text($category->get_label()) ?? $this->text($category->get_term());
            if ($value === null) {
                continue;
            }
            // SimplePie marque « subject » les valeurs venues de dc:subject ; category n'est jamais découpée.
            $parts = $packedSubjects && $category->get_type() === 'subject'
                ? PackedKeywords::split($value)
                : [$value];
            foreach ($parts as $part) {
                if (! in_array($part, $values, true)) {
                    $values[] = $part;
                }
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

        // Image de l'épisode des flux de podcast : <itunes:image href="…"/>.
        $href = $item->get_item_tags(SimplePie::NAMESPACE_ITUNES, 'image')[0]['attribs']['']['href'] ?? null;
        $href = $this->webUrl(is_string($href) ? $this->text($href) : null);
        if ($href !== null) {
            return $href;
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
