<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Données structurées schema.org de l'annuaire (T44) : la page comme collection, la liste des
 * médias repris (nom, fiche, site) et les questions fréquentes. Aucune donnée de lecteur.
 */
final class DirectoryStructuredData
{
    /**
     * Toutes les adresses partent de celle de l'instance ($siteUrl), jamais de la requête.
     *
     * @param  list<DirectoryEntry>  $entries
     * @param  list<array{question: string, answer: string, links: array<string, string>}>  $questions
     * @return array<string, mixed>
     */
    public static function build(array $entries, array $questions, string $pageUrl, string $title, string $description, string $siteName, string $siteUrl): array
    {
        $items = [];
        $position = 0;
        $base = rtrim($siteUrl, '/');
        foreach ($entries as $entry) {
            if (! $entry->included) {
                continue;
            }
            $organization = [
                '@type' => 'NewsMediaOrganization',
                'name' => $entry->name,
                'url' => $entry->websiteUrl ?? $base.'/medias/'.rawurlencode($entry->slug),
            ];
            $items[] = [
                '@type' => 'ListItem',
                'position' => ++$position,
                'url' => $base.'/medias/'.rawurlencode($entry->slug),
                'item' => $organization,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'CollectionPage',
                    '@id' => $pageUrl,
                    'url' => $pageUrl,
                    'name' => $title,
                    'description' => $description,
                    'inLanguage' => 'fr',
                    'isPartOf' => ['@type' => 'WebSite', 'name' => $siteName, 'url' => $siteUrl],
                    'mainEntity' => [
                        '@type' => 'ItemList',
                        'name' => $title,
                        'numberOfItems' => count($items),
                        'itemListElement' => $items,
                    ],
                ],
                [
                    '@type' => 'FAQPage',
                    'url' => $pageUrl,
                    'mainEntity' => array_map(static fn (array $q): array => [
                        '@type' => 'Question',
                        'name' => $q['question'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['answer']],
                    ], $questions),
                ],
            ],
        ];
    }
}
