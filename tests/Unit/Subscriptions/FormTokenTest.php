<?php

declare(strict_types=1);

use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\FormTokenCheck;

beforeEach(function (): void {
    $this->tokens = new FormToken('clé-de-test', minSeconds: 3, maxSeconds: 86400);
    $this->issued = new DateTimeImmutable('2026-11-21 10:00:00');
});

it('accepte un formulaire rempli en un temps humain', function (): void {
    $token = $this->tokens->issue($this->issued);

    expect($this->tokens->check($token, $this->issued->modify('+20 seconds')))->toBe(FormTokenCheck::Valid);
});

it('signale un formulaire rempli trop vite', function (): void {
    $token = $this->tokens->issue($this->issued);

    expect($this->tokens->check($token, $this->issued->modify('+2 seconds')))->toBe(FormTokenCheck::TooFast);
});

it('signale un formulaire trop ancien', function (): void {
    $token = $this->tokens->issue($this->issued);

    expect($this->tokens->check($token, $this->issued->modify('+25 hours')))->toBe(FormTokenCheck::Expired);
});

it('refuse un jeton modifié, absent ou d’une autre clé', function (string $token): void {
    expect($this->tokens->check($token, $this->issued->modify('+1 minute')))->toBe(FormTokenCheck::Invalid);
})->with([
    'vide' => [''],
    'n’importe quoi' => ['bonjour'],
    'date changée' => [fn () => '1795255000.'.explode('.', test()->tokens->issue(test()->issued))[1]],
    'autre clé' => [fn () => (new FormToken('autre-clé'))->issue(test()->issued)],
    'date dans le futur' => [fn () => test()->tokens->issue(test()->issued->modify('+1 hour'))],
]);
