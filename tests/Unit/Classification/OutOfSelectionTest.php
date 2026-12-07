<?php

declare(strict_types=1);

use App\Domain\Classification\ArticleInput;
use App\Domain\Classification\Classifier;
use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Classification\Normalizer;
use App\Domain\Classification\PlaceMatcher;
use App\Domain\Classification\RegionDirectory;
use App\Enums\ContentFormat;

beforeEach(function (): void {
    $root = dirname(__DIR__, 3);
    $this->dictionary = Dictionary::fromFile("{$root}/data/dictionnaire.json");
    $this->classifier = new Classifier(
        new DictionaryMatcher($this->dictionary),
        new PlaceMatcher(RegionDirectory::fromFile("{$root}/data/lieux.json")),
    );
});

function outOfSelectionInput(array $overrides = []): ArticleInput
{
    return new ArticleInput(...($overrides + [
        'title' => 'La Loire en crue',
        'url' => 'https://media.example/la-loire-en-crue/',
        'categories' => [],
        'mediaThemes' => ['ecologie-et-climat'],
        'mediaRegion' => null,
        'mediaPaywall' => null,
        'format' => ContentFormat::Article,
    ]));
}

describe('Contenus sponsorisés', function (): void {
    it('lit la liste « sponsorise » du dictionnaire', function (): void {
        expect($this->dictionary->sponsoredMarkers)->toContain('publireportage', 'contenu de marque', 'brand content');
    });

    it('repère un marqueur dans le titre ou les catégories', function (array $overrides): void {
        expect($this->classifier->classify(outOfSelectionInput($overrides))->isSponsored)->toBeTrue();
    })->with([
        'titre' => [['title' => 'Publireportage : la ville de demain']],
        'titre accentué' => [['title' => 'Sponsorisé par une marque de vélos']],
        'catégorie' => [['categories' => ['Contenu de marque']]],
        'catégorie à tirets' => [['categories' => ['Publi-rédactionnel']]],
        'partenariat rémunéré' => [['title' => 'Partenariat rémunéré : un voyage avec une agence']],
    ]);

    it('repère une mention au tout début de l’extrait', function (string $excerpt): void {
        expect($this->classifier->classify(outOfSelectionInput(['excerpt' => $excerpt]))->isSponsored)->toBeTrue();
    })->with([
        'partenariat' => ['Article publié dans le cadre d’un partenariat. Découvrez les ressources ludo-pédagogiques sur les 3R.'],
        'partenariat, sans « article »' => ['Publié dans le cadre d\'un partenariat avec une fondation : un concours pour les écoles.'],
        'publi-communiqué' => ['[Publi-communiqué] Un nouvel ordinateur pour les enseignants.'],
        'contenu sponsorisé' => ['Contenu sponsorisé – Une semaine pour la mobilité douce.'],
    ]);

    it('repère un publi-communiqué dans le titre', function (): void {
        expect($this->classifier->classify(outOfSelectionInput(['title' => '[Publi-communiqué] MacBook pour les enseignants']))->isSponsored)->toBeTrue();
    });

    it('ne lit l’extrait qu’à son tout début', function (string $excerpt): void {
        expect($this->classifier->classify(outOfSelectionInput(['excerpt' => $excerpt]))->isSponsored)->toBeFalse();
    })->with([
        'mention plus loin' => ['Le gouvernement a publié dans le cadre d’un partenariat avec l’Ademe un rapport sur l’eau.'],
        'sujet de l’article' => ['Les publireportages envahissent la presse régionale.'],
        'partenariat entre rédactions' => ['En partenariat avec Disclose, notre enquête sur les pesticides.'],
    ]);

    it('ne lit pas l’extrait, et laisse les autres articles', function (): void {
        $result = $this->classifier->classify(outOfSelectionInput(['excerpt' => 'Cet article n’est pas un publireportage.']));

        expect($result->isSponsored)->toBeFalse()
            ->and($result->inExcludedCategory)->toBeFalse()
            ->and($this->classifier->classify(outOfSelectionInput(['title' => 'Les sponsors des Jeux olympiques']))->isSponsored)->toBeFalse()
            ->and($this->classifier->classify(outOfSelectionInput(['title' => 'Une enquête en partenariat avec Disclose']))->isSponsored)->toBeFalse();
    });

    it('garde le classement d’un article sponsorisé : seul le drapeau le tient hors des lettres', function (): void {
        $result = $this->classifier->classify(outOfSelectionInput(['title' => 'Publireportage : le climat change']));

        expect($result->isSponsored)->toBeTrue()
            ->and($result->themeSlugs())->toContain('ecologie-et-climat');
    });
});

describe('Catégories hors sélection', function (): void {
    it('marque l’article qui porte une catégorie hors sélection de son média', function (): void {
        $normalized = (new Normalizer)->normalize('Vert vous parle');
        $result = $this->classifier->classify(outOfSelectionInput([
            'title' => 'Soutenez Vert avant la fin de l’année',
            'categories' => ['Vert vous parle'],
            'validatedMappings' => [$normalized => null],
            'knownMappings' => [$normalized => true],
            'excludedMappings' => [$normalized => true],
        ]));

        expect($result->inExcludedCategory)->toBeTrue()
            ->and($result->isSponsored)->toBeFalse()
            ->and($result->proposedMappings)->toBe([]);
    });

    it('marque l’article même quand la catégorie hors sélection est aussi du bruit', function (): void {
        $result = $this->classifier->classify(outOfSelectionInput([
            'categories' => ['À la une'],
            'excludedMappings' => [(new Normalizer)->normalize('À la une') => true],
        ]));

        expect($result->inExcludedCategory)->toBeTrue();
    });

    it('ne marque pas un article sans cette catégorie', function (): void {
        $result = $this->classifier->classify(outOfSelectionInput([
            'categories' => ['Climat'],
            'excludedMappings' => [(new Normalizer)->normalize('Vert vous parle') => true],
        ]));

        expect($result->inExcludedCategory)->toBeFalse();
    });
});
