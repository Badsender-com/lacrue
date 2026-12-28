<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;

/**
 * Nettoie un article lu dans un flux, pour qu'il ne reste dans la lettre qu'un titre,
 * un extrait court et un lien vers le média (règle « une passerelle, pas une destination ») :
 *
 * - décodage des entités, deux passes (entités numériques et doubles encodages vus à l'audit) ;
 * - suppression des balises et des mentions de fin (« Lire la suite », « The post … appeared
 *   first on … », « L'article … est apparu en premier sur … », « Article réservé aux abonnés… »,
 *   rubriques et mots-clés SPIP) ;
 * - coupe à 200 caractères environ, sur une fin de mot ;
 * - retrait des paramètres de suivi des liens ;
 * - format déduit du fichier joint (une vidéo jointe à un article ne compte pas, voir format()) ;
 * - langue, sans lire le texte : xml:lang de l'article, adresse, puis flux (ArticleLanguage, ADR 026).
 */
final class ArticleNormalizer
{
    public const EXCERPT_LENGTH = 200;

    private const GUID_MAX_LENGTH = 500;

    /** Plateformes (noms de FeedPlatform) dont un lien est une vidéo. */
    private const VIDEO_PLATFORMS = ['YouTube', 'Vimeo', 'Dailymotion'];

    /** Paramètres de suivi retirés des liens (préfixes terminés par « _ » ou noms exacts). */
    private const TRACKING_PARAMS = [
        'utm_', 'at_', 'mtm_', 'pk_', '_hs',
        'fbclid', 'gclid', 'dclid', 'msclkid', 'yclid', 'igshid', 'twclid', 'ttclid',
        'mc_cid', 'mc_eid', 'mkt_tok', 'xtor', 'xtref', 'wt_mc', 'ncid', 'sr_share', 'ref_src',
    ];

    /** Mentions ajoutées en fin d'extrait par les CMS, retirées si elles terminent le texte. */
    private const TRAILING_MENTIONS = [
        '/\s*The post\s+.{1,300}?\s+(?:appeared first|first appeared) on\s+.{1,150}$/isu',
        '/\s*(?:L[\'’]article|Cet article|Le billet|La publication)\s+.{1,300}?\s+est apparue? en premier sur\s+.{1,150}$/isu',
        '/\s*,?\s*un article de\s+.{1,80}?\s+disponible sur\s+.{1,100}$/isu',
        '/\s*[\[(«]?\s*(?:lire la suite|continuer la lecture|lire plus|read more|continue reading)\b[^.!?]{0,40}$/iu',
        // Début d'un message du site, coupé par WordPress après une phrase finie : « … depuis neuf jours. Cet article est… ».
        '/(?<=[.!?…])\s*Cet article(?: est(?: payant)?)?\s*…$/u',
    ];

    /**
     * Message d'accès réservé en fin d'extrait (WooCommerce Memberships et autres) : « Article réservé aux
     * abonnés fakir ! Connectez-vous… ». Retiré comme les autres mentions, il dit aussi que l'article est
     * réservé (ADR 042). Seulement en début de phrase et suivi de quelques mots : « un article réservé aux
     * abonnés du Monde a fuité » reste.
     */
    private const PAYWALL_MENTIONS = [
        '/(?:^|(?<=[.!?…]))\s*(?:(?:ce|cet|l[\'’])\s*)?(?:article|contenu)\s+(?:est\s+)?réservée?\s+aux\s+(?:abonné|membre|adhérent)e?s\b.{0,60}$/isu',
        '/(?:^|(?<=[.!?…]))\s*(?:ce contenu n[\'’]est disponible que pour les (?:abonné|membre|adhérent)e?s|this content is only available to members)\b.{0,60}$/isu',
        '/(?:^|(?<=[.!?…]))\s*abonnez-vous pour (?:voir|lire|accéder à) (?:ce contenu|cet article|la suite)\b.{0,60}$/isu',
        // « Cet article est payant. Pour le lire […], il vous faut vous abonner », suivi du mot du site (Le Tangue).
        '/(?:^|(?<=[.!?…]))\s*cet article est payant\s*\.\s*pour\b.{0,700}$/isu',
    ];

    /**
     * Débuts d'extrait qui ne sont pas le texte de l'article (ADR 044), retirés dans cet ordre, une fois.
     * Chacun demande une forme précise : un « Par » ou un sigle qui commence une vraie phrase reste.
     */
    private const LEADING_NOISE = [
        // Chapô suivi d'une date, avant le texte : « L'AG étudiante, cet espace… – 17/12/26 Après… » (MOB).
        '/^.{10,250}?\s[–—-]\s\d{1,2}\/\d{1,2}\/\d{2,4}\s+(?=\p{Lu}|[«"“])/u',
        // Signature seule, avec le site : « par Philippe Becker Sur MADE IN PERPIGNAN - Site… ».
        '/^par\s+\p{Lu}[^.!?]{1,60}?\s+Sur\s+.{2,}$/u',
        // Signature en capitales : « PAR LAÏLA Quand… ».
        '/^PAR\s+(?:\p{Lu}[\p{Lu}\'’.\-]*\s+){1,4}(?=\p{Lu}(?:\p{Ll}|[\'’]))/u',
        // Signature et puce : « David Raccaud • Il existe… ».
        '/^\p{Lu}[^•.!?]{1,40}\s•\s+/u',
        // Légende de la photo, terminée par son agence : « … | Photographie Joel Saget / AFP L'humoriste… ».
        '/^.{5,300}?\s\|\s*(?:Photo(?:graphie)?|Crédit(?: photo)?|©)\s*:?\s.{2,100}?\b(?:AFP|Reuters|AP|Getty Images|Hans Lucas|Divergence|Wikimedia Commons|Unsplash|DR)\b\s+(?=\p{Lu}|[«"“])/u',
        // Nom de la rubrique en capitales, suivi de « ! » ou « ? » : « KWAFÉ ZORDI ! Alors que… ».
        '/^(?:\p{Lu}[\p{Lu}\'’\-]+\s+){1,4}[!?]\s+(?=\p{Lu})/u',
    ];

    /**
     * Marqueurs entre crochets en tête de titre (ADR 044) : retirés du titre affiché, ils donnent le
     * format ou la langue. Un lieu (« [Nancy] ») reste : il dit où se passe l'article.
     */
    private const TITLE_FORMATS = [
        'podcast' => ContentFormat::Podcast, 'balado' => ContentFormat::Podcast, 'émission' => ContentFormat::Podcast,
        'emission' => ContentFormat::Podcast, 'radio' => ContentFormat::Podcast, 'audio' => ContentFormat::Podcast,
        'vidéo' => ContentFormat::Video, 'video' => ContentFormat::Video,
        'journal' => ContentFormat::Magazine,
    ];

    public function __construct(private readonly ArticleLanguage $language = new ArticleLanguage) {}

    /** @param  ?string  $feedLanguage  langue déclarée par le flux (ParsedFeed::$language) */
    public function normalize(FeedItem $item, ?string $feedTitle = null, ?ContentFormat $feedFormat = null, ?string $feedLanguage = null): NormalizedArticle
    {
        $url = $this->cleanUrl($item->link);
        [$title, $titleFormat, $titleLanguage] = $this->titleMarker($this->text($item->title));
        $excerpt = $this->excerpt($item, $title, $feedTitle);
        $categories = $this->categories($item->categories);
        $format = $this->format($item, $url, $excerpt !== null, $feedFormat);

        return new NormalizedArticle(
            guid: $this->guid($item, $url),
            url: $url,
            title: $title === '' ? $url : $title,
            excerpt: $excerpt,
            imageUrl: $item->imageUrl === null ? null : $this->decode($item->imageUrl),
            format: $format === ContentFormat::Article && $titleFormat !== null ? $titleFormat : $format,
            publishedAt: $item->publishedAt,
            categories: $categories,
            language: $this->language->resolve(
                ArticleLanguage::fromTag($item->language) ?? $titleLanguage ?? ArticleLanguage::fromCategories($categories),
                $feedLanguage,
                $url,
            ),
            audioUrl: $this->audioUrl($item),
            author: $item->author === null ? null : (($author = $this->text($item->author)) === '' ? null : $author),
            // Un message d'accès réservé l'emporte sur « libre » : dans le doute, on ne promet pas l'accès libre (ADR 052).
            paywalled: $item->paywalled !== Paywalled::Yes && $this->announcesReserved($item) ? Paywalled::Yes : $item->paywalled,
        );
    }

    /**
     * Texte brut à partir de HTML : balises retirées, entités décodées (deux passes,
     * pour les contenus échappés deux fois), espaces regroupés.
     */
    public function text(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $text = $html;
        for ($pass = 0; $pass < 2; $pass++) {
            $text = $this->stripTags($text);
            $text = $this->decode($text);
        }

        return $this->collapse($text);
    }

    /**
     * Extrait d'environ 200 caractères : l'extrait du flux, à défaut le contenu.
     * Null si le flux ne donne rien d'exploitable (la lettre montre alors le titre seul).
     */
    public function excerpt(FeedItem $item, string $title = '', ?string $feedTitle = null): ?string
    {
        foreach ([$item->summary, $item->content] as $source) {
            $text = $this->removeLeadingNoise($this->removeTrailingMentions($this->text($this->removeSpipNoise((string) $source)), $title, $feedTitle), $title);
            if ($text === '' || $this->sameText($text, $title)) {
                continue;
            }

            return $this->cut($text);
        }

        return null;
    }

    /** Coupe sur une fin de mot, sans dépasser la longueur voulue, avec « … ». */
    public function cut(string $text, int $length = self::EXCERPT_LENGTH): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > $length * 0.6) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        // Par caractère et non par octet : rtrim() retirerait le dernier octet d'une lettre comme « À ».
        return (string) preg_replace('/[\s,;:.\-–—(«"\'’]+$/u', '', $cut).'…';
    }

    /** Retire les paramètres de suivi d'un lien, sans toucher au reste de l'adresse. */
    public function cleanUrl(string $url): string
    {
        $url = trim($this->decode($url));
        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['query'])) {
            return $url;
        }

        $kept = array_filter(
            explode('&', $parts['query']),
            fn (string $pair): bool => $pair !== '' && ! $this->isTrackingParam(strtolower(urldecode(explode('=', $pair, 2)[0]))),
        );

        $base = strstr($url, '?', true);
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $base.($kept === [] ? '' : '?'.implode('&', $kept)).$fragment;
    }

    /** @param  list<string>  $categories
     * @return list<string>
     */
    public function categories(array $categories): array
    {
        $clean = [];
        foreach ($categories as $category) {
            $value = $this->text($category);
            if ($value !== '' && ! in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }

        return $clean;
    }

    /**
     * Format de l'article : le fichier joint d'abord, puis le format par défaut du flux, sinon article.
     *
     * Exception : dans un flux d'articles (sans format par défaut « video » ou « podcast »), une vidéo
     * jointe à un élément qui a un texte ne fait pas une vidéo, sauf si le lien mène à une plateforme
     * vidéo. Un CMS joint en `enclosure` la vidéo intégrée à un article (Vert : sa vidéo d'appel aux
     * dons) ; la longueur du texte ne départage pas, certains flux ne donnent que quelques lignes pour
     * chaque article. Une vraie vidéo garde ses autres signes : rubrique « /videos/ » ou catégorie
     * « Vidéo », lues au classement. Un son joint garde son effet : un épisode de podcast publié dans
     * le flux principal reste un podcast.
     */
    private function format(FeedItem $item, string $url, bool $hasText, ?ContentFormat $feedFormat): ContentFormat
    {
        $mediaFeed = $feedFormat === ContentFormat::Video || $feedFormat === ContentFormat::Podcast;
        $videoCounts = $mediaFeed || ! $hasText || self::isVideoPlatform($url);

        foreach ($item->enclosures as $enclosure) {
            if ($enclosure->isAudio()) {
                return ContentFormat::Podcast;
            }
            if ($enclosure->isVideo() && $videoCounts) {
                return ContentFormat::Video;
            }
        }

        return $feedFormat ?? ContentFormat::Article;
    }

    /** Adresse du premier fichier son joint, en http(s) et de longueur raisonnable ; null sinon (ADR 033). */
    private function audioUrl(FeedItem $item): ?string
    {
        foreach ($item->enclosures as $enclosure) {
            if (! $enclosure->isAudio()) {
                continue;
            }
            $url = trim($this->decode($enclosure->url));
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            if (($scheme === 'https' || $scheme === 'http') && mb_strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return null;
    }

    /** Le lien mène-t-il à une plateforme vidéo (YouTube, Vimeo, Dailymotion) ? */
    public static function isVideoPlatform(string $url): bool
    {
        return in_array(FeedPlatform::name($url), self::VIDEO_PLATFORMS, true);
    }

    private function guid(FeedItem $item, string $cleanUrl): string
    {
        // Sans guid dans le flux, FeedParser a pris le lien : on garde alors l'adresse nettoyée.
        $guid = $item->guid === $item->link ? $cleanUrl : trim($this->decode($item->guid));

        return mb_strlen($guid) > self::GUID_MAX_LENGTH ? 'sha1:'.sha1($guid) : $guid;
    }

    private function isTrackingParam(string $name): bool
    {
        foreach (self::TRACKING_PARAMS as $param) {
            if ($name === $param || (str_ends_with($param, '_') && str_starts_with($name, $param))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Restes des squelettes SPIP : liens de rubrique et de mots-clés (rel="directory", rel="tag")
     * ajoutés après l'extrait, et balises de modèle non calculées « [(Mot|texte_backend)] ».
     */
    private function removeSpipNoise(string $html): string
    {
        $html = (string) preg_replace('/<a\b[^>]*\brel\s*=\s*["\']?(?:directory|tag)\b[^>]*>.*?<\/a>/isu', ' ', $html);
        $html = (string) preg_replace('/&lt;a\b(?:(?!&gt;).)*\brel=(?:&quot;|["\'])?(?:directory|tag)\b.*?&lt;\/a&gt;/isu', ' ', $html);

        return (string) preg_replace('/\[\((?:[^)|\]]*)\|texte_backend\)\],?/u', ' ', $html);
    }

    /** Le résumé ou le texte se termine-t-il par un message d'accès réservé (PAYWALL_MENTIONS) ? */
    private function announcesReserved(FeedItem $item): bool
    {
        foreach ([$item->summary, $item->content] as $source) {
            $text = $this->text($this->removeSpipNoise((string) $source));
            foreach (self::PAYWALL_MENTIONS as $pattern) {
                if ($text !== '' && preg_match($pattern, $text) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function removeTrailingMentions(string $text, string $title, ?string $feedTitle): string
    {
        $previous = null;
        while ($previous !== $text) {
            $previous = $text;

            foreach ([...self::TRAILING_MENTIONS, ...self::PAYWALL_MENTIONS] as $pattern) {
                $text = (string) preg_replace($pattern, '', $text);
            }

            // Mêmes mentions sans leur préfixe, mais avec le titre : « Titre first appeared on Média. »
            if ($title !== '') {
                $quotedTitle = preg_quote($title, '/');
                $text = (string) preg_replace("/\\s*{$quotedTitle}\\s+(?:(?:appeared first|first appeared) on|est apparue? en premier sur)\\s+.+$/isu", '', $text);
            }

            // Signature du média en fin d'extrait : « … altermidi - L'Info des Suds sans capitale ».
            if ($feedTitle !== null && $feedTitle !== '') {
                $quoted = preg_quote($this->text($feedTitle), '/');
                $text = (string) preg_replace("/\s+{$quoted}(?:\s+[-–—|]\s+.{0,100})?$/iu", '', $text);
            }

            // Points de suspension entre crochets ou parenthèses : la suite est chez le média.
            // Après une phrase terminée, on retire simplement la marque.
            $text = (string) preg_replace('/([.!?…])\s*[\[(]\s*(?:…|\.\.\.)\s*[\])]\s*$/u', '$1', $text);
            $text = (string) preg_replace('/\s*[\[(]\s*(?:…|\.\.\.)\s*[\])]\s*$/u', '…', $text);

            // Séparateurs orphelins laissés par les liens retirés.
            $text = (string) preg_replace('/[\s\-–—\/,|]+$/u', '', $text);
        }

        return trim($text);
    }

    /**
     * Retire du début de l'extrait le titre répété et ce qui n'est pas le texte (LEADING_NOISE) :
     * ces mots prennent la place du texte dans les 200 caractères de l'extrait.
     */
    private function removeLeadingNoise(string $text, string $title): string
    {
        $text = (string) preg_replace(self::LEADING_NOISE[0], '', $text);
        if (mb_strlen($title) >= 10 && mb_strtolower(mb_substr($text, 0, mb_strlen($title))) === mb_strtolower($title)) {
            $text = (string) preg_replace('/^[\s\-–—:|.]+/u', '', mb_substr($text, mb_strlen($title)));
            // Date laissée après le titre : « Titre – 15/12/26 Les fêtes… ».
            $text = (string) preg_replace('/^\d{1,2}\/\d{1,2}\/\d{2,4}\s+/u', '', $text);
        }
        foreach (array_slice(self::LEADING_NOISE, 1) as $pattern) {
            $text = (string) preg_replace($pattern, '', $text);
        }

        return trim($text);
    }

    /**
     * Marqueur entre crochets en tête du titre (TITLE_FORMATS, ou un code de langue comme « [EN] ») :
     * le titre sans lui, le format et la langue qu'il donne. Un autre marqueur reste dans le titre.
     *
     * @return array{0: string, 1: ?ContentFormat, 2: ?string}
     */
    private function titleMarker(string $title): array
    {
        if (preg_match('/^\[\s*([^\]]{1,20}?)\s*\]\s*[-–—:]?\s*(.+)$/u', $title, $m) !== 1) {
            return [$title, null, null];
        }
        $label = mb_strtolower($m[1]);
        if (isset(self::TITLE_FORMATS[$label])) {
            return [$m[2], self::TITLE_FORMATS[$label], null];
        }
        if (isset(ArticleLanguage::URL_LANGUAGES[$label])) {
            return [$m[2], null, $label];
        }

        return [$title, null, null];
    }

    private function stripTags(string $html): string
    {
        $html = (string) preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/isu', ' ', $html);
        $html = (string) preg_replace('/<(?:br|\/p|\/div|\/li|\/h[1-6]|\/blockquote|\/tr|\/td|\/figcaption)\b[^>]*>/iu', ' ', $html);

        return strip_tags($html);
    }

    private function decode(string $text): string
    {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function collapse(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}\x{202F}\x{200B}]+/u', ' ', $text));
    }

    private function sameText(string $a, string $b): bool
    {
        $normalize = static fn (string $s): string => mb_strtolower(trim($s, ' .…!?'));

        return $b !== '' && $normalize($a) === $normalize($b);
    }
}
