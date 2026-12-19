<?php

declare(strict_types=1);

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;

beforeEach(function (): void {
    $this->dictionary = Dictionary::fromFile(dirname(__DIR__, 3).'/data/dictionnaire.json');
});

it('contient les 16 thèmes du concept, dans l’ordre (ADR 046)', function (): void {
    expect($this->dictionary->themeLabels())->toHaveCount(16)
        ->and($this->dictionary->themeLabels())->toHaveKeys(['culture-et-arts', 'idees-histoire-et-sciences', 'villes-campagnes-et-transports'])
        ->and($this->dictionary->themeLabels())->not->toHaveKey('culture-et-idees')
        ->and(array_key_first($this->dictionary->themeLabels()))->toBe('ecologie-et-climat')
        ->and(array_key_last($this->dictionary->themeLabels()))->toBe('sport-et-grand-air');
});

it('retrouve le slug d’un thème à partir de son libellé, accents ou non', function (): void {
    expect($this->dictionary->slugForLabel('Écologie et climat'))->toBe('ecologie-et-climat')
        ->and($this->dictionary->slugForLabel('justice, police et libertes'))->toBe('justice-police-et-libertes')
        ->and($this->dictionary->slugForLabel('Éducation et jeunesse'))->toBe('education-et-jeunesse')
        ->and($this->dictionary->slugForLabel('Agriculture'))->toBeNull();
});

it('expose la liste de bruit, les genres et les marqueurs payants', function (): void {
    expect($this->dictionary->noise)->toContain('non classe')
        ->and($this->dictionary->genres)->toHaveKey('enquete')
        ->and($this->dictionary->paywallMarkers)->toContain('reserve aux abonnes');
});

it('expose les motifs d’exclusion du genre enquête', function (): void {
    expect($this->dictionary->genreExclusions)->toHaveKey('enquete')
        ->and($this->dictionary->genreExclusions['enquete'])->not->toBeEmpty();
});

it('refuse un motif d’exclusion de genre invalide', function (): void {
    new Dictionary(themes: [], genres: [], noise: [], paywallMarkers: [], genreExclusions: ['enquete' => ['(sans fin']]);
})->throws(InvalidArgumentException::class);

it('signale un fichier absent', function (): void {
    Dictionary::fromFile('/nulle/part.json');
})->throws(InvalidArgumentException::class);

it('range l’école et la jeunesse sans prendre les faux amis courants', function (): void {
    $matcher = new DictionaryMatcher($this->dictionary);
    $themes = fn (string $title): array => array_keys($matcher->themes($title));

    expect($themes('Les enseignants du lycée en grève'))->toContain('education-et-jeunesse')
        ->and($themes('La scolarisation des enfants handicapés'))->toContain('education-et-jeunesse')
        ->and($themes('Les enseignements du scrutin'))->not->toContain('education-et-jeunesse')
        ->and($themes('À l’université d’été du Medef'))->not->toContain('education-et-jeunesse')
        ->and($themes('Des apprentis sorciers de la finance'))->not->toContain('education-et-jeunesse')
        ->and($themes('Faire de la pédagogie sur la réforme'))->not->toContain('education-et-jeunesse');
});
