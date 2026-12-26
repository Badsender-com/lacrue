<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Enums\PaywallStatus;
use Illuminate\Support\Str;

/** Un média dans la liste publique (/medias) : nom, étiquettes et de quoi le filtrer. */
final readonly class DirectoryEntry
{
    /**
     * @param  array<string, string>  $themes  slug => libellé, thème principal d'abord
     * @param  array<string, string>  $formats  valeur de ContentFormat => libellé
     * @param  array<string, string>  $organizations  slug => nom (ADR 050)
     * @param  array<string, string>  $localZones  zones locales d'un autre pays, code => nom (« BE-BRU » => « Bruxelles-Capitale », ADR 048)
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public array $themes,
        public array $formats,
        public ?string $region,
        public ?string $regionLabel,
        public ?string $countryLabel,
        public ?PaywallStatus $paywall,
        public bool $hasNewsletter,
        public ?string $newsletterUrl,
        public bool $included,
        public ?string $reason = null,
        public ?string $feedUrl = null,
        public ?string $podcastUrl = null,
        public ?string $mastodonUrl = null,
        public ?string $websiteUrl = null,
        public ?string $videoUrl = null,
        public array $organizations = [],
        public array $localZones = [],
    ) {}

    /**
     * Zones locales du média, dans tous les pays : sa région française, ou ses zones d'un autre pays.
     * Vide pour un média national.
     *
     * @return list<string>
     */
    public function areas(): array
    {
        return [...($this->region === null ? [] : [$this->region]), ...array_map(strval(...), array_keys($this->localZones))];
    }

    /** @return array<string, string> zone => nom, pour les étiquettes « Local : … » */
    public function areaLabels(): array
    {
        return ($this->region === null ? [] : [$this->region => (string) $this->regionLabel]) + $this->localZones;
    }

    /** Au moins un flux lu par l'instance : articles, podcast ou vidéo. */
    /**
     * Valeurs simples, pour le cache de l'annuaire : le cache ne désérialise aucun objet
     * (config cache.serializable_classes), on y range donc des tableaux.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['paywall' => $this->paywall?->value] + get_object_vars($this);
    }

    /** @param  array<string, mixed>  $data  sortie de toArray() */
    public static function fromArray(array $data): self
    {
        $data['paywall'] = $data['paywall'] === null ? null : PaywallStatus::from($data['paywall']);

        return new self(...$data);
    }

    public function hasFeed(): bool
    {
        return $this->feedUrl !== null || $this->podcastUrl !== null || $this->videoUrl !== null;
    }

    /** Une adresse web (http ou https), sinon rien : les liens de l'annuaire ne mènent qu'à des pages. */
    public static function webUrl(?string $url): ?string
    {
        return $url !== null && preg_match('#^https?://[^\s]+$#i', $url) === 1 ? $url : null;
    }

    /** Initiale pour les repères alphabétiques : une lettre sans accent, « # » sinon. */
    public function letter(): string
    {
        $first = strtoupper(substr(self::fold($this->name), 0, 1));

        return preg_match('/^[A-Z]$/', $first) === 1 ? $first : '#';
    }

    /** Nom sans accents ni majuscules, pour la recherche. */
    public function searchKey(): string
    {
        return self::fold($this->name);
    }

    public static function fold(string $text): string
    {
        return strtolower(Str::ascii($text));
    }
}
