<?php

declare(strict_types=1);

use App\Enums\FollowStatus;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    foreach (['alpha', 'beta', 'gamma', 'delta'] as $slug) {
        Media::create(['slug' => $slug, 'name' => ucfirst($slug), 'website_url' => "https://{$slug}.example/", 'follow_status' => 'included']);
    }
    Media::where('slug', 'gamma')->firstOrFail()->themes()->create(['theme' => 'sante', 'rank' => 1]);
    $this->csv = tempnam(sys_get_temp_dir(), 'themes');
    file_put_contents($this->csv, "slug,theme_1,theme_2,raison_ecarte\nalpha,ecologie-et-climat,sante,\nbeta,,,Boutique en ligne\ngamma,economie,,\n");
});

afterEach(fn () => @unlink($this->csv));

it('pose les thèmes, écarte avec la raison, et ne touche pas un média déjà réglé', function (): void {
    file_put_contents($this->csv, "slug,theme_1,theme_2,raison_ecarte\nalpha,ecologie-et-climat,sante,\nbeta,,,\"Boutique en ligne, pas un média.\"\ngamma,economie,,\n");

    $this->artisan('lacrue:apply-media-themes', ['csv' => $this->csv])
        ->expectsOutputToContain('3 lignes : 1 médias reçoivent leurs thèmes')
        ->expectsOutputToContain('gamma : a déjà des thèmes (sante), laissés tels quels.')
        ->assertSuccessful();

    $beta = Media::where('slug', 'beta')->firstOrFail();
    expect(Media::where('slug', 'alpha')->firstOrFail()->themes()->orderBy('rank')->pluck('theme')->all())->toBe(['ecologie-et-climat', 'sante'])
        ->and($beta->follow_status)->toBe(FollowStatus::Excluded)
        ->and($beta->excluded_reason)->toBe('Boutique en ligne, pas un média.')
        ->and(Media::where('slug', 'gamma')->firstOrFail()->themes()->pluck('theme')->all())->toBe(['sante']);

    // Relancer ne change rien de plus.
    $this->artisan('lacrue:apply-media-themes', ['csv' => $this->csv])->expectsOutputToContain('0 médias reçoivent leurs thèmes')->assertSuccessful();
});

it('n’enregistre rien en essai', function (): void {
    $this->artisan('lacrue:apply-media-themes', ['csv' => $this->csv, '--dry-run' => true])
        ->expectsOutputToContain('Essai, rien n’est enregistré.')
        ->assertSuccessful();

    expect(Media::where('slug', 'alpha')->firstOrFail()->themes()->count())->toBe(0)
        ->and(Media::where('slug', 'beta')->firstOrFail()->follow_status)->toBe(FollowStatus::Included);
});

it('refuse tout le fichier si une ligne est fausse', function (): void {
    file_put_contents($this->csv, "slug,theme_1,theme_2,raison_ecarte\nalpha,ecologie-et-climat,,\ninconnu,sante,,\ndelta,agriculture,,\n");

    $this->artisan('lacrue:apply-media-themes', ['csv' => $this->csv])
        ->expectsOutputToContain('inconnu : média inconnu.')
        ->expectsOutputToContain('delta : thème inconnu « agriculture ».')
        ->assertFailed();

    expect(Media::where('slug', 'alpha')->firstOrFail()->themes()->count())->toBe(0);
});

it('refuse une raison coupée par une virgule, un média en double, et accepte le BOM d’un tableur', function (): void {
    file_put_contents($this->csv, "\u{FEFF}slug,theme_1,theme_2,raison_ecarte\nbeta,,,Boutique en ligne, pas un média.\nalpha,sante,,\nalpha,economie,,\n");

    $this->artisan('lacrue:apply-media-themes', ['csv' => $this->csv])
        ->expectsOutputToContain('Ligne 2 : 4 colonnes attendues, 5 trouvées')
        ->expectsOutputToContain('Ligne 4 : « alpha » figure déjà ligne 3.')
        ->assertFailed();

    expect(Media::where('slug', 'beta')->firstOrFail()->follow_status)->toBe(FollowStatus::Included);
});

it('ne pose pas de thème sur un média écarté', function (): void {
    Media::where('slug', 'delta')->update(['follow_status' => FollowStatus::Excluded, 'excluded_reason' => 'Arrêté.']);
    file_put_contents($this->csv, "slug,theme_1,theme_2,raison_ecarte\ndelta,sante,,\n");

    $this->artisan('lacrue:apply-media-themes', ['csv' => $this->csv])->expectsOutputToContain('delta : écarté, laissé tel quel.')->assertSuccessful();

    expect(Media::where('slug', 'delta')->firstOrFail()->themes()->count())->toBe(0);
});
