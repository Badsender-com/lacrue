<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('montre dans le pied de page les réseaux de l’instance et son code source', function (): void {
    config([
        'lacrue.social' => ['Mastodon' => 'https://piaille.fr/@lacrue', 'Bluesky' => 'https://bsky.app/profile/lacrue.media', 'Facebook' => null],
        'lacrue.source_url' => 'https://github.com/Badsender-com/lacrue',
    ]);

    $this->get('/la-regle')->assertOk()
        ->assertSeeInOrder(['Suivre', 'Mastodon', 'Bluesky'])
        ->assertSee('href="https://piaille.fr/@lacrue" rel="me noopener"', false)
        ->assertDontSee('Facebook')
        ->assertSee('Son code source est public, <a class="lc-lien" href="https://github.com/Badsender-com/lacrue" rel="noopener">sur GitHub</a>.', false);
});

it('n’affiche pas la ligne des réseaux sans aucun compte', function (): void {
    config(['lacrue.social' => ['Mastodon' => null]]);

    $this->get('/la-regle')->assertOk()->assertDontSee('Suivre ')->assertSee('sur GitHub');
});

it('dit qui porte l’instance d’après la configuration', function (): void {
    config(['lacrue.publisher' => 'l’association Exemple']);

    $this->get('/la-regle')->assertOk()->assertSee('porté par l’association Exemple.')->assertDontSee('équipe de Badsender');
    $this->get('/')->assertOk()->assertSee('Porté par l’association Exemple.');
});

it('dit la vérification des domaines sur les listes de réputation, et la tait sans liste (T37)', function (): void {
    $this->get('/la-regle')->assertOk()->assertSee('Spamhaus DBL, SURBL, URIBL')->assertSee('la lettre part quand même');

    config(['lacrue.reputation.lists' => []]);
    $this->get('/la-regle')->assertOk()->assertDontSee('Spamhaus DBL');
});
