<?php

declare(strict_types=1);

use App\Domain\Selection\InstanceRules;

it('ne garde que les langues de l’instance, et les articles de langue inconnue', function (): void {
    $rules = new InstanceRules(['fr']);

    expect($rules->admits('fr', false, false))->toBeTrue()
        ->and($rules->admits(null, false, false))->toBeTrue()
        ->and($rules->admits('en', false, false))->toBeFalse();
});

it('écarte les contenus sponsorisés et les catégories hors sélection, quelle que soit la langue', function (): void {
    $rules = new InstanceRules(['fr']);

    expect($rules->admits('fr', true, false))->toBeFalse()
        ->and($rules->admits(null, false, true))->toBeFalse()
        ->and($rules->admits('fr', false, false, true))->toBeFalse();
});

it('accepte toutes les langues quand la liste est vide', function (): void {
    expect((new InstanceRules([]))->admits('en', false, false))->toBeTrue();
});
