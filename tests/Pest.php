<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Tests\TestCase;

/*
| Les tests Feature démarrent l'application Laravel.
| Les tests Unit (cœur métier, app/Domain) restent en PHP simple, sans le cadre.
*/
pest()->extend(TestCase::class)->in('Feature');

/** Contenu d'un flux de test (tests/Fixtures/feeds). */
function feedFixture(string $name): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/feeds/'.$name);
}

// Aucun test ne doit sortir sur le réseau : une requête non simulée par Http::fake échoue.
uses()->beforeEach(fn () => Http::preventStrayRequests())->in('Feature');

/** Membre de l'équipe pour les tests d'administration (ADR 010), second facteur confirmé par défaut. */
function adminUser(bool $twoFactor = true): User
{
    $user = User::create(['name' => 'Équipe', 'email' => 'equipe'.uniqid().'@lacrue.test', 'password' => 'mot-de-passe-de-test']);
    if ($twoFactor) {
        $user->forceFill([
            'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['code-secours-1', 'code-secours-2'])),
            'two_factor_confirmed_at' => now(),
        ])->save();
    }

    return $user;
}
