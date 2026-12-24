<?php

declare(strict_types=1);

use App\Domain\Media\Subdivisions;
use App\Domain\Selection\ArticleCard;
use App\Domain\Selection\DiscoverOption;
use App\Domain\Selection\EditionComposer;
use App\Domain\Selection\ReaderSettings;
use App\Enums\ContentFormat;
use App\Enums\Frequency;
use App\Enums\Paywalled;
use Tests\TestCase;

/** Zones locales de tous les pays au même niveau (ADR 048). */
uses(TestCase::class);

function areaCard(int $id, int $mediaId, string $country, ?string $region = null, array $zones = [], array $localZones = [], array $themes = ['sante']): ArticleCard
{
    $at = new DateTimeImmutable('2026-12-24 05:00');

    return new ArticleCard($id, $mediaId, $country, $themes, $region === null ? [] : [$region], ContentFormat::Article, Paywalled::No, false, false, $at, $at, $region, $zones, [], $localZones);
}

function areaSettings(array $regions = [], array $subdivisions = [], array $countries = [], bool $other = false): ReaderSettings
{
    return new ReaderSettings(Frequency::Daily, ['sante'], $countries, $regions, [], false, false, 20, [], [], $other, $subdivisions);
}

/** @return array<string, list<int>> rubrique => médias */
function areaSections(ReaderSettings $settings, array $cards, array $discover = []): array
{
    $edition = (new EditionComposer)->compose($settings, $cards, '2026-12-24 07:00', ['sante'], [], $discover, null, [], new DateTimeImmutable('2026-12-24 06:00'));
    $out = [];
    foreach ($edition->sections as $section) {
        $out[$section->slug] = array_map(static fn (ArticleCard $c): int => $c->mediaId, $section->items);
    }
    $out['decouvrir'] = $edition->discoverMediaId === null ? [] : [$edition->discoverMediaId];

    return $out;
}

beforeEach(function (): void {
    // Média 1 national français, média 2 national belge, média 3 local à Bruxelles (sans région),
    // média 4 local en Bretagne, média 5 français sur plusieurs régions (zones, sans région : national).
    $this->cards = [
        areaCard(10, 1, 'FR'),
        areaCard(20, 2, 'BE'),
        areaCard(30, 3, 'BE', null, ['BE-BRU'], ['BE-BRU']),
        areaCard(40, 4, 'FR', 'bretagne', ['FR-29'], []),
        areaCard(50, 5, 'FR', null, ['FR-59', 'FR-69'], []),
    ];
});

it('réserve un média local de Belgique aux lecteurs de sa zone, comme un média local français', function (): void {
    $all = array_merge(...array_values(areaSections(areaSettings(), $this->cards)));

    expect($all)->toEqualCanonicalizing([1, 2, 5]);
});

it('donne une rubrique locale à une zone choisie hors de France', function (): void {
    // Un article sans thème du lecteur n'a sa place que dans la rubrique locale.
    $cards = [...$this->cards, areaCard(31, 6, 'BE', null, ['BE-BRU'], ['BE-BRU'], [])];
    $sections = areaSections(areaSettings(['BE-BRU'], ['BE-BRU' => ['BE-BRU']]), $cards);

    expect($sections['BE-BRU'] ?? [])->toBe([6])
        ->and($sections['sante'])->toEqualCanonicalizing([1, 2, 3, 5]);
});

it('reprend les médias locaux de toutes les zones quand le lecteur le demande', function (): void {
    $all = array_merge(...array_values(areaSections(areaSettings(other: true), $this->cards)));

    expect($all)->toEqualCanonicalizing([1, 2, 3, 4, 5]);
});

it('garde les médias locaux des zones choisies quel que soit le choix des pays', function (): void {
    // Pays : France seulement, et la zone de Bruxelles : le média belge national reste écarté.
    $all = array_merge(...array_values(areaSections(areaSettings(['BE-BRU', 'bretagne'], ['BE-BRU' => ['BE-BRU']], ['FR']), $this->cards)));

    expect($all)->toEqualCanonicalizing([1, 3, 4, 5]);
});

it('ne fait découvrir un média local hors de France qu’aux lecteurs de sa zone', function (): void {
    $discover = [new DiscoverOption(7, ['sante'], null, ['BE-BRU'])];

    expect(areaSections(areaSettings(), [], $discover)['decouvrir'] ?? [])->toBe([])
        ->and(areaSections(areaSettings(), [areaCard(10, 1, 'FR')], $discover)['decouvrir'])->toBe([])
        ->and(areaSections(areaSettings(['BE-BRU'], ['BE-BRU' => ['BE-BRU']]), [areaCard(10, 1, 'FR')], $discover)['decouvrir'])->toBe([7]);
});

it('range les zones proposées par pays, au niveau de chaque pays', function (): void {
    $areas = app(Subdivisions::class)->areasByCountry();

    expect(array_keys($areas))->toContain('FR', 'BE', 'CH', 'QC')
        ->and($areas['FR']['auvergne-rhone-alpes']['children'])->toHaveKey('FR-38')
        ->and($areas['BE']['BE-BRU']['children'])->toBe([])
        ->and($areas['CH'])->toHaveKey('CH-GE')
        ->and($areas['QC'])->toHaveKey('QC-01');
});

it('traduit les choix du lecteur en rubriques locales', function (): void {
    [$areas, $near] = app(Subdivisions::class)->readerAreas(['FR-38', 'FR-29', 'BE-BRU', 'CH-GE', 'XX-99'], ['auvergne-rhone-alpes']);

    // FR-29 : sa région (Bretagne) n'est pas cochée, il est oublié ; XX-99 est inconnu.
    expect($areas)->toBe(['auvergne-rhone-alpes', 'BE-BRU', 'CH-GE'])
        ->and($near)->toBe(['auvergne-rhone-alpes' => ['FR-38'], 'BE-BRU' => ['BE-BRU'], 'CH-GE' => ['CH-GE']]);
});

it('reconnaît les zones qui sont des zones locales par elles-mêmes', function (): void {
    expect(app(Subdivisions::class)->localZones(['FR-38', 'BE-BRU', 'QC-01', 'XX-99']))->toBe(['BE-BRU', 'QC-01']);
});
