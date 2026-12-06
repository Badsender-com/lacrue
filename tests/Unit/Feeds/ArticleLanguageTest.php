<?php

declare(strict_types=1);

use App\Domain\Feeds\ArticleLanguage;
use App\Domain\Feeds\ArticleNormalizer;
use App\Domain\Feeds\FeedItem;

function languageItem(string $link, ?string $language = null): FeedItem
{
    return new FeedItem(
        guid: $link, link: $link, title: 'Un titre', publishedAt: null, updatedAt: null, categories: [],
        summary: null, content: null, imageUrl: null, enclosures: [], language: $language,
    );
}

describe('Étiquette de langue', function (): void {
    it('garde la langue principale, en minuscules', function (?string $tag, ?string $expected): void {
        expect(ArticleLanguage::fromTag($tag))->toBe($expected);
    })->with([
        ['fr', 'fr'],
        ['fr-FR', 'fr'],
        ['en_US', 'en'],
        ['FR', 'fr'],
        [' de-CH ', 'de'],
        ['', null],
        [null, null],
        ['français', null],
        ['fr;en', null],
    ]);
});

describe('Adresse', function (): void {
    it('lit un segment de langue en tête du chemin', function (string $url, ?string $expected): void {
        expect(ArticleLanguage::fromUrl($url))->toBe($expected);
    })->with([
        'Vertige Media, version anglaise' => ['https://vertigemedia.example/en/the-river-rises/', 'en'],
        'espagnol' => ['https://media.example/es/un-titulo', 'es'],
        'variante régionale' => ['https://media.example/pt-br/um-titulo', 'pt'],
        'majuscules' => ['https://media.example/EN/title', 'en'],
        'version française explicite' => ['https://media.example/fr/un-titre', 'fr'],
        'sans segment de langue' => ['https://media.example/2026/12/06/un-titre/', null],
        'rubrique de deux lettres qui n’est pas une langue' => ['https://media.example/tv/une-emission', null],
        'Europe, pas le basque' => ['https://media.example/eu/bruxelles', null],
        'langue en second segment' => ['https://media.example/monde/en/title', null],
        'page seule' => ['https://media.example/en', null],
        'pas de chemin' => ['https://media.example', null],
    ]);
});

describe('Ordre', function (): void {
    it('prend d’abord le xml:lang de l’article', function (): void {
        expect((new ArticleLanguage)->resolve('de', 'fr-FR', 'https://media.example/en/title'))->toBe('de');
    });

    it('fait passer l’adresse avant la langue du flux : un flux français qui publie aussi ses traductions', function (): void {
        expect((new ArticleLanguage)->resolve(null, 'fr-FR', 'https://media.example/en/title'))->toBe('en')
            ->and((new ArticleLanguage)->resolve(null, 'fr-FR', 'https://media.example/un-titre'))->toBe('fr');
    });

    it('rend null quand rien ne dit la langue', function (): void {
        expect((new ArticleLanguage)->resolve(null, null, 'https://media.example/un-titre'))->toBeNull()
            ->and((new ArticleLanguage)->resolve('n’importe quoi', '', 'https://media.example/un-titre'))->toBeNull();
    });
});

describe('Nettoyage d’un article', function (): void {
    it('donne sa langue à l’article normalisé', function (): void {
        $normalizer = new ArticleNormalizer;

        expect($normalizer->normalize(languageItem('https://media.example/en/title?utm_source=x'), feedLanguage: 'fr')->language)->toBe('en')
            ->and($normalizer->normalize(languageItem('https://media.example/un-titre'), feedLanguage: 'fr-FR')->language)->toBe('fr')
            ->and($normalizer->normalize(languageItem('https://media.example/un-titre', 'es'), feedLanguage: 'fr')->language)->toBe('es')
            ->and($normalizer->normalize(languageItem('https://media.example/un-titre'))->language)->toBeNull();
    });

    it('nomme les langues pour les pages publiques', function (): void {
        expect(ArticleLanguage::label('fr'))->toBe('français')
            ->and(ArticleLanguage::label('xx'))->toBe('xx');
    });
});
