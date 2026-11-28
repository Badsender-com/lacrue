<?php

declare(strict_types=1);

use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Media::create(['slug' => 'alpha', 'name' => 'Alpha', 'website_url' => 'https://alpha.example/', 'follow_status' => 'included']);
    Media::create(['slug' => 'beta', 'name' => 'Beta', 'website_url' => 'https://beta.example/', 'follow_status' => 'included', 'region' => 'bretagne']);
    $this->csv = tempnam(sys_get_temp_dir(), 'regions');
    file_put_contents($this->csv, "slug,region\nalpha,occitanie\nbeta,normandie\n");
});

afterEach(fn () => @unlink($this->csv));

it('pose une région vide, garde une région déjà réglée, et ne change rien en essai', function (): void {
    $this->artisan('lacrue:apply-media-regions', ['csv' => $this->csv, '--dry-run' => true])->expectsOutputToContain('Essai')->assertSuccessful();
    expect(Media::where('slug', 'alpha')->value('region'))->toBeNull();

    $this->artisan('lacrue:apply-media-regions', ['csv' => $this->csv])
        ->expectsOutputToContain('2 lignes : 1 régions posées')
        ->expectsOutputToContain('beta : région déjà réglée (« bretagne »), gardée')
        ->assertSuccessful();

    expect(Media::where('slug', 'alpha')->value('region'))->toBe('occitanie')
        ->and(Media::where('slug', 'beta')->value('region'))->toBe('bretagne');
});

it('refuse tout le fichier si une région ou un média est inconnu', function (): void {
    file_put_contents($this->csv, "slug,region\nalpha,occitanie\ngamma,bretagne\nbeta,atlantide\n");

    $this->artisan('lacrue:apply-media-regions', ['csv' => $this->csv])
        ->expectsOutputToContain('gamma : média inconnu.')
        ->expectsOutputToContain('beta : région inconnue « atlantide ».')
        ->assertFailed();

    expect(Media::where('slug', 'alpha')->value('region'))->toBeNull();
});
