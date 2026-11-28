<?php

declare(strict_types=1);

use App\Domain\Selection\ArticleCard;
use App\Domain\Selection\DiscoverOption;
use App\Domain\Selection\EditionComposer;
use App\Domain\Selection\ReaderSettings;
use App\Enums\ContentFormat;
use App\Enums\Frequency;
use App\Enums\Paywalled;

/** Préférence « médias locaux d'autres régions » (chantier du 23 novembre 2026). */
function localCard(int $id, int $mediaId, ?string $region): ArticleCard
{
    return new ArticleCard($id, $mediaId, 'FR', ['sante'], [], ContentFormat::Article, Paywalled::No, false, false, new DateTimeImmutable('2026-11-23 05:00'), new DateTimeImmutable('2026-11-23 05:00'), $region);
}

function composeFor(ReaderSettings $settings, array $cards): array
{
    $edition = (new EditionComposer)->compose($settings, $cards, '2026-11-23 07:00', ['sante'], [], [], null, [], new DateTimeImmutable('2026-11-23 06:00'));

    return array_merge(...array_map(fn ($s) => array_map(fn ($i) => $i->mediaId ?? $i->id, $s->items), $edition->sections));
}

beforeEach(function (): void {
    // Média 1 national, média 2 local en Bretagne, média 3 local en Occitanie.
    $this->cards = [localCard(10, 1, null), localCard(20, 2, 'bretagne'), localCard(30, 3, 'occitanie')];
    $this->settings = fn (array $regions = [], bool $other = false, array $priority = []): ReaderSettings => new ReaderSettings(Frequency::Daily, ['sante'], [], $regions, [], false, false, 20, $priority, [], $other);
});

it('ne reprend que les médias locaux des régions choisies, par défaut', function (): void {
    expect(composeFor(($this->settings)(), $this->cards))->toEqualCanonicalizing([1])
        ->and(composeFor(($this->settings)(['bretagne']), $this->cards))->toEqualCanonicalizing([1, 2]);
});

it('reprend tous les médias locaux quand le lecteur le demande', function (): void {
    expect(composeFor(($this->settings)([], true), $this->cards))->toEqualCanonicalizing([1, 2, 3]);
});

it('reprend un média local d’ailleurs que le lecteur suit en priorité', function (): void {
    expect(composeFor(($this->settings)([], false, [3]), $this->cards))->toEqualCanonicalizing([1, 3]);
});

it('ne propose pas à découvrir un média local d’une autre région', function (): void {
    $settings = ($this->settings)();
    $edition = (new EditionComposer)->compose($settings, [localCard(10, 1, null)], '2026-11-23 07:00', ['sante'], [], [
        new DiscoverOption(3, ['sante'], 'occitanie'),
    ], null, [], new DateTimeImmutable('2026-11-23 06:00'));

    expect($edition->discoverMediaId)->toBeNull();
});
