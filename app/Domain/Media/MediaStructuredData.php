<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Données structurées schema.org de la fiche d'un média : la page, et le média comme organisation
 * de presse (nom, site, description, logo servi par l'instance, comptes publics). Aucune donnée de lecteur.
 */
final class MediaStructuredData
{
    /**
     * @param  list<string>  $sameAs  adresses publiques du média ailleurs (réseaux sociaux)
     * @return array<string, mixed>
     */
    public static function build(
        string $name,
        string $pageUrl,
        string $websiteUrl,
        ?string $description,
        ?string $logoUrl,
        array $sameAs,
        string $siteName,
        string $siteUrl,
    ): array {
        $organization = array_filter([
            '@type' => 'NewsMediaOrganization',
            'name' => $name,
            'url' => $websiteUrl,
            'description' => $description !== null && trim($description) !== '' ? $description : null,
            'logo' => $logoUrl,
            'sameAs' => $sameAs === [] ? null : array_values(array_unique($sameAs)),
        ], static fn (mixed $value): bool => $value !== null);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            '@id' => $pageUrl,
            'url' => $pageUrl,
            'name' => $name,
            'inLanguage' => 'fr',
            'isPartOf' => ['@type' => 'WebSite', 'name' => $siteName, 'url' => $siteUrl],
            'mainEntity' => $organization,
        ];
    }
}
