<?php

declare(strict_types=1);

use App\Enums\MappingStatus;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('charge médias et correspondances proposées avec migrate --seed', function (): void {
    $this->seed();

    $basta = CategoryMapping::query()->where('status', MappingStatus::Rejected)->first();

    expect(Media::count())->toBe(201) // 182 avec un flux, 19 sans flux
        ->and(Media::doesntHave('feeds')->count())->toBe(19)
        ->and(CategoryMapping::count())->toBe(4018)
        ->and(CategoryMapping::where('status', MappingStatus::Rejected)->count())->toBe(180)
        ->and(CategoryMapping::where('status', MappingStatus::Validated)->count())->toBe(0)
        ->and($basta?->theme)->toBeNull();
});

it('rattache une suggestion à son thème et regroupe les valeurs équivalentes', function (): void {
    $this->seed();

    $societe = CategoryMapping::query()
        ->whereHas('media', fn ($q) => $q->where('name', "L'Humanité"))
        ->where('normalized_value', 'societe')->sole();

    expect($societe->theme)->toBe('social-et-travail')
        ->and($societe->status)->toBe(MappingStatus::Proposed)
        ->and(CategoryMapping::query()->selectRaw('media_id, normalized_value, count(*) n')
            ->groupBy('media_id', 'normalized_value')->havingRaw('count(*) > 1')->count())->toBe(0);
});

it('ne modifie pas une correspondance déjà relue en relançant le seed', function (): void {
    $this->seed();
    $mapping = CategoryMapping::where('status', MappingStatus::Proposed)->whereNotNull('theme')->firstOrFail();
    $mapping->update(['status' => MappingStatus::Validated, 'theme' => 'sante', 'validated_by' => 'équipe']);

    $this->seed();

    expect($mapping->refresh()->theme)->toBe('sante')
        ->and($mapping->status)->toBe(MappingStatus::Validated)
        ->and(CategoryMapping::count())->toBe(4018);
});
