<?php

declare(strict_types=1);

use App\Domain\Media\FollowUp;
use App\Enums\FollowStatus;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('importe les médias sans flux, à suivre, avec leur infolettre', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias-sans-flux.csv')])->assertSuccessful();

    $climax = Media::where('slug', 'climax')->sole();
    expect(Media::count())->toBe(19)
        ->and(Media::has('feeds')->count())->toBe(0)
        ->and($climax->follow_status)->toBe(FollowStatus::ToFollow)
        ->and($climax->follow_reason)->toBe('feed.missing')
        ->and($climax->has_newsletter)->toBeTrue()
        ->and($climax->newsletter_url)->toBe('https://climaxfanzine.fr/newsletter');
});

it('reprend l’adresse d’inscription aux infolettres du relevé', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')])->assertSuccessful();

    expect(Media::where('slug', 'basta')->value('newsletter_url'))->toBe('https://basta.media/inscription-newsletter')
        ->and(Media::whereNotNull('newsletter_url')->count())->toBe(81);
});

it('passe à suivre les flux cassés, et repris les flux sains', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')])->assertSuccessful();

    $broken = Media::whereHas('feeds', fn ($q) => $q->where('audit_status', 'broken'))->get();
    expect($broken)->toHaveCount(5)
        ->and($broken->every(fn (Media $m): bool => $m->follow_status === FollowStatus::ToFollow))->toBeTrue()
        ->and($broken->first()->follow_reason)->toBe('readable.other');
});

it('repasse « repris » un flux qui redevient lisible, sans intervention', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')]);
    $media = Media::whereHas('feeds', fn ($q) => $q->where('audit_status', 'broken'))->firstOrFail();

    $media->feeds()->update(['is_active' => true, 'consecutive_errors' => 0, 'last_fetched_at' => now(), 'last_published_at' => now()->subDay()]);
    app(FollowUp::class)->refresh();

    expect($media->refresh()->follow_status)->toBe(FollowStatus::Included)->and($media->follow_reason)->toBeNull();
});

it('laisse écarté un média écarté par l’équipe', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias-sans-flux.csv')]);
    $media = Media::where('slug', 'chabe')->sole();
    $media->update(['follow_status' => FollowStatus::Excluded, 'excluded_reason' => 'Boutique en ligne, pas un média d’information.']);

    app(FollowUp::class)->refresh();

    expect($media->refresh()->follow_status)->toBe(FollowStatus::Excluded);
});
