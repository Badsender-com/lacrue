<?php

declare(strict_types=1);

use App\Domain\Selection\MediaExposures;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->a = Media::create(['slug' => 'a', 'name' => 'A', 'website_url' => 'https://a.example']);
    $this->b = Media::create(['slug' => 'b', 'name' => 'B', 'website_url' => 'https://b.example']);
    $this->exposures = new MediaExposures;
});

it('donne la dernière exposition de chaque média dans une rubrique, avant l’édition en cours', function (): void {
    $this->exposures->record('sante', '2026-11-18', [$this->a->id]);
    $this->exposures->record('sante', '2026-11-20', [$this->a->id, $this->b->id]);
    $this->exposures->record('economie', '2026-11-20', [$this->b->id]);
    $this->exposures->record('sante', '2026-11-21', [$this->b->id]); // même jour : ne compte pas

    expect($this->exposures->lastBefore('sante', '2026-11-21'))->toBe([$this->a->id => '2026-11-20', $this->b->id => '2026-11-20'])
        ->and($this->exposures->lastBefore('sante', '2026-11-19'))->toBe([$this->a->id => '2026-11-18']);
});

it('n’enregistre qu’une fois un média par rubrique et par jour', function (): void {
    $this->exposures->record('sante', '2026-11-21', [$this->a->id, $this->a->id]);
    $this->exposures->record('sante', '2026-11-21', [$this->a->id]);

    expect(DB::table('media_exposures')->count())->toBe(1);
});

it('garde la même rotation pour tous les abonnés d’une même édition', function (): void {
    $before = $this->exposures->lastBefore('sante', '2026-11-21');
    $this->exposures->record('sante', '2026-11-21', [$this->a->id]); // le premier abonné est composé

    expect($this->exposures->lastBefore('sante', '2026-11-21'))->toBe($before);
});
