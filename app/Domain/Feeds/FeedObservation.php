<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

/**
 * Ce qu'une lecture complète d'un flux révèle de sa qualité, article par article,
 * avant tout nettoyage. Enregistré avec le flux (feeds.observation) pour le diagnostic (T29).
 */
final readonly class FeedObservation
{
    public function __construct(
        public int $items,
        public int $emptyExcerpts,
        public int $fullTexts,
        public int $withCategories,
        public int $distinctCategories,
        public int $withImage,
        public int $withGuid,
        public int $trackingLinks,
        public int $missingDates,
        public int $futureDates,
        public int $outOfOrder,
        public int $largestSameDate,
        public int $paywallMarked,
        public int $freeMarked,
        public int $audio,
        public int $video,
        public bool $hasEtag,
        public bool $hasLastModified,
        public bool $hasLogo,
        /** Mots-clés collés dans une seule balise, séparés par des virgules. */
        public bool $packedKeywords = false,
        /** Articles dans une langue que l'instance ne garde pas (ADR 026). */
        public int $otherLanguage = 0,
        /** Articles signalés comme sponsorisés dans leur titre ou leurs catégories (ADR 027). */
        public int $sponsored = 0,
        /** « Last-Modified » à l'heure de la requête : le serveur ne peut jamais répondre 304. */
        public bool $volatileLastModified = false,
        /** Blancs avant la déclaration « <?xml » : un lecteur strict refuse le flux (Pyrénées Magazine). */
        public bool $spaceBeforeXml = false,
        /** Le flux répond par une redirection permanente (StreetPress). */
        public bool $movedPermanently = false,
        /** Fichiers joints dont le type déclaré contredit l'extension (« audio/mpeg » pour un .mp4). */
        public int $mismatchedEnclosures = 0,
        /** Articles dont toutes les catégories sont du bruit (numéros, dates, codes de mise en page). */
        public int $noiseOnlyCategories = 0,
        /** Articles qui ont une catégorie portée par au plus 80 % des articles du flux, donc qui les distingue. */
        public int $withDistinctiveCategory = 0,
    ) {}

    /** @return array<string, int|bool> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $int = static fn (string $key): int => (int) ($data[$key] ?? 0);
        $bool = static fn (string $key): bool => (bool) ($data[$key] ?? false);

        return new self(
            $int('items'), $int('emptyExcerpts'), $int('fullTexts'), $int('withCategories'), $int('distinctCategories'),
            $int('withImage'), $int('withGuid'), $int('trackingLinks'), $int('missingDates'), $int('futureDates'),
            $int('outOfOrder'), $int('largestSameDate'), $int('paywallMarked'), $int('freeMarked'), $int('audio'), $int('video'),
            $bool('hasEtag'), $bool('hasLastModified'), $bool('hasLogo'), $bool('packedKeywords'), $int('otherLanguage'), $int('sponsored'),
            $bool('volatileLastModified'), $bool('spaceBeforeXml'), $bool('movedPermanently'), $int('mismatchedEnclosures'),
            $int('noiseOnlyCategories'), array_key_exists('withDistinctiveCategory', $data) ? $int('withDistinctiveCategory') : $int('withCategories'),
        );
    }
}
