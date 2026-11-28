<?php

declare(strict_types=1);

use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('envoie les en-têtes de sécurité sur les pages publiques et l’administration', function (string $uri): void {
    $response = $this->get($uri);

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Referrer-Policy'))->not->toBeNull()
        ->and($response->headers->get('Permissions-Policy'))->toContain('camera=()')
        ->and($response->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->toContain("form-action 'self'")
        ->not->toContain("script-src 'self' 'unsafe-inline'");
})->with(['/', '/medias', '/la-regle', '/admin/login', '/page-qui-nexiste-pas']);

it('autorise les scripts en ligne par un nonce propre à chaque réponse', function (): void {
    $first = $this->get('/');
    $second = $this->get('/');

    preg_match("/script-src 'self' 'nonce-([^']+)'/", (string) $first->headers->get('Content-Security-Policy'), $m);
    expect($m[1] ?? null)->not->toBeNull()
        ->and($first->getContent())->toContain('<script nonce="'.$m[1].'">')
        ->and($second->headers->get('Content-Security-Policy'))->not->toContain($m[1]);
});

it('garde la politique de référent plus stricte des pages qui la fixent elles-mêmes', function (): void {
    $subscriber = Subscriber::create(['email' => 'a@exemple.fr', 'status' => 'active', 'preferences_key' => str_repeat('ab', 32), 'subscribed_at' => now(), 'confirmed_at' => now()]);
    $subscriber->preferences()->create(['frequency' => 'daily', 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);

    expect($this->get('/preferences/'.str_repeat('ab', 32))->headers->get('Referrer-Policy'))->toBe('no-referrer');
});

it('n’envoie HSTS qu’en HTTPS', function (): void {
    expect($this->get('/')->headers->get('Strict-Transport-Security'))->toBeNull()
        ->and($this->get('https://localhost/')->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});

it('redirige www vers le domaine principal, en gardant le chemin', function (): void {
    config(['app.url' => 'https://lacrue.media']);

    $this->get('https://www.lacrue.media/medias?x=1')->assertStatus(301)->assertRedirect('https://lacrue.media/medias?x=1');
    $this->get('https://lacrue.media/medias')->assertOk();
});

it('a une icône de site', function (): void {
    expect(file_exists(public_path('favicon.svg')))->toBeTrue();
    $this->get('/')->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', false);
    $this->get('/admin/login')->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', false);
});
