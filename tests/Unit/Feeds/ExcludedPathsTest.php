<?php

declare(strict_types=1);

use App\Domain\Feeds\ExcludedPaths;

it('lit une saisie séparée par des virgules, des espaces ou des retours à la ligne', function (): void {
    expect(ExcludedPaths::fromInput("/en/, /ES/\n/partenaires/  /en/")->paths)->toBe(['/en/', '/es/', '/partenaires/'])
        ->and(ExcludedPaths::fromInput(['/en/', ' '])->paths)->toBe(['/en/'])
        ->and(ExcludedPaths::fromInput('')->isEmpty())->toBeTrue()
        ->and(ExcludedPaths::fromInput(null)->toStored())->toBeNull();
});

it('refuse ce qui n’est pas un début de chemin', function (mixed $input): void {
    ExcludedPaths::fromInput($input);
})->with([
    'sans barre au début' => ['en/'],
    'adresse complète' => ['https://media.example/en/'],
    'tout le flux' => ['/'],
    'expression régulière' => ['/(a+)+$/'],
    'joker' => ['/en/*'],
    'paramètre' => ['/?lang=en'],
    'fragment' => ['/en/#x'],
    'trop long' => ['/'.str_repeat('a', ExcludedPaths::MAX_LENGTH)],
    'pas un texte' => [[['/en/']]],
])->throws(InvalidArgumentException::class);

it('borne le nombre de débuts de chemin', function (): void {
    ExcludedPaths::fromInput(array_map(static fn (int $i): string => "/rubrique-{$i}/", range(1, ExcludedPaths::MAX_PATHS + 1)));
})->throws(InvalidArgumentException::class);

it('compare le début du chemin de l’adresse, sans tenir compte des majuscules', function (): void {
    $excluded = ExcludedPaths::fromInput('/en/');

    expect($excluded->matches('https://vertigemedia.example/en/the-river-rises/'))->toBeTrue()
        ->and($excluded->matches('https://vertigemedia.example/EN/The-River/'))->toBeTrue()
        ->and($excluded->matches('https://vertigemedia.example/la-crue-monte/'))->toBeFalse()
        ->and($excluded->matches('https://vertigemedia.example/environnement/en/'))->toBeFalse()
        ->and($excluded->matches('https://vertigemedia.example/?p=/en/'))->toBeFalse()
        ->and(ExcludedPaths::none()->matches('https://vertigemedia.example/en/x'))->toBeFalse();
});

it('ignore une valeur mal formée lue en base plutôt que de bloquer la collecte', function (): void {
    expect(ExcludedPaths::fromStored(['pas un chemin'])->isEmpty())->toBeTrue()
        ->and(ExcludedPaths::fromStored(['/en/', 3])->paths)->toBe(['/en/'])
        ->and(ExcludedPaths::fromStored(null)->isEmpty())->toBeTrue();
});
