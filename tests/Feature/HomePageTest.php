<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('affiche la page d’accueil', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('La Crue');
});

it('active le mode WAL sur SQLite', function (): void {
    config(['database.connections.wal_test' => [
        ...config('database.connections.sqlite'),
        'url' => null,
        'database' => $path = tempnam(sys_get_temp_dir(), 'lacrue').'.sqlite',
    ]]);
    touch($path);

    $mode = DB::connection('wal_test')->selectOne('PRAGMA journal_mode')->journal_mode;

    expect($mode)->toBe('wal');

    DB::purge('wal_test');
    @unlink($path);
});

it('répond en français à une adresse inconnue', function (): void {
    $this->get('/page-qui-nexiste-pas')->assertNotFound()->assertSee('Page introuvable')->assertSee('<html lang="fr">', false);
});
