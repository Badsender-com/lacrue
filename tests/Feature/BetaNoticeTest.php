<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// T43 : bandeau en tête de toutes les pages publiques, erreurs comprises ; jamais dans l'administration.

it('s’affiche en tête des pages publiques, avant l’en-tête du site', function (string $path): void {
    $html = $this->get($path)->assertOk()->getContent();

    expect($html)->toContain('<div class="lc-beta" role="note">')
        ->toContain('La Crue change vite.')
        ->toContain('Vous voyez un problème ? Écrivez-nous à')
        ->toContain('href="mailto:contact@lacrue.media?subject=Un%20probl%C3%A8me%20sur%20La%20Crue"')
        ->and(strpos($html, 'lc-beta" role="note"'))->toBeLessThan(strpos($html, '<header class="lc-entete">'))
        ->and(strpos($html, 'class="lc-evitement"'))->toBeLessThan(strpos($html, 'lc-beta" role="note"'));
})->with(['/', '/medias', '/la-regle', '/confidentialite']);

it('s’affiche sur les pages d’erreur', function (): void {
    $this->get('/cette-page-n-existe-pas')->assertNotFound()->assertSee('La Crue change vite.');
});

it('disparaît quand l’instance le coupe', function (): void {
    config(['lacrue.beta_notice' => false]);

    $this->get('/')->assertOk()->assertDontSee('change vite')->assertDontSee('lc-beta" role="note"', false);
});

it('n’apparaît pas sur la connexion à l’administration', function (): void {
    $this->get('/admin/login')->assertOk()->assertDontSee('change vite');
});
