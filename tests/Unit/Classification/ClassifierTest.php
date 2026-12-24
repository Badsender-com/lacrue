<?php

declare(strict_types=1);

use App\Domain\Classification\ArticleInput;
use App\Domain\Classification\Classification;
use App\Domain\Classification\Classifier;
use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Classification\PlaceMatcher;
use App\Domain\Classification\RegionDirectory;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Enums\PaywallStatus;
use App\Enums\ThemeSource;

beforeEach(function (): void {
    $root = dirname(__DIR__, 3);
    $this->classifier = new Classifier(
        new DictionaryMatcher(Dictionary::fromFile("{$root}/data/dictionnaire.json")),
        new PlaceMatcher(RegionDirectory::fromFile("{$root}/data/lieux.json")),
    );
});

function input(array $overrides = []): ArticleInput
{
    return new ArticleInput(...($overrides + [
        'title' => 'Un titre sans mot du dictionnaire',
        'url' => 'https://media.example/2026/11/21/un-titre/',
        'categories' => [],
        'mediaThemes' => ['luttes-et-mouvements'],
        'mediaRegion' => null,
        'mediaPaywall' => null,
        'format' => ContentFormat::Article,
    ]));
}

function sources(Classification $c): array
{
    return array_map(fn ($t): string => $t->theme.' / '.$t->source->value, $c->themes);
}

it('donne le thème principal du média, seul, quand rien ne range l’article (ADR 043)', function (): void {
    $result = $this->classifier->classify(input(['mediaThemes' => ['luttes-et-mouvements', 'social-et-travail']]));

    expect(sources($result))->toBe(['luttes-et-mouvements / media_default']);
});

it('donne le thème du flux avant celui du média (ADR 043)', function (): void {
    $result = $this->classifier->classify(input(['mediaThemes' => ['luttes-et-mouvements'], 'feedTheme' => 'culture-et-arts']));

    expect(sources($result))->toBe(['culture-et-arts / media_default']);
});

it('garde toujours le thème principal d’un média sur un seul sujet (ADR 043)', function (): void {
    $overrides = ['mediaThemes' => ['sante'], 'title' => 'Grève des enseignants dans les lycées', 'excerpt' => 'Les syndicats appellent à la grève.'];
    $plain = $this->classifier->classify(input($overrides));
    $single = $this->classifier->classify(input($overrides + ['singleSubject' => true]));

    expect(array_column($plain->themes, 'theme'))->not->toContain('sante')
        ->and(array_values(array_unique(array_column($single->themes, 'theme'))))->toHaveCount(2)
        ->and($single->themes[0]->theme)->toBe('sante');
});

it('fait passer un thème du titre avant un thème de l’extrait seul (ADR 043)', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Le festival de cinéma ouvre ses portes',
        'excerpt' => 'Les salariés en grève, les syndicats et la CGT réclament des salaires, une grève dure.',
    ]));

    expect($result->themes[0]->theme)->toBe('culture-et-arts');
});

it('ne range pas en International un média qui parle de son pays (ADR 043)', function (): void {
    $overrides = ['title' => 'Le Maroc vote son budget', 'excerpt' => ''];
    $elsewhere = $this->classifier->classify(input($overrides));
    $home = $this->classifier->classify(input($overrides + ['mediaCountry' => 'MA']));
    $abroad = $this->classifier->classify(input(['title' => 'Le Maroc et la Syrie', 'mediaCountry' => 'MA']));

    expect(array_column($elsewhere->themes, 'theme'))->toContain('international')
        ->and(array_column($home->themes, 'theme'))->not->toContain('international')
        ->and(array_column($abroad->themes, 'theme'))->toContain('international');
});

it('ne lit pas le nom du média comme un mot (ADR 043)', function (): void {
    $result = $this->classifier->classify(input(['title' => 'Mediacités révèle les comptes du club', 'mediaName' => 'Mediacités', 'mediaThemes' => ['economie']]));

    expect(array_column($result->themes, 'theme'))->not->toContain('medias-et-numerique');
});

it('prend le thème d’une catégorie validée, et seulement validée', function (): void {
    $result = $this->classifier->classify(input([
        'categories' => ['Climat', 'Bure', 'Une'],
        'validatedMappings' => ['climat' => 'ecologie-et-climat', 'bure' => null],
        'knownMappings' => ['climat' => true, 'bure' => true],
    ]));

    expect(sources($result))->toContain('ecologie-et-climat / category')
        ->and($result->proposedMappings)->toBe([]);
    $category = collect($result->themes)->firstWhere('source', ThemeSource::Category);
    expect($category->because)->toBe('Climat')->and($category->weight)->toBe(Classifier::WEIGHT_CATEGORY);
});

it('propose une correspondance pour une catégorie inconnue, avec la suggestion du dictionnaire', function (): void {
    $result = $this->classifier->classify(input(['categories' => ['Violences policières', 'Grenoble', 'Non classé']]));

    expect(array_map(fn ($p) => [$p->normalizedValue, $p->suggestedTheme], $result->proposedMappings))
        ->toBe([['violences policieres', 'justice-police-et-libertes'], ['grenoble', null]])
        ->and(sources($result))->not->toContain('justice-police-et-libertes / category');
});

it('ne suggère aucun thème pour une catégorie qui nomme un lieu de France, mais garde l’international d’un pays', function (): void {
    expect($this->classifier->suggestTheme('Boulogne-sur-Mer'))->toBeNull() // « mer » : écologie
        ->and($this->classifier->suggestTheme('Maroc'))->toBe('international')
        ->and($this->classifier->suggestTheme('Violences policières'))->toBe('justice-police-et-libertes');
});

it('ignore une catégorie en forme de nom d’auteur, pas une liste de lieux ni une catégorie à virgule', function (string $category, bool $proposed): void {
    expect(count($this->classifier->classify(input(['categories' => [$category]]))->proposedMappings))->toBe($proposed ? 1 : 0);
})->with([
    'Nom, Prénom' => ['Marcoux, Julie', false],
    'prénom composé' => ['McGinn, Carrie Anna', false],
    'nom composé' => ['Emmanuel, Sendy-Loo', false],
    'lieux' => ['Marseille, Lyon', true],
    'sujet' => ['Technologies, informatique et internet', true],
]);

it('ne repropose pas une catégorie déjà en attente de relecture', function (): void {
    $result = $this->classifier->classify(input(['categories' => ['Social'], 'knownMappings' => ['social' => true]]));

    expect($result->proposedMappings)->toBe([])->and(sources($result))->toBe(['luttes-et-mouvements / media_default']);
});

it('reconnaît les mots du titre et du dernier segment de l’adresse, pas ceux de ses rubriques', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Une papeterie à l’arrêt',
        'url' => 'https://ecologie.example/international/2026/greve-papeterie',
    ]));

    expect(sources($result))->toBe(['social-et-travail / keywords']);
});

it('range une rubrique de l’adresse par sa correspondance validée, jamais par les mots', function (): void {
    $article = [
        'title' => 'Un rire à contretemps',
        'url' => 'https://m.example/penser-les-luttes/un-rire-a-contretemps',
        'categories' => ['/penser-les-luttes/'],
        'mediaThemes' => ['culture-et-arts'],
    ];

    $pending = $this->classifier->classify(input($article));
    $ignored = $this->classifier->classify(input($article + ['validatedMappings' => ['penser les luttes' => null], 'knownMappings' => ['penser les luttes' => true]]));
    $validated = $this->classifier->classify(input($article + ['validatedMappings' => ['penser les luttes' => 'luttes-et-mouvements'], 'knownMappings' => ['penser les luttes' => true]]));

    expect(sources($pending))->toBe(['culture-et-arts / media_default'])
        ->and($pending->proposedMappings)->toHaveCount(1)
        ->and($pending->proposedMappings[0]->normalizedValue)->toBe('penser les luttes')
        ->and($pending->proposedMappings[0]->suggestedTheme)->toBe('luttes-et-mouvements')
        ->and(sources($ignored))->toBe(['culture-et-arts / media_default'])
        ->and(sources($validated))->toBe(['luttes-et-mouvements / category']);
});

it('lit le titre même quand une catégorie est validée (ADR 024)', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Grève à la papeterie',
        'categories' => ['Monde'],
        'validatedMappings' => ['monde' => 'international'],
        'knownMappings' => ['monde' => true],
    ]));

    expect(sources($result))->toBe(['international / category', 'social-et-travail / keywords']);
});

it('garde la catégorie du média quand les mots donnent deux autres thèmes (ADR 030)', function (): void {
    $mappings = ['fiction' => 'culture-et-arts', 'nouvelle' => 'culture-et-arts'];
    $result = $this->classifier->classify(input([
        'title' => 'Grève des enseignants pour le climat',
        'url' => 'https://m.example/a/12345',
        'categories' => ['Fiction', 'Nouvelle'],
        'validatedMappings' => $mappings,
        'knownMappings' => array_fill_keys(array_keys($mappings), true),
    ]));

    expect(sources($result)[0])->toBe('culture-et-arts / category')
        ->and(count($result->themes))->toBe(Classifier::MAX_THEMES);
});

it('garde deux thèmes au plus : d’abord ceux que donnent à la fois une catégorie et le titre, puis le titre, puis les autres catégories', function (): void {
    $mappings = ['monde' => 'international', 'climat' => 'ecologie-et-climat', 'travail' => 'social-et-travail'];
    $result = $this->classifier->classify(input([
        'title' => 'Grève des enseignants pour le climat',
        'categories' => ['Monde', 'Climat', 'Travail'],
        'validatedMappings' => $mappings,
        'knownMappings' => array_fill_keys(array_keys($mappings), true),
    ]));

    // Écologie et Social viennent des deux sources ; Éducation (titre seul) et International (catégorie seule) cèdent.
    expect(array_values(array_unique(array_map(fn ($t): string => $t->theme, $result->themes))))
        ->toBe(['ecologie-et-climat', 'social-et-travail'])
        ->and(sources($result))->toBe([
            'ecologie-et-climat / category', 'ecologie-et-climat / keywords',
            'social-et-travail / category', 'social-et-travail / keywords',
        ]);
});

it('entre deux thèmes du titre, préfère celui qui a le plus de mots reconnus', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Grève et syndicats : les enseignants face au climat',
        'url' => 'https://m.example/a/12345',
    ]));

    expect(sources($result)[0])->toBe('social-et-travail / keywords')
        ->and(count($result->themes))->toBe(Classifier::MAX_THEMES);
});

it('ne prend le thème du média que si ni catégorie ni titre ne rangent l’article', function (): void {
    $result = $this->classifier->classify(input(['title' => 'Grève à la papeterie']));

    expect(sources($result))->toBe(['social-et-travail / keywords']);
});

it('lit l’extrait avec le titre (ADR 025)', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Un rire à contretemps',
        'excerpt' => 'Les salariés de la papeterie sont en grève depuis lundi.',
    ]));

    expect(sources($result))->toBe(['social-et-travail / keywords']);
});

it('compte une racine du titre et la même dans l’extrait pour deux', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Grève : les enseignants et le climat',
        'url' => 'https://m.example/a/12345',
        'excerpt' => 'La grève continue.',
    ]));

    // Trois thèmes à une racine dans le titre ; l’extrait fait passer Social devant, puis l’alphabet départage.
    expect(sources($result))->toBe(['social-et-travail / keywords', 'ecologie-et-climat / keywords']);
});

it('ne compte qu’une fois un même thème par une même source', function (): void {
    $result = $this->classifier->classify(input(['title' => 'Grève et syndicats', 'url' => 'https://m.example/greve-syndicats']));

    expect(array_count_values(sources($result))['social-et-travail / keywords'])->toBe(1);
});

it('rattache la région d’un média local et les régions citées', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Manifestation à Rouen et à Saint-Étienne',
        'mediaRegion' => 'normandie',
    ]));

    expect($result->regions)->toEqualCanonicalizing(['normandie', 'auvergne-rhone-alpes'])
        ->and($result->regions[0])->toBe('normandie')
        ->and($this->classifier->classify(input(['title' => 'Grève à la papeterie', 'mediaRegion' => 'normandie']))->regions)->toBe(['normandie']);
});

it('ne donne pas la région du média à un article qui ne cite que d’autres régions', function (): void {
    $result = $this->classifier->classify(input([
        'title' => 'Marseille : les dockers en grève',
        'categories' => ['Région Sud Paca'],
        'mediaRegion' => 'occitanie',
    ]));

    expect($result->regions)->toBe(['provence-alpes-cote-d-azur']);
});

it('ne prend pas « des tours » pour la ville de Tours', function (): void {
    expect($this->classifier->classify(input(['title' => 'Trois tours de manège']))->regions)->toBe([])
        ->and($this->classifier->classify(input(['title' => 'Les cheminots de Tours en grève']))->regions)->toBe(['centre-val-de-loire']);
});

it('détecte une enquête par le titre, les catégories ou l’adresse', function (array $overrides, bool $expected): void {
    expect($this->classifier->classify(input($overrides))->isInvestigation)->toBe($expected);
})->with([
    'catégorie' => [['categories' => ['Enquêtes']], true],
    'adresse' => [['url' => 'https://m.example/enquete/les-marches-de-l-eau'], true],
    'titre' => [['title' => 'Enquête : les marchés de l’eau'], true],
    'rien' => [[], false],
]);

it('ne prend pas une enquête judiciaire ou citée pour une enquête du média', function (string $title): void {
    expect($this->classifier->classify(input(['title' => $title]))->isInvestigation)->toBeFalse();
})->with([
    'Le parquet ouvre une enquête pour harcèlement',
    'Un magistrat sous enquête',
    'Mort d’un ouvrier : enquête préliminaire ouverte',
    'L’enquête de police piétine à Grenoble',
    'Une enquête de l’IGPN après la manifestation',
    'Pesticides : selon une enquête de Reporterre, les contrôles reculent',
    'La commission d’enquête sur l’eau rend son rapport',
    'Les enquêteurs ont retrouvé le véhicule',
    'Le maire visé par une enquête du PNF',
    'Ouverture d’une enquête publique sur le contournement',
    'Bilal est décédé et l’enquête est à la traîne',
    'Manifeste pour la recherche-création, sur Enquête sur le double fantôme',
    'Un documentaire sur les mineurs de Lorraine',
    'La justice s’obstine à enquêter sur nos sources',
    'Le gouvernement réclame la censure de l’enquête « Egypt Papers »',
]);

it('garde l’enquête quand le média la déclare, et les reportages', function (array $overrides): void {
    expect($this->classifier->classify(input($overrides))->isInvestigation)->toBeTrue();
})->with([
    'catégorie malgré un titre judiciaire' => [['title' => 'Le parquet ouvre une enquête', 'categories' => ['Enquête']]],
    'rubrique de l’adresse malgré un titre judiciaire' => [['title' => 'Un magistrat sous enquête', 'url' => 'https://m.example/enquetes/un-magistrat-sous-enquete']],
    'enquête du média' => [['title' => 'Notre enquête sur les pesticides dans l’Aisne']],
    'reportage' => [['title' => 'Reportage : à Bure, la vie sous surveillance']],
    'enquête du média sur un sujet' => [['title' => 'Enquête sur les mégabassines du Poitou']],
]);

it('déduit le statut payant du média, puis des marqueurs', function (?PaywallStatus $status, array $categories, Paywalled $expected): void {
    expect($this->classifier->classify(input(['mediaPaywall' => $status, 'categories' => $categories]))->paywalled)->toBe($expected);
})->with([
    'payant' => [PaywallStatus::Paid, [], Paywalled::Yes],
    'gratuit, même avec un marqueur' => [PaywallStatus::Free, ['Réservé aux abonnés'], Paywalled::No],
    'mixte avec marqueur' => [PaywallStatus::Mixed, ['Réservé aux abonnés'], Paywalled::Yes],
    'mixte sans marqueur' => [PaywallStatus::Mixed, ['Social'], Paywalled::Unknown],
    'inconnu' => [null, [], Paywalled::Unknown],
]);

it('lit, pour un média mixte, le statut déclaré puis une mention de l’extrait (ADR 042)', function (array $overrides, Paywalled $expected): void {
    expect($this->classifier->classify(input(['mediaPaywall' => PaywallStatus::Mixed] + $overrides))->paywalled)->toBe($expected);
})->with([
    'déclaré réservé' => [['declaredPaywalled' => Paywalled::Yes], Paywalled::Yes],
    'déclaré libre' => [['declaredPaywalled' => Paywalled::No], Paywalled::No],
    'catégorie avant déclaration' => [['declaredPaywalled' => Paywalled::No, 'categories' => ['Réservé aux abonnés']], Paywalled::Yes],
    'mention dans l’extrait' => [['excerpt' => 'Une plongée dans les comptes de la ville. Cet article est disponible pour les abonné·es.'], Paywalled::Yes],
    'abonnés d’un réseau dans l’extrait' => [['excerpt' => 'La paysanne compte 288 000 abonnés sur Instagram.'], Paywalled::Unknown],
    'libre déclaré, même avec mention' => [['declaredPaywalled' => Paywalled::No, 'excerpt' => 'Article réservé aux abonnés'], Paywalled::No],
]);

it('ne lit pas l’accès abonnés dans le titre', function (string $title): void {
    expect($this->classifier->classify(input(['title' => $title, 'mediaPaywall' => null]))->paywalled)->toBe(Paywalled::Unknown);
})->with([
    'abonnés d’un réseau' => ['La paysanne bio aux 288 000 abonnés sur Instagram'],
    'payant' => ['Le stationnement payant arrive dans le centre-ville'],
    'premium' => ['Les marques premium du textile délocalisent'],
]);

it('déduit le format des catégories et de l’adresse, sans écraser celui du fichier joint', function (): void {
    expect($this->classifier->classify(input(['categories' => ['Podcast']]))->format)->toBe(ContentFormat::Podcast)
        ->and($this->classifier->classify(input(['url' => 'https://m.example/videos/le-debat']))->format)->toBe(ContentFormat::Video)
        ->and($this->classifier->classify(input(['format' => ContentFormat::Video, 'categories' => ['Podcast']]))->format)->toBe(ContentFormat::Video)
        ->and($this->classifier->classify(input())->format)->toBe(ContentFormat::Article);
});

it('ne prend pas un sujet pour un format : jeu vidéo, Radio France', function (array $categories, ContentFormat $expected): void {
    expect($this->classifier->classify(input(['categories' => $categories]))->format)->toBe($expected);
})->with([
    'jeux vidéo' => [['Culture', 'Jeux vidéos', 'GTA VI'], ContentFormat::Article],
    'jeu, puis vidéo' => [['Jeu', 'Vidéo', 'jeu vidéo'], ContentFormat::Article],
    'industrie du jeu vidéo' => [['industrie du jeu video'], ContentFormat::Article],
    'Radio France' => [['France Inter', 'Radio France'], ContentFormat::Article],
    'DVD recommandé' => [['Sélection', 'DVD - Vidéo'], ContentFormat::Article],
    'émission de radio des sites Mutu' => [['Sur les ondes', 'Prison'], ContentFormat::Podcast],
    'la radio du média' => [['La radio', 'climat'], ContentFormat::Podcast],
    'vidéos du média' => [['Vidéos', 'Manifestation'], ContentFormat::Video],
]);

it('lit un marqueur entre crochets dans le titre, et rien d’autre du titre', function (string $title, ContentFormat $expected): void {
    expect($this->classifier->classify(input(['title' => $title]))->format)->toBe($expected);
})->with([
    'podcast' => ['Sociologie des racismes. Entretien avec un chercheur [Podcast]', ContentFormat::Podcast],
    'vidéo en tête' => ['[Vidéo] La manifestation de samedi', ContentFormat::Video],
    'mot sans crochets' => ['Le podcast qui raconte la grève', ContentFormat::Article],
    'émissions de CO2' => ['Les émissions de CO2 repartent', ContentFormat::Article],
]);

it('ne lit pas les mots de format dans le titre de l’adresse, seulement dans ses rubriques', function (string $url, ContentFormat $expected): void {
    expect($this->classifier->classify(input(['url' => $url]))->format)->toBe($expected);
})->with([
    'émissions de CO2 dans le titre' => ['https://m.example/climat/les-emissions-de-co2-repartent', ContentFormat::Article],
    'adresse en anglais' => ['https://m.example/en/master-of-fire-travel-emissions-scoring', ContentFormat::Article],
    'vidéo dans le titre' => ['https://m.example/2026/11/la-video-qui-accuse/', ContentFormat::Article],
    'rubrique podcasts' => ['https://m.example/podcasts/mon-episode', ContentFormat::Podcast],
    'rubrique émissions : radio ou web TV, le mot ne tranche pas' => ['https://m.example/emissions/le-titre', ContentFormat::Article],
    'rubrique vidéos' => ['https://m.example/videos/le-debat', ContentFormat::Video],
]);

it('donne le même résultat pour la même entrée', function (): void {
    $input = input(['title' => 'Grève à Rennes', 'categories' => ['Climat']]);

    expect($this->classifier->classify($input))->toEqual($this->classifier->classify($input));
});

it('repère les dépêches d’agence par l’auteur ou la ligne de dépêche (ADR 040)', function (?string $author, string $excerpt, bool $expected): void {
    expect($this->classifier->classify(input(['author' => $author, 'excerpt' => $excerpt]))->isWire)->toBe($expected);
})->with([
    'AFP en auteur' => ['Agence France Presse (AFP)', '', true],
    'sigle seul' => ['AFP', '', true],
    'avec un journaliste' => ['Camille Martin, AFP', '', true],
    'Reuters' => ['Reuters', '', true],
    'ligne de dépêche' => ['Redaction', 'Madrid (AFP) – Les salariés espagnols sont appelés à la grève.', true],
    'ligne de dépêche, deux agences' => [null, 'Paris (AFP/Reuters) - Le gouvernement a annoncé…', true],
    'journaliste' => ['Frédéric Farine', 'Le tribunal a rendu son jugement.', false],
    'prénom qui commence par ap' => ['Apolline Dupont', '', false],
    'crédit photo' => [null, 'Le 7 décembre 2026 | photographie Kenzo TRIBOUILLARD / AFP En séance', false],
    'AFP citée plus loin' => [null, 'Les salariés de l’Agence France Presse étaient en grève (AFP) lundi.', false],
    'sigle sans tiret' => [null, 'Une étude (AP-HP) - suite', false],
    // Chantier 8 du relevé : « La rédaction avec AFP » est une dépêche réécrite ; une personne nommée signe son travail.
    'rédaction avec AFP' => ['La rédaction avec AFP', '', true],
    'Rédaction avec l’AFP' => ['Rédaction avec l’AFP', '', true],
    'journaliste nommé avec AFP' => ['La rédaction avec AFP,Caroline Constant', '', false],
    'personne avec l’AFP' => ["Tris Acatrinei - Avec l'AFP", '', false],
    'rédaction avec un autre média' => ['Rue89 Strasbourg avec RBS', '', false],
]);

it('ne donne pas la région du média à un article de sa rubrique « ailleurs » (ADR 032)', function (array $categories, string $url, array $expected): void {
    expect($this->classifier->classify(input(['mediaRegion' => 'grand-est', 'categories' => $categories, 'url' => $url]))->regions)->toBe($expected);
})->with([
    'À lire ailleurs' => [['À lire ailleurs', 'Répression'], 'https://m.example/article-1', []],
    'Infos globales, en capitales' => [['INFOS GLOBALES'], 'https://m.example/article-2', []],
    'rubrique dans l’adresse' => [[], 'https://m.example/infos-d-ailleurs/article-3', []],
    'garde le lieu cité' => [['Ailleurs', 'Bure'], 'https://m.example/article-4', ['grand-est']],
    'un mot dans la catégorie ne suffit pas' => [['Syndicalismes - Luttes des travailleurs'], 'https://m.example/article-5', ['grand-est']],
    'solidarités internationales' => [['Résistances et solidarités internationales'], 'https://m.example/article-6', ['grand-est']],
]);

it('situe un article dans une zone d’un autre pays seulement pour un média de ce pays (ADR 049)', function (): void {
    $title = 'Manifestation à Bruxelles, puis grève à Grenoble';

    expect($this->classifier->classify(input(['title' => $title, 'mediaCountry' => 'BE']))->subdivisions)->toEqualCanonicalizing(['BE-BRU', 'FR-38'])
        ->and($this->classifier->classify(input(['title' => $title, 'mediaCountry' => 'FR']))->subdivisions)->toBe(['FR-38'])
        ->and($this->classifier->classify(input(['title' => $title]))->subdivisions)->toBe(['FR-38'])
        ->and($this->classifier->classify(input(['title' => 'Coupes dans les écoles de Rimouski', 'mediaCountry' => 'QC']))->subdivisions)->toBe(['QC-01']);
});
