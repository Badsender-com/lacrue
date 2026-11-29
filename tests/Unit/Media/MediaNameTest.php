<?php

declare(strict_types=1);

use App\Domain\Media\MediaName;

it('écrit « de » devant le nom, avec élision et contraction', function (string $name, string $expected): void {
    expect(MediaName::of($name))->toBe($expected);
})->with([
    ['Acrimed', 'd’Acrimed'],
    ['axelle', 'd’axelle'],
    ['Équinoxe', 'd’Équinoxe'],
    ['Orient XXI', 'd’Orient XXI'],
    ['Mediapart', 'de Mediapart'],
    ['Hors-Série', 'de Hors-Série'],
    ['Le Média', 'du Média'],
    ['Le Monde diplomatique', 'du Monde diplomatique'],
    ['Les Jours', 'des Jours'],
    ['Les 3 Ours', 'des 3 Ours'],
    ['La Brèche', 'de La Brèche'],
    ["L'Humanité", "de L'Humanité"],
    ['Lemonde', 'de Lemonde'],
    ['Lesbos info', 'de Lesbos info'],
    ['À bâbord !', 'd’À bâbord !'],
]);

it('écrit « à » devant le nom, avec contraction', function (string $name, string $expected): void {
    expect(MediaName::to($name))->toBe($expected);
})->with([
    ['Acrimed', 'à Acrimed'],
    ['Le Média', 'au Média'],
    ['Les Jours', 'aux Jours'],
    ['La Brèche', 'à La Brèche'],
    ["L'Humanité", "à L'Humanité"],
    ['À bâbord !', 'au média À bâbord !'],
    ['Au Poste', 'au média Au Poste'],
    ['Aurore', 'à Aurore'],
]);
