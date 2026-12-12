<?php

declare(strict_types=1);

use App\Domain\Selection\ArticleCard;
use App\Domain\Selection\EditionComposer;
use App\Domain\Selection\ReaderSettings;
use App\Enums\ContentFormat;
use App\Enums\Frequency;
use App\Enums\Paywalled;

/** Départements à privilégier dans la rubrique locale (ADR 038). */
function zoneCard(int $id, int $mediaId, array $places, ?string $mediaRegion, array $zones): ArticleCard
{
    $at = new DateTimeImmutable('2026-12-12 05:00');

    return new ArticleCard($id, $mediaId, 'FR', [], $places, ContentFormat::Article, Paywalled::No, false, false, $at, $at, $mediaRegion, $zones);
}

function regionSections(ReaderSettings $settings, array $cards): array
{
    $edition = (new EditionComposer)->compose($settings, $cards, '2026-12-12 07:00', ['sante'], [], [], null, [], new DateTimeImmutable('2026-12-12 06:00'));
    $out = [];
    foreach ($edition->sections as $section) {
        $out[$section->slug] = array_map(fn (ArticleCard $c): int => $c->mediaId, $section->items);
    }
    if ($edition->lead !== null) {
        $out['une'] = [$edition->lead->mediaId];
    }

    return $out;
}

function zoneSettings(array $regions, array $subdivisions, int $max = 2): ReaderSettings
{
    return new ReaderSettings(Frequency::Daily, ['sante'], [], $regions, [], false, false, $max, [], [], false, $subdivisions);
}

beforeEach(function (): void {
    $ara = 'auvergne-rhone-alpes';
    // Cinq médias locaux de la région : deux couvrent l'Isère, trois d'autres départements.
    $this->cards = [
        zoneCard(1, 1, [$ara], $ara, ['FR-69']),
        zoneCard(2, 2, [$ara], $ara, ['FR-38', 'FR-26']),
        zoneCard(3, 3, [$ara], $ara, ['FR-63']),
        zoneCard(4, 4, [$ara], $ara, ['FR-38']),
        zoneCard(5, 5, [$ara], $ara, ['FR-42']),
    ];
});

it('fait passer d’abord les médias des départements choisis', function (): void {
    $sections = regionSections(zoneSettings(['auvergne-rhone-alpes'], ['auvergne-rhone-alpes' => ['FR-38']]), $this->cards);

    expect(array_merge(...array_values($sections)))->toEqualCanonicalizing([2, 4]);
});

it('complète la rubrique avec le reste de la région', function (): void {
    $sections = regionSections(zoneSettings(['auvergne-rhone-alpes'], ['auvergne-rhone-alpes' => ['FR-38']], 4), $this->cards);
    $picked = array_merge(...array_values($sections));

    expect($picked)->toHaveCount(4)->toContain(2)->toContain(4);
});

it('ne change rien sans département choisi', function (): void {
    $without = regionSections(zoneSettings(['auvergne-rhone-alpes'], []), $this->cards);

    expect(array_merge(...array_values($without)))->toHaveCount(2);
});

it('reprend un média rangé dans une autre région dont une zone est un département choisi', function (): void {
    // Pyrénées Magazine : rangé en Occitanie, il couvre aussi les Pyrénées-Atlantiques.
    $cards = [
        zoneCard(10, 10, ['occitanie'], 'occitanie', ['FR-65', 'FR-64']),
        zoneCard(11, 11, ['nouvelle-aquitaine'], 'nouvelle-aquitaine', ['FR-33']),
    ];
    $sections = regionSections(zoneSettings(['nouvelle-aquitaine'], ['nouvelle-aquitaine' => ['FR-64']]), $cards);

    expect(array_merge(...array_values($sections)))->toEqualCanonicalizing([10, 11]);
});

it('ne reprend pas ce média sans le département choisi', function (): void {
    $cards = [
        zoneCard(10, 10, ['occitanie'], 'occitanie', ['FR-65', 'FR-64']),
        zoneCard(11, 11, ['nouvelle-aquitaine'], 'nouvelle-aquitaine', ['FR-33']),
    ];

    expect(array_merge(...array_values(regionSections(zoneSettings(['nouvelle-aquitaine'], []), $cards))))->toBe([11]);
});

it('fait passer d’abord l’article d’un média national qui cite un département choisi', function (): void {
    $at = new DateTimeImmutable('2026-12-12 05:00');
    $ara = 'auvergne-rhone-alpes';
    $cards = [
        zoneCard(1, 1, [$ara], $ara, ['FR-69']),
        zoneCard(3, 3, [$ara], $ara, ['FR-63']),
        new ArticleCard(9, 9, 'FR', [], [$ara], ContentFormat::Article, Paywalled::No, false, false, $at, $at, null, [], ['FR-38']),
    ];
    $picked = array_merge(...array_values(regionSections(zoneSettings([$ara], [$ara => ['FR-38']], 1), $cards)));

    expect($picked)->toBe([9]);
});
