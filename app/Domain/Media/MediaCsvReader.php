<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\RegionDirectory;
use App\Enums\AuditStatus;
use App\Enums\ContentFormat;
use App\Enums\PaywallStatus;
use InvalidArgumentException;
use SplFileObject;

/**
 * Lit medias.csv (relevé Communivers et audit des flux) et interprète chaque ligne.
 * Ne touche pas à la base : MediaImporter s'en charge.
 */
final class MediaCsvReader
{
    private const REQUIRED = ['slug', 'nom', 'site', 'pays'];

    private const AUDIT = ['ok' => AuditStatus::Ok, 'casse' => AuditStatus::Broken, 'en_sommeil' => AuditStatus::Dormant];

    private const PAYWALL = ['gratuit' => PaywallStatus::Free, 'mixte' => PaywallStatus::Mixed, 'payant' => PaywallStatus::Paid];

    private const COUNTRIES = ['international' => 'INT', 'ue' => 'EU'];

    public function __construct(
        private readonly Dictionary $dictionary,
        private readonly RegionDirectory $regions,
        private readonly Subdivisions $subdivisions = new Subdivisions,
    ) {}

    /** @return list<MediaRow> */
    public function read(string $path): array
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Fichier introuvable : {$path}");
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl(',', '"', '');

        $header = null;
        $rows = [];
        foreach ($file as $fields) {
            /** @var list<string|null> $fields */
            if ($header === null) {
                $header = array_map(static fn (?string $h): string => trim((string) $h, " \u{FEFF}"), $fields);
                $missing = array_diff(self::REQUIRED, $header);
                if ($missing !== []) {
                    throw new InvalidArgumentException('Colonnes manquantes : '.implode(', ', $missing));
                }

                continue;
            }

            /** @var array<string, string> $values */
            $values = array_combine($header, array_map(static fn (?string $v): string => self::unescape(trim((string) $v)), array_pad($fields, count($header), '')));
            $rows[] = $this->parse($values);
        }

        return $rows;
    }

    /** Adresse web valide en http ou https (https seul si demandé), sinon null ; au plus 2048 caractères. */
    private static function webUrl(string $value, bool $httpsOnly = false): ?string
    {
        $pattern = $httpsOnly ? '/^https:\/\//i' : '/^https?:\/\//i';
        // Pas de filter_var : il refuse les adresses accentuées, courantes chez les médias.
        if ($value === '' || strlen($value) > 2048 || preg_match($pattern, $value) !== 1 || preg_match('/[\s\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }

        return $value;
    }

    /** Retire l'apostrophe posée par l'export devant une valeur qui ressemblerait à une formule. */
    private static function unescape(string $value): string
    {
        return preg_match("/^'[=+\-@\t\r]/", $value) === 1 ? substr($value, 1) : $value;
    }

    /** @param  array<string, string>  $row */
    public function parse(array $row): MediaRow
    {
        [$country, $location] = $this->splitCountry($row['pays']);
        // Colonne « region » (export de la base) : un identifiant de région connu l'emporte sur le lieu.
        $regionColumn = $row['region'] ?? '';
        $region = $regionColumn !== '' && array_key_exists($regionColumn, $this->regions->labels())
            ? $regionColumn
            : ($location === null ? null : $this->regionFor($location));
        $known = array_keys($this->dictionary->themeLabels());
        $themes = array_values(array_intersect(preg_split('/\s+/', $row['themes'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [], $known));
        $themeLabel = $row['theme_defaut_propose'] ?? '';
        $theme = $themeLabel === '' ? null : $this->dictionary->slugForLabel($themeLabel);
        $interval = (int) ($row['intervalle_releve_min'] ?? 0);

        // Mêmes règles d'adresse qu'à l'édition (MediaEditor) : http ou https, jamais javascript: ni data:,
        // puisque ces adresses deviennent des liens sur les pages publiques.
        $website = self::webUrl($row['site']);
        if ($website === null) {
            throw new InvalidArgumentException("Adresse du site refusée pour « {$row['slug']} » : http ou https seulement.");
        }

        return new MediaRow(
            slug: $row['slug'],
            name: $row['nom'],
            websiteUrl: $website,
            country: $country,
            location: $location,
            region: $region,
            network: ($row['reseau'] ?? '') === '' ? null : $row['reseau'],
            hasNewsletter: strtolower($row['infolettre'] ?? '') === 'oui',
            feedUrl: self::webUrl($row['flux'] ?? ''),
            newsletterUrl: self::webUrl($row['inscription_infolettre'] ?? ''),
            mastodonUrl: self::webUrl($row['mastodon'] ?? '', httpsOnly: true),
            feedFormat: ($row['format'] ?? '') === '' ? null : $row['format'],
            cms: in_array($row['cms'] ?? '', ['', 'inconnu'], true) ? null : $row['cms'],
            auditStatus: self::AUDIT[$row['etat_audit'] ?? ''] ?? null,
            intervalMinutes: $interval > 0 ? $interval : 360,
            defaultTheme: $theme,
            unknownThemeLabel: $themeLabel !== '' && $theme === null ? $themeLabel : null,
            paywallStatus: self::PAYWALL[strtolower($row['statut_payant'] ?? '')] ?? null,
            themes: $themes,
            extraFeeds: $this->extraFeeds($row['autres_flux'] ?? ''),
            feedContentFormat: ContentFormat::tryFrom($row['format_contenu'] ?? ''),
            description: ($row['description'] ?? '') === '' ? null : mb_substr($row['description'], 0, 300),
            excludedReason: ($row['raison_ecart'] ?? '') === '' ? null : $row['raison_ecart'],
            donationUrl: self::webUrl($row['don'] ?? ''),
            subscriptionUrl: self::webUrl($row['abonnement'] ?? ''),
            socialLinks: SocialLinks::clean(preg_split('/\s+/u', trim($row['reseaux_sociaux'] ?? '')) ?: []),
            // Codes inconnus de data/lieux.json écartés : ils seraient refusés à l'édition (ADR 037).
            subdivisions: array_values(array_filter(Subdivisions::clean(preg_split('/[\s,;]+/u', $row['zones'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: []) ?? [], fn (string $c): bool => $this->subdivisions->has($c))),
        );
    }

    /**
     * « podcast:https://… video:https://… https://… » : un flux par entrée, format facultatif.
     *
     * @return list<array{url: string, format: ?ContentFormat}>
     */
    private function extraFeeds(string $value): array
    {
        $feeds = [];
        foreach (preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            $format = null;
            if (preg_match('/^(article|podcast|video|magazine):(https?:\/\/.+)$/i', $entry, $m) === 1) {
                [$format, $entry] = [ContentFormat::from(strtolower($m[1])), $m[2]];
            }
            if (preg_match('/^https?:\/\//i', $entry) === 1) {
                $feeds[] = ['url' => $entry, 'format' => $format];
            }
        }

        return $feeds;
    }

    /**
     * « FR (Grenoble) » → ['FR', 'Grenoble'] ; « International » → ['INT', null].
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function splitCountry(string $value): array
    {
        $named = self::COUNTRIES[strtolower(trim($value))] ?? null;
        if ($named !== null) {
            return [$named, null];
        }

        if (preg_match('/^\s*([A-Za-z]{2})\s*(?:\((.+)\))?\s*$/u', $value, $m) === 1) {
            return [strtoupper($m[1]), isset($m[2]) ? trim($m[2]) : null];
        }

        return [$value === '' ? null : $value, null];
    }

    /** « Sarthe, Mayenne » : le premier lieu reconnu donne la région. */
    private function regionFor(string $location): ?string
    {
        foreach ([$location, ...explode(',', $location)] as $place) {
            $region = $this->regions->regionFor($place);
            if ($region !== null) {
                return $region;
            }
        }

        return null;
    }
}
