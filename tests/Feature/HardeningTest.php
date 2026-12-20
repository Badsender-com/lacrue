<?php

declare(strict_types=1);

use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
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

it('garde la clé de préférences chiffrée en base, retrouvée par son empreinte (T46)', function (): void {
    $key = bin2hex(random_bytes(32));
    $subscriber = Subscriber::create(['email' => 'cle@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => $key, 'subscribed_at' => now()]);
    $subscriber->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => ['FR'], 'regions' => [], 'formats' => ['article']]);

    $row = DB::table('subscribers')->where('id', $subscriber->id)->first();
    expect($row->preferences_key)->not->toContain($key)
        ->and($row->preferences_key_hash)->toBe(hash('sha256', $key))
        ->and($subscriber->fresh()->preferences_key)->toBe($key);

    $this->get("/preferences/{$key}")->assertOk();
    $this->get('/preferences/'.str_repeat('a', 64))->assertNotFound();
});

it('chiffre les clés déjà en base sans casser les liens envoyés', function (): void {
    $migration = require database_path('migrations/2026_12_20_000200_encrypt_preferences_keys.php');
    $migration->down();
    $key = str_repeat('c', 64);
    DB::table('subscribers')->insert(['email' => 'ancien@exemple.fr', 'status' => 'active', 'preferences_key' => $key, 'subscribed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

    $migration->up();

    $subscriber = Subscriber::withPreferencesKey($key)->sole();
    expect($subscriber->email)->toBe('ancien@exemple.fr')->and($subscriber->preferences_key)->toBe($key)
        ->and(DB::table('subscribers')->value('preferences_key'))->not->toBe($key);
});
