<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

/*
 * Comptes d'administration (ADR 010) : connexion par adresse et mot de passe, second facteur
 * (application d'authentification) obligatoire, aucune inscription publique ni réinitialisation
 * par email : les comptes se créent et se réinitialisent avec `php artisan lacrue:admin-user`.
 */
return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/admin',
    'prefix' => 'admin',
    'domain' => null,
    'middleware' => ['web'],
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],
    'views' => true,
    'features' => [
        Features::updatePasswords(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],
];
