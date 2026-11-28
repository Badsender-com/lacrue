<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('dit sur « La règle » que l’image est une copie servie par l’instance, avec les chiffres de la configuration', function (): void {
    config(['lacrue.images.max_width' => 1040, 'lacrue.images.retention_days' => 45]);

    $this->get('/la-regle')->assertOk()
        ->assertSee('La copie fait 1 040 pixels de large au plus', false)
        ->assertSee('le serveur du média ne voit pas qui lit la lettre', false)
        ->assertSee('effacées 45 jours après', false)
        ->assertSee('la sélection ne dépend pas des copies', false);
});

it('décrit les copies d’images dans le registre vie privée, durées lues dans la configuration', function (): void {
    config(['lacrue.images.retention_days' => 45]);

    $html = (string) $this->get('/confidentialite')->assertOk()->getContent();

    expect($html)->toContain('son serveur ne voit plus')
        ->toContain('effacées 45 jours après la dernière édition')
        ->toContain('<code>lacrue:purge-images</code>')
        ->not->toContain('{images.');
});
