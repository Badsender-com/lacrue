<?php

declare(strict_types=1);

use App\Domain\Subscriptions\DisposableDomains;

beforeEach(function (): void {
    $this->domains = DisposableDomains::fromLines(['# commentaire', '', 'yopmail.com', '  Mailinator.com  ']);
});

it('reconnaît un domaine jetable, sans tenir compte de la casse', function (): void {
    expect($this->domains->isDisposable('lectrice@yopmail.com'))->toBeTrue()
        ->and($this->domains->isDisposable('LECTRICE@MAILINATOR.COM'))->toBeTrue();
});

it('reconnaît les sous-domaines d’un domaine jetable', function (): void {
    expect($this->domains->isDisposable('a@mx.yopmail.com'))->toBeTrue();
});

it('laisse passer les autres domaines, même ressemblants', function (): void {
    expect($this->domains->isDisposable('a@exemple.fr'))->toBeFalse()
        ->and($this->domains->isDisposable('a@notyopmail.com'))->toBeFalse()
        ->and($this->domains->isDisposable('pas-une-adresse'))->toBeFalse();
});

it('lit la liste de l’instance dans data/', function (): void {
    $domains = DisposableDomains::fromFile(dirname(__DIR__, 3).'/data/domaines-jetables.txt');

    expect($domains->isDisposable('a@yopmail.com'))->toBeTrue()
        ->and($domains->isDisposable('a@gmail.com'))->toBeFalse()
        ->and($domains->isDisposable('a@laposte.net'))->toBeFalse();
});
