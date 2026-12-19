<?php

declare(strict_types=1);

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;

function testDictionary(): Dictionary
{
    return new Dictionary(
        themes: [
            ['slug' => 'culture', 'label' => 'Culture', 'mots' => ['art', 'cinema', 'bande dessinee', 'bd']],
            ['slug' => 'ecologie', 'label' => 'Écologie', 'mots' => ['ecolog', 'climat', 'eau', 'mega bassine']],
            ['slug' => 'racisme', 'label' => 'Racisme', 'mots' => ['extreme droite', 'racis']],
        ],
        genres: ['enquete' => ['enquete', 'investigation']],
        noise: ['non classe', 'a la une', 'articles'],
        paywallMarkers: ['reserve aux abonnes', 'premium'],
    );
}

beforeEach(function (): void {
    $this->matcher = new DictionaryMatcher(testDictionary());
});

describe('racines', function (): void {
    it('reconnaît une racine longue en début de mot, accents et casse ignorés', function (): void {
        expect($this->matcher->themes('Les politiques ÉCOLOGIQUES du climat'))->toBe(['ecologie' => ['ecolog', 'climat']]);
    });

    it('ne reconnaît pas une racine longue au milieu d’un mot', function (): void {
        expect($this->matcher->themes('antiracisme'))->toBe([]);
    });

    it('ne laisse pas « art » déclencher « article »', function (): void {
        expect($this->matcher->themes('Un article sur les artistes'))->toBe([])
            ->and($this->matcher->themes('L’art contemporain'))->toBe(['culture' => ['art']]);
    });

    it('exige le mot entier pour une racine de 3 lettres ou moins', function (string $text, array $expected): void {
        expect($this->matcher->themes($text))->toBe($expected);
    })->with([
        ['La guerre de l’eau', ['ecologie' => ['eau']]],
        ['Un nouveau bureau', []],
        ['Une BD sur le Larzac', ['culture' => ['bd']]],
        ['Les bdsm', []],
    ]);

    it('reconnaît une racine de plusieurs mots, dans l’ordre', function (string $text, array $expected): void {
        expect($this->matcher->themes($text))->toBe($expected);
    })->with([
        ['Contre les méga-bassines', ['ecologie' => ['mega bassine']]],
        ['L’extrême droite progresse', ['racisme' => ['extreme droite']]],
        ['La droite extrême', []],
        ['Festival de la bande dessinée', ['culture' => ['bande dessinee']]],
    ]);

    it('renvoie plusieurs thèmes quand le texte en contient plusieurs', function (): void {
        expect(array_keys($this->matcher->themes('Cinéma et climat')))->toBe(['culture', 'ecologie']);
    });

    it('ne trouve rien dans un texte vide', function (): void {
        expect($this->matcher->themes(''))->toBe([])->and($this->matcher->themes(' - / '))->toBe([]);
    });
});

describe('bruit', function (): void {
    it('ignore les valeurs de la liste de bruit, comparées en entier', function (string $value, bool $expected): void {
        expect($this->matcher->isNoise($value))->toBe($expected);
    })->with([
        ['Non classé', true],
        ['À la une', true],
        ['  ARTICLES ', true],
        ['', true],
        ['Articles de fond', false],
        ['Écologie', false],
    ]);
});

describe('mots exclus (ADR 031)', function (): void {
    beforeEach(function (): void {
        $this->excluding = new DictionaryMatcher(new Dictionary(
            themes: [
                ['slug' => 'culture', 'label' => 'Culture', 'mots' => ['livre', 'bd', 'livre audio'], 'exclus' => ['livreur', 'bd']],
                ['slug' => 'social', 'label' => 'Social', 'mots' => ['livreur']],
            ],
            genres: [],
            noise: [],
            paywallMarkers: [],
        ));
    });

    it('écarte un mot exclu de toutes les racines de son thème', function (): void {
        expect($this->excluding->themes('Les livreurs en grève'))->toBe(['social' => ['livreur']])
            ->and($this->excluding->themes('Un livreur'))->toBe(['social' => ['livreur']]);
    });

    it('garde les autres mots qui commencent par la racine', function (): void {
        expect($this->excluding->themes('Un livre'))->toBe(['culture' => ['livre']])
            ->and($this->excluding->themes('Les livres de la rentrée'))->toBe(['culture' => ['livre']]);
    });

    it('applique au mot exclu court la règle du mot entier', function (): void {
        expect($this->excluding->themes('Une BD'))->toBe([])
            ->and($this->excluding->themes('Livres et bdx'))->toBe(['culture' => ['livre']]);
    });

    it('ne laisse pas une racine de plusieurs mots enjamber un mot exclu', function (): void {
        expect($this->excluding->themes('Livreur audio'))->toBe(['social' => ['livreur']])
            ->and($this->excluding->themes('Un livre audio'))->toBe(['culture' => ['livre', 'livre audio']]);
    });
});

describe('genres et payant', function (): void {
    it('reconnaît le genre enquête', function (): void {
        expect($this->matcher->hasGenre('enquete', 'Notre enquête sur l’eau'))->toBeTrue()
            ->and($this->matcher->hasGenre('enquete', 'Investigations'))->toBeTrue()
            ->and($this->matcher->hasGenre('enquete', 'Une tribune'))->toBeFalse()
            ->and($this->matcher->hasGenre('inconnu', 'enquête'))->toBeFalse();
    });

    it('n’accorde pas le genre au titre seul quand un motif d’exclusion y répond', function (): void {
        $matcher = new DictionaryMatcher(new Dictionary(
            themes: [],
            genres: ['enquete' => ['enquete', 'reportage']],
            noise: [],
            paywallMarkers: [],
            genreExclusions: ['enquete' => ['\\bsous enquete\\b', '\\benquete preliminaire\\b']],
        ));

        expect($matcher->hasGenre('enquete', 'Un magistrat sous enquête'))->toBeFalse()
            ->and($matcher->hasGenre('enquete', 'Enquête préliminaire après la crue'))->toBeFalse()
            ->and($matcher->hasGenre('enquete', 'Notre enquête sur l’eau'))->toBeTrue()
            ->and($matcher->hasGenre('enquete', 'Un magistrat sous enquête', ['Enquêtes']))->toBeTrue()
            ->and($matcher->hasGenre('enquete', 'Un titre', ['/reportages/']))->toBeTrue()
            ->and($matcher->hasGenre('enquete', 'Un titre', ['Social']))->toBeFalse();
    });

    it('applique les motifs d’exclusion aux catégories, et ignore une catégorie trop longue', function (): void {
        $matcher = new DictionaryMatcher(new Dictionary(
            themes: [],
            genres: ['enquete' => ['enquete']],
            noise: [],
            paywallMarkers: [],
            genreExclusions: ['enquete' => ['\\benquet(er|ent)\\b', '\\benquetes? sociales?\\b']],
        ));

        expect($matcher->hasGenre('enquete', 'Un titre', ['Enquêter']))->toBeFalse() // axe éditorial de Terrestres
            ->and($matcher->hasGenre('enquete', 'Un titre', ['Enquête sociale']))->toBeFalse() // procédure pénale (Paris-luttes)
            ->and($matcher->hasGenre('enquete', 'Un titre', ['Enquêtes']))->toBeTrue()
            ->and($matcher->hasGenre('enquete', 'Un titre', [str_repeat('un fragment de phrase collé ', 4).'enquête']))->toBeFalse();
    });

    it('reconnaît un marqueur de contenu payant', function (): void {
        expect($this->matcher->hasPaywallMarker('Réservé aux abonnés'))->toBeTrue()
            ->and($this->matcher->hasPaywallMarker('Premium'))->toBeTrue()
            ->and($this->matcher->hasPaywallMarker('Gratuit'))->toBeFalse();
    });
});

describe('adresses', function (): void {
    it('garde le chemin, sans domaine, extension ni paramètres', function (string $url, string $expected): void {
        expect($this->matcher->pathText($url))->toBe($expected);
    })->with([
        ['https://www.cinema-libre.example/ecologie/la-zad-resiste.html?utm_source=x', 'ecologie la zad resiste'],
        ['https://m.example/2026/11/21/greve-papeterie/', '2026 11 21 greve papeterie'],
        ['https://m.example/spip.php?article42', 'spip'],
        ['https://m.example/r%C3%A9pression', 'repression'],
        ['https://m.example', ''],
    ]);

    it('ne prend pas de thème dans le nom de domaine', function (): void {
        expect($this->matcher->themes($this->matcher->pathText('https://www.ecologie-info.example/sport/le-match')))->toBe([]);
    });
    it('refuse un motif de bruit invalide', function (): void {
        new Dictionary([], [], [], [], noisePatterns: ['(non fermé']);
    })->throws(InvalidArgumentException::class, 'Motif de bruit invalide');
});

describe('dictionnaire réel', function (): void {
    beforeEach(function (): void {
        $this->real = new DictionaryMatcher(Dictionary::fromFile(dirname(__DIR__, 3).'/data/dictionnaire.json'));
    });

    it('range des titres réels dans le bon thème', function (string $title, string $theme): void {
        expect($this->real->themes($title))->toHaveKey($theme);
    })->with([
        ['Les rivières à sec, les bassines pleines', 'ecologie-et-climat'],
        ['L’extrême droite européenne fait son lobbying au Parlement', 'racisme-migrations-et-extreme-droite'],
        ['Grève à la papeterie : la direction recule', 'social-et-travail'],
    ]);

    it('ignore « Non classé » et « À la une »', function (): void {
        expect($this->real->isNoise('Non classé'))->toBeTrue()->and($this->real->isNoise('À la une'))->toBeTrue();
    });

    it('ignore les rubriques qui changent à chaque numéro ou chaque jour, pas les autres', function (string $value, bool $noise): void {
        expect($this->real->isNoise($value))->toBe($noise);
    })->with([
        ['Edition du 2026-11-24', true],
        ['Numéro 23 (automne 2026)', true],
        ['La Brèche n° 16 (juin - août 2026)', true],
        ['Le Zéphyr n°24', true],
        ['170', true],
        ['07_04 - 4 ou 8 articles', true],
        ['04_10 - diaporama jusqu’à 10 articles', true],
        ['Présidentielle 2027', false],
        ['17 octobre et au-delà', false],
        ['COP31', false],
        ['Mouvement lycéen 2026', false],
        ['Gaza 2023-2025', false],
        ['A1', true], // codes d'emplacement de page d'accueil (Télé Millevaches)
        ['Une-1', true],
        ['1852,1798', true],
        ['30 novembre', true],
        ['Été 2026', true],
        ['Sans étiquette', true],
        ['1er mai', false],
        ['Mai 68', false],
    ]);

    it('ne donne pas le genre enquête aux procédures, suites et demandes d’enquête', function (string $title, bool $genre): void {
        expect($this->real->hasGenre('enquete', $title))->toBe($genre);
    })->with([
        ['Le maire ciblé par deux enquêtes', false],
        ['La justice ouvre enfin une enquête', false],
        ['Les syndicats réclament une enquête indépendante', false],
        ['La direction réagit à notre enquête', false],
        ['Répondez à l’enquête lecteurs 2026', false],
        ['Rencontre avec des journalistes d’investigation', false],
        ['Une enquête pour escroquerie visant l’élu', false],
        ['Notre enquête sur les bassines', true],
        ['Enquête : les sous-traitants du nucléaire', true],
    ]);

    it('ne donne pas le genre par une catégorie qui répond à un motif d’exclusion', function (): void {
        expect($this->real->hasGenre('enquete', 'Un titre', ['Enquête sociale']))->toBeFalse()
            ->and($this->real->hasGenre('enquete', 'Un titre', ['Commissions d’enquête']))->toBeFalse()
            ->and($this->real->hasGenre('enquete', 'Un titre', ['Enquêtes']))->toBeTrue();
    });

    it('ne range pas « article » en culture', function (): void {
        expect($this->real->themes('Un article de fond'))->not->toHaveKey('culture-et-idees');
    });
});
