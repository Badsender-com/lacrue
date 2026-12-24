<?php

declare(strict_types=1);

use App\Domain\Classification\PlaceMatcher;
use App\Domain\Classification\RegionDirectory;

beforeEach(function (): void {
    $this->directory = RegionDirectory::fromFile(dirname(__DIR__, 3).'/data/lieux.json');
    $this->places = new PlaceMatcher($this->directory);
});

it('rattache « Grenoble », « Isère » et « Auvergne-Rhône-Alpes » à la même région', function (): void {
    expect($this->directory->regionFor('Grenoble'))->toBe('auvergne-rhone-alpes')
        ->and($this->directory->regionFor('Isère'))->toBe('auvergne-rhone-alpes')
        ->and($this->directory->regionFor('Auvergne-Rhône-Alpes'))->toBe('auvergne-rhone-alpes')
        ->and($this->places->regions('Grenoble'))->toBe(['auvergne-rhone-alpes'])
        ->and($this->places->regions('En Isère, la grève continue'))->toBe(['auvergne-rhone-alpes'])
        ->and($this->places->regions('Auvergne-Rhône-Alpes : le budget culture coupé'))->toBe(['auvergne-rhone-alpes']);
});

it('connaît les 101 départements et leurs préfectures', function (): void {
    $data = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/data/lieux.json'), true);
    $departments = collect($data['regions'])->flatMap(fn (array $r) => $r['departements']);

    expect($departments)->toHaveCount(101)
        ->and($departments->pluck('code')->unique())->toHaveCount(101);
});

it('reconnaît départements, préfectures, villes et territoires', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toEqualCanonicalizing($expected);
})->with([
    ['Mobilisation à Saint-Nazaire', ['pays-de-la-loire']],
    ['Les paysans du Finistère', ['bretagne']],
    ['Rassemblement devant la préfecture de Bobigny', ['ile-de-france']],
    ['Méga-bassines : retour à Sainte-Soline', ['nouvelle-aquitaine']],
    ['Sur le plateau de Millevaches', ['nouvelle-aquitaine']],
    ['Marseille et Lille face au même problème', ['provence-alpes-cote-d-azur', 'hauts-de-france']],
    ['Les Corses de Bastia', ['corse']],
    ['Grève à Fort-de-France', ['martinique']],
]);

it('donne la priorité au nom le plus long', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toEqualCanonicalizing($expected);
})->with([
    'Pays de la Loire n’est pas la Loire' => ['Le Pays de la Loire coupe ses subventions', ['pays-de-la-loire']],
    'Loire-Atlantique non plus' => ['En Loire-Atlantique', ['pays-de-la-loire']],
    'Bouches-du-Rhône n’est pas le Rhône' => ['Dans les Bouches-du-Rhône', ['provence-alpes-cote-d-azur']],
    'Seine-et-Marne n’est pas la Marne' => ['Un entrepôt en Seine-et-Marne', ['ile-de-france']],
    'Lot-et-Garonne n’est pas le Lot' => ['Les agriculteurs du Lot-et-Garonne', ['nouvelle-aquitaine']],
    'Saint-Étienne, dans la Loire' => ['Saint-Étienne et la Loire', ['auvergne-rhone-alpes']],
]);

it('exige la majuscule pour les lieux qui sont aussi des mots courants', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected);
})->with([
    ['Trois tours de manège', []],
    ['Les cheminots de Tours', ['centre-val-de-loire']],
    ['Retrousser ses manches, la manche gagnée', []],
    ['Les pêcheurs de la Manche', ['normandie']],
    ['Un lot de consolation', []],
    ['Le drapeau en berne', []],
]);

it('neutralise les expressions où un nom de département n’est pas un lieu', function (string $text): void {
    expect($this->places->regions($text))->toBe([]);
})->with([
    ['Relations Nord-Sud'],
    ['Les missiles de la Corée du Nord'],
    ['Pétrole en mer du Nord'],
    ['Un projet de loi pour le fleuve Loire'],
    ['La Grande-Bretagne quitte l’accord'],
    ['Le passage de la Manche reste mortel'],
    ['Il ne faut pas perdre le Nord'],
    ['L’Accord de Paris a dix ans'],
    ['Grève à la gare de Lyon'],
    ['Un plat très corsé'],
]);

it('reconnaît les lieux ajoutés après la revue des médias', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toEqualCanonicalizing($expected);
})->with([
    ['Manifestation à Vire', ['normandie']],
    ['Le centre pénitentiaire de Condé-sur-Sarthe', ['normandie']],
    ['Tribune depuis le Pays Basque Nord', ['nouvelle-aquitaine']],
    ['#nouvelleaquitaine', ['nouvelle-aquitaine']],
    ['Un projet à Noisy-le-Sec', ['ile-de-france']],
]);

it('reconnaît encore le Nord quand c’est le département', function (): void {
    expect($this->places->regions('Fermeture d’usine dans le Nord'))->toBe(['hauts-de-france']);
});

it('ne prend pas pour le Nord un lieu étranger ou une direction', function (string $text): void {
    expect($this->places->regions($text))->toBe([]);
})->with([
    ['Combats au Nord-Kivu, l’armée recule'],
    ['Goma, capitale du Nord‑Kivu'], // trait d'union insécable
    ['Réfugiés du Sud-Kivu'],
    ['Élections en Caroline du Nord'],
    ['Inondations en Rhénanie-du-Nord-Westphalie'],
    ['La Rhénanie-du-Nord vote'],
    ['La Macédoine du Nord candidate à l’Union'],
    ['Les missiles de la Corée du Nord'],
    ['Le vent du Nord-Ouest'],
]);

it('reconnaît le Nord-Pas-de-Calais, et le Nord à côté d’un lieu étranger composé', function (): void {
    expect($this->places->regions('Les mines du Nord-Pas-de-Calais'))->toBe(['hauts-de-france'])
        ->and($this->places->regions('Du Nord au Nord-Kivu, une même solidarité'))->toBe(['hauts-de-france'])
        ->and($this->places->regions('Grève dans le Nord - Pas de répit'))->toBe(['hauts-de-france'])
        ->and($this->places->regions('Les usines du Nord-Isère'))->toBe(['auvergne-rhone-alpes']);
});

it('ne reconnaît pas les noms trop ambigus seuls', function (): void {
    expect($this->places->regions('Un sommet à Vienne'))->toBe([])
        ->and($this->places->regions('Le stade de Saint-Denis'))->toBe([])
        ->and($this->places->regions('Limoges, en Haute-Vienne'))->toBe(['nouvelle-aquitaine'])
        ->and($this->places->regions('Violences policières en Seine-Saint-Denis'))->toBe(['ile-de-france']);
});

it('reconnaît les pays proposés au lecteur', function (string $text, array $expected): void {
    expect($this->places->countries($text))->toEqualCanonicalizing($expected);
})->with([
    ['Manifestation à Bruxelles', ['BE']],
    ['Genève et Lausanne', ['CH']],
    ['Grève étudiante à Montréal', ['QC']],
    ['Tunis, Casablanca, Alger', ['TN', 'MA', 'DZ']],
    ['La Suisse et la Belgique', ['CH', 'BE']],
    ['Le drapeau en berne à Paris', []],
]);

it('ne prend pas une réunion pour La Réunion', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected);
})->with([
    'réunion d’un collectif' => ['Réunion du collectif Stop DataOne à Grenoble', ['auvergne-rhone-alpes']],
    'réunion publique' => ['Une réunion publique sur le logement', []],
    'réunion d’information' => ['Réunion d’information des parents d’élèves', []],
    'l’île' => ['Cyclone : alerte rouge à La Réunion', ['la-reunion']],
    'l’île, sans article' => ['Grève générale en Guadeloupe et à la Réunion', ['la-reunion', 'guadeloupe']],
    'la réunion, sans majuscule' => ['La réunion de bureau a été reportée', []],
    'réunion en début de titre' => ['Réunion ouverte du Comité de Soutien à la Palestine 31', []],
    'réunion suivie d’un adjectif' => ['Réunion antispéciste mardi soir', []],
    'l’île, avec l’article en minuscule' => ['Cyclone : la Réunion en alerte rouge', ['la-reunion']],
    'l’île, son nom long' => ['Sur l’île de La Réunion, la grève continue', ['la-reunion']],
]);

it('ne donne pas de département à une réunion', function (): void {
    expect($this->places->subdivisions('La réunion de bureau a été reportée'))->toBe([])
        ->and($this->places->subdivisions('Grève des enseignants à La Réunion'))->toBe(['FR-974']);
});

it('exige la majuscule du mot courant dans un nom composé', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected);
})->with([
    'Loir-et-Cher' => ['Une usine ferme dans le Loir-et-Cher', ['centre-val-de-loire']],
    'Lot-et-Garonne' => ['Les agriculteurs du Lot-et-Garonne', ['nouvelle-aquitaine']],
    'Notre-Dame-des-Landes' => ['Dix ans après Notre-Dame-des-Landes', ['pays-de-la-loire']],
]);

it('ne prend pas une personne pour un lieu, sans liste de personnes', function (string $text): void {
    expect($this->places->regions($text))->toBe([])
        ->and($this->places->subdivisions($text))->toBe([]);
})->with([
    'prénom puis nom' => ['« Extrême droite » avec Laurent Joly et Aude Lancelin'],
    'une autre Aude' => ['Revenu universel, une fausse bonne idée ? avec Aude Vidal'],
    'après une élision' => ['Le dernier livre d’Aude Lejeune'],
    'nom de famille' => ['Lucas Digne signe à Aston Villa'],
    'Nancy' => ['Un « Féminisme pour les 99 % », rencontre avec Nancy Fraser'],
    'Rochefort' => ['Histoire des féminismes, avec Florence Rochefort'],
    'Guéret' => ['Autour de « Les pires » de Lise Akoka et Romane Guéret'],
    'Bourges' => ['Le spectacle « OVTR » de Gaëlle Bourges'],
    'Laval' => ['Le procès de Pierre Laval, en 1945'],
    'adresse à une personne' => ['Cher Teddy Riner – Boxing Day #102'],
]);

it('reconnaît encore ces noms quand ce sont des lieux', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected);
})->with([
    'après une élision' => ['Inondations dans l’Aude', ['occitanie']],
    'après une préposition' => ['Manifestation à Digne', ['provence-alpes-cote-d-azur']],
    'préposition, puis un mot à majuscule' => ['Grève des bus à Nancy Métropole', ['grand-est']],
    'préposition en tête de titre' => ['À Laval Agglo, le budget voté', ['pays-de-la-loire']],
    'en tête, suivi de deux-points' => ['Nancy : la grève continue', ['grand-est']],
    'à côté d’un autre lieu' => ['Nancy Metz : la ligne fermée', ['grand-est']],
    'seul dans une catégorie' => ['Bourges', ['centre-val-de-loire']],
    'mot suivant en minuscule' => ['Bourges accueille le festival', ['centre-val-de-loire']],
    'nom composé' => ['Une usine ferme dans le Loir-et-Cher', ['centre-val-de-loire']],
]);

it('exige la majuscule pour digne et champagne', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected);
})->with([
    'adjectif' => ['Pour une fin de vie digne, avec Jean-Luc Romero', []],
    'expression' => ['Un complot digne du KGB', []],
    'boisson' => ['Les cadeaux non déclarés : montres de luxe et champagne', []],
    'image' => ['La « courbe champagne » des émissions de CO₂', []],
    'la région' => ['Les vendanges en Champagne', ['grand-est']],
]);

it('reconnaît les départements cités, par leur nom ou leur préfecture (ADR 038)', function (string $text, array $expected): void {
    expect($this->places->subdivisions($text))->toEqualCanonicalizing($expected);
})->with([
    ['Grève à Grenoble', ['FR-38']],
    ['En Isère et dans la Drôme', ['FR-38', 'FR-26']],
    ['Les paysans du Finistère', ['FR-29']],
    ['Rassemblement devant la préfecture de Bobigny', ['FR-93']],
    ['Pays de la Loire : le budget voté', []],
    ['Marseille et Lille', ['FR-13', 'FR-59']],
    ['Méga-bassines : retour à Sainte-Soline', []],
    ['Le conflit au Nord-Kivu', []],
    ['Une réunion des tours de garde', []],
]);

it('reconnaît les habitants des outre-mer et l’Entre-deux-Mers', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected);
})->with([
    'Guyanais' => ['Affaire de cocaïne des Guyanais de Poitiers', ['nouvelle-aquitaine', 'guyane']],
    'Martiniquaise' => ['Une artiste martiniquaise exposée', ['martinique']],
    'Guadeloupéens' => ['Les Guadeloupéens privés d’eau', ['guadeloupe']],
    'Réunionnaises' => ['Trois Réunionnaises au départ', ['la-reunion']],
    'Mahorais' => ['Les Mahorais dans la rue', ['mayotte']],
    'Entre-deux-Mers' => ['L’olive est-elle l’avenir de l’Entre-deux-Mers ?', ['nouvelle-aquitaine']],
]);

describe('zones des autres pays (ADR 049)', function (): void {
    it('reconnaît provinces, cantons et régions du Québec, par leur nom ou leurs villes', function (string $text, array $expected): void {
        expect($this->places->subdivisions($text))->toEqualCanonicalizing($expected);
    })->with([
        'commune de Bruxelles' => ['Un squat expulsé à Schaerbeek', ['BE-BRU']],
        'Bruxelles' => ['Manifestation à Bruxelles contre l’austérité', ['BE-BRU']],
        'province' => ['Fermeture d’usine dans le Brabant wallon', ['BE-WBR']],
        'nom long avant le court' => ['Les étudiants de Louvain-la-Neuve en grève', ['BE-WBR']],
        'ville wallonne' => ['Charleroi : la gare rénovée', ['BE-WHT']],
        'canton' => ['Votation dans le canton de Vaud', ['CH-VD']],
        'ville suisse' => ['Grève du climat à Lausanne et à Genève', ['CH-VD', 'CH-GE']],
        'canton du Jura' => ['Le canton du Jura vote', ['CH-JU']],
        'région du Québec' => ['Les forêts de l’Abitibi-Témiscamingue', ['QC-08']],
        'ville du Québec' => ['Une grève à Rimouski', ['QC-01']],
        'Gaspésie' => ['Pêcheurs de Gaspésie', ['QC-11']],
    ]);

    it('laisse les noms français et les mots courants', function (string $text, array $expected): void {
        expect($this->places->subdivisions($text))->toEqualCanonicalizing($expected);
    })->with([
        'Laval, préfecture de la Mayenne' => ['Grève à Laval', ['FR-53']],
        'Jura français' => ['Neige dans le Jura', ['FR-39']],
        'la plante' => ['Semer de la lucerne et du trèfle', []],
        'la capitale de la France' => ['Paris, capitale nationale de la mode', ['FR-75']],
        'le nord du Québec en minuscules' => ['Voyage dans le nord du Québec', []],
        'la côte nord de la Bretagne' => ['Algues vertes sur la côte nord', []],
        'le jardin parisien' => ['Une manifestation au jardin du Luxembourg', []],
        'Fribourg-en-Brisgau' => ['Un quartier écologique à Fribourg-en-Brisgau', []],
    ]);

    it('ne rattache aucune zone étrangère à une région française', function (): void {
        expect($this->places->regions('Manifestation à Schaerbeek, Lausanne et Rimouski'))->toBe([]);
    });

    it('ne donne à aucun nom deux zones de pays différents', function (): void {
        $data = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/data/lieux.json'), true);
        foreach ($data['subdivisions'] as $country) {
            foreach ($country['items'] as $item) {
                foreach ($item['villes'] ?? [] as $name) {
                    expect($this->directory->regionFor($name))->toBeNull("« {$name} » est aussi un lieu français");
                }
            }
        }
    });
});
