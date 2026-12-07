<?php

declare(strict_types=1);

use App\Domain\Classification\RegionDirectory;

beforeEach(function (): void {
    $this->regions = RegionDirectory::fromFile(dirname(__DIR__, 3).'/data/lieux.json');
});

it('rattache villes et territoires du relevé à leur région', function (string $place, string $region): void {
    expect($this->regions->regionFor($place))->toBe($region);
})->with([
    ['Grenoble', 'auvergne-rhone-alpes'],
    ['Saint-Étienne', 'auvergne-rhone-alpes'],
    ['Île-de-France', 'ile-de-france'],
    ['ile de france', 'ile-de-france'],
    ['Alsace', 'grand-est'],
    ['Alpes du Sud', 'provence-alpes-cote-d-azur'],
    ['PACA', 'provence-alpes-cote-d-azur'],
    ['Région Sud', 'provence-alpes-cote-d-azur'],
]);

it('connaît les 18 régions, 6 pays, et ne devine pas un lieu inconnu', function (): void {
    expect($this->regions->labels())->toHaveCount(18)
        ->and($this->regions->countryLabels())->toBe(['BE' => 'Belgique', 'CH' => 'Suisse', 'QC' => 'Québec', 'TN' => 'Tunisie', 'MA' => 'Maroc', 'DZ' => 'Algérie'])
        ->and($this->regions->countryFor('Bruxelles'))->toBe('BE')
        ->and($this->regions->regionFor('Atlantide'))->toBeNull();
});
