<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Enums\AuditStatus;
use App\Enums\ContentFormat;
use App\Enums\PaywallStatus;

/** Une ligne de medias.csv, interprétée. */
final readonly class MediaRow
{
    public function __construct(
        public string $slug,
        public string $name,
        public string $websiteUrl,
        public ?string $country,
        public ?string $location,
        public ?string $region,
        public bool $hasNewsletter,
        public ?string $feedUrl,
        public ?string $newsletterUrl,
        public ?string $mastodonUrl,
        public ?string $feedFormat,
        public ?string $cms,
        public ?AuditStatus $auditStatus,
        public int $intervalMinutes,
        public ?string $defaultTheme,
        public ?string $unknownThemeLabel,
        public ?PaywallStatus $paywallStatus,
        /** @var list<string> tous les thèmes, dans l'ordre (colonne « themes » de l'export) ; vide : thème par défaut seul */
        public array $themes = [],
        /** @var list<array{url: string, format: ?ContentFormat}> flux en plus du principal (colonne « autres_flux ») */
        public array $extraFeeds = [],
        public ?ContentFormat $feedContentFormat = null,
        public ?string $description = null,
        public ?string $excludedReason = null,
        /** @var list<string> comptes sur les réseaux autres que Mastodon (colonne « reseaux_sociaux ») */
        public array $socialLinks = [],
        public ?string $donationUrl = null,
        public ?string $subscriptionUrl = null,
        /** @var list<string> zones d'un média local, codes ISO 3166-2 (colonne « zones », ADR 037) */
        public array $subdivisions = [],
        /** @var list<string> organisations dont le média est membre (colonne « reseau », séparées par « ; », ADR 050) */
        public array $organizations = [],
    ) {}

    public function hasFeed(): bool
    {
        return $this->feedUrl !== null;
    }

    /** Les flux cassés à l'audit ne sont pas lus. */
    public function feedIsActive(): bool
    {
        return $this->auditStatus !== AuditStatus::Broken;
    }
}
