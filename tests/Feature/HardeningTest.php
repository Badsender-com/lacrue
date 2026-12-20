<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('ne croit pas les en-têtes X-Forwarded-Host et X-Forwarded-Prefix envoyés par un client', function (): void {
    $html = $this->withHeaders(['X-Forwarded-Host' => 'evil.example', 'X-Forwarded-Prefix' => '/piege'])
        ->get('/la-regle')->assertOk()->getContent();

    expect($html)->not->toContain('evil.example')->not->toContain('/piege/');
});

it('efface les entrées expirées du cache en base, et seulement elles', function (): void {
    config(['cache.default' => 'database', 'cache.stores.database.driver' => 'database']);
    DB::table('cache')->insert([
        ['key' => 'compteur-expire', 'value' => '1', 'expiration' => time() - 10],
        ['key' => 'compteur-en-cours', 'value' => '1', 'expiration' => time() + 60],
    ]);

    $this->artisan('lacrue:purge-cache')->expectsOutputToContain('1 entrée effacée')->assertSuccessful();

    expect(DB::table('cache')->pluck('key')->all())->toBe(['compteur-en-cours']);
});
