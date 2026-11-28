<?php

declare(strict_types=1);

use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('charge les données de départ dans une base vide', function (): void {
    $this->artisan('lacrue:install')->assertSuccessful()->expectsOutputToContain('Instance prête : 201 médias.');

    expect(Media::count())->toBe(201)->and(CategoryMapping::count())->toBe(4018);
});

it('ne touche à rien quand des médias existent déjà', function (): void {
    Media::create(['slug' => 'reglage', 'name' => 'Réglé à la main', 'website_url' => 'https://reglage.example']);

    $this->artisan('lacrue:install')->assertSuccessful()->expectsOutputToContain('rien à charger');

    expect(Media::count())->toBe(1);
});

it('a des scripts Clever Cloud exécutables et un cron qui charge l’environnement', function (): void {
    foreach (['cron.sh', 'post_build.sh', 'worker.sh'] as $script) {
        expect(is_executable(base_path("clevercloud/{$script}")))->toBeTrue($script);
    }

    $cron = json_decode((string) file_get_contents(base_path('clevercloud/cron.json')), true);
    expect($cron)->toBe(['* * * * * $ROOT/clevercloud/cron.sh'])
        ->and((string) file_get_contents(base_path('clevercloud/cron.sh')))->toStartWith('#!/bin/bash -l');
});
