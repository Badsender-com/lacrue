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

it('ne prend pas une personne pour un lieu', function (string $text, array $expected): void {
    expect($this->places->regions($text))->toBe($expected)
        ->and($this->places->subdivisions($text))->toBe([]);
})->with([
    'Aude Lancelin' => ['« Extrême droite » avec Laurent Joly et Aude Lancelin', []],
    'Lucas Digne' => ['Lucas Digne signe à Aston Villa', []],
]);

it('reconnaît encore l’Aude et Digne quand ce sont des lieux', function (): void {
    expect($this->places->regions('Inondations dans l’Aude'))->toBe(['occitanie'])
        ->and($this->places->regions('Manifestation à Digne'))->toBe(['provence-alpes-cote-d-azur']);
});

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
