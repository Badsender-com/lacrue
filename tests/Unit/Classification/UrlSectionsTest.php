<?php

declare(strict_types=1);

use App\Domain\Classification\UrlSections;

it('lit les rubriques placées avant le dernier segment', function (string $url, array $expected): void {
    expect((new UrlSections)->sections($url))->toBe($expected);
})->with([
    'une rubrique' => ['https://m.example/penser-les-luttes/rire-du-patriarcat', ['/penser-les-luttes/']],
    'deux rubriques' => ['https://m.example/monde/finlande/du-golfe-de-finlande', ['/monde/', '/finlande/']],
    'dates et numéros laissés' => ['https://m.example/2026/11/21/greve-papeterie/', []],
    'segments courts laissés' => ['https://m.example/fr/a/culture/le-titre', ['/culture/']],
    'accents décodés' => ['https://m.example/%C3%A9cologie/le-titre.html?utm_source=x', ['/écologie/']],
    'sans doublon' => ['https://m.example/monde/Monde/le-titre', ['/monde/']],
    'titre seul' => ['https://m.example/le-titre', []],
    'sans chemin' => ['https://m.example', []],
]);

it('garde quatre rubriques au plus', function (): void {
    expect((new UrlSections)->sections('https://m.example/une/deux/trois/quatre/cinq/le-titre'))->toHaveCount(4);
});

it('donne le dernier segment, sans extension', function (string $url, string $expected): void {
    expect((new UrlSections)->slug($url))->toBe($expected);
})->with([
    ['https://m.example/ecologie/la-zad-resiste.html?utm_source=x', 'la-zad-resiste'],
    ['https://m.example/2026/11/21/greve-papeterie/', 'greve-papeterie'],
    ['https://m.example/spip.php?article42', 'spip'],
    ['https://m.example', ''],
]);

it('ne lit pas de rubrique dans une adresse de plateforme, ni « index.php », et retire la saison', function (string $url, array $expected): void {
    expect((new UrlSections)->sections($url))->toBe($expected);
})->with([
    'YouTube' => ['https://www.youtube.com/shorts/abc123', []],
    'Ausha' => ['https://podcast.ausha.co/parallele-sud/episode-12', []],
    'Spotify' => ['https://open.spotify.com/episode/xyz', []],
    'WordPress' => ['https://mob.example/index.php/2026/12/01/le-titre/', []],
    'saison' => ['https://lesjours.example/obsessions/face-a-face-b-saison-5/ep3-titre', ['/obsessions/', '/face-a-face-b/']],
]);
