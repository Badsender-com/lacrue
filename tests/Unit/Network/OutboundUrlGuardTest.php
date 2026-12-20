<?php

declare(strict_types=1);

use App\Domain\Network\BlockedUrl;
use App\Domain\Network\OutboundUrlGuard;
use Tests\FakeHostResolver;

function guard(array $map = []): OutboundUrlGuard
{
    return new OutboundUrlGuard(new FakeHostResolver($map));
}

it('accepte une adresse web publique et donne l’IP à épingler', function (): void {
    $checked = guard(['basta.media' => ['185.31.40.11']])->check('https://basta.media/feed');

    expect($checked->ip)->toBe('185.31.40.11')->and($checked->curlResolve())->toBe('basta.media:443:185.31.40.11');
});

it('refuse ce qui n’est pas une page web publique', function (string $url, array $map = []): void {
    expect(fn () => guard($map)->check($url))->toThrow(BlockedUrl::class);
})->with([
    'autre protocole' => ['file:///etc/passwd'],
    'gopher' => ['gopher://exemple.fr/'],
    'identifiants' => ['https://user:pass@exemple.fr/'],
    'autre port' => ['http://exemple.fr:8080/'],
    'localhost' => ['http://localhost/'],
    'boucle locale' => ['http://127.0.0.1/'],
    'réseau privé' => ['http://10.0.0.5/'],
    'métadonnées du cloud' => ['http://169.254.169.254/latest/meta-data/'],
    'CGNAT' => ['http://100.64.1.2/'],
    'IPv6 locale' => ['http://[::1]/'],
    'IPv6 privée' => ['http://[fd00::1]/'],
    'IPv4 encapsulée' => ['http://[::ffff:127.0.0.1]/'],
    'nom qui pointe vers le privé' => ['https://piege.example/', ['piege.example' => ['192.168.1.10']]],
    'seulement des IP privées' => ['https://prive.example/', ['prive.example' => ['10.1.2.3', 'fe80::1']]],
    'nom introuvable' => ['https://rien.example/', ['rien.example' => []]],
    'adresse invalide' => ['pas une adresse'],
    'hôte encodé' => ['http://%61.attacker.example/'],
    'point encodé' => ['http://x%2eattacker.example/'],
    'hôte accentué' => ['http://é.attacker.example/'],
    'hôte en punycode trompeur' => ['http://exa_mple.example/'],
]);

it('accepte un nom d’hôte avec un point final', function (): void {
    expect(guard(['basta.media' => ['185.31.40.11']])->check('https://basta.media./feed')->host)->toBe('basta.media');
});

it('écarte les adresses non publiques d’un hôte et épingle une adresse publique', function (): void {
    // Cas réel : un DNS qui publie une IPv6 locale au lien (fe80::) à côté de son IPv4 publique.
    $checked = guard(['mixte.example' => ['fe80::f816:3eff:fe39:2754', '10.1.2.3', '93.184.215.14']])->check('https://mixte.example/rss');

    expect($checked->ip)->toBe('93.184.215.14')->and($checked->curlResolve())->toBe('mixte.example:443:93.184.215.14');
});

it('dit si un lien venu d’un flux peut s’ouvrir chez un lecteur', function (string $url, bool $ok): void {
    expect(OutboundUrlGuard::isReachableLink($url))->toBe($ok);
})->with([
    'site public' => ['https://www.lautjournal.info/20261123/article', true],
    'IP publique' => ['http://93.184.215.14/a', true],
    'boucle locale' => ['http://127.0.0.1:8000/20261123/article', false],
    'localhost' => ['http://localhost/a', false],
    'réseau privé' => ['https://192.168.1.2/a', false],
    'IPv6 locale' => ['http://[::1]/a', false],
    'nom interne' => ['https://serveur.internal/a', false],
    'sans hôte' => ['https:///a', false],
]);

it('refuse les adresses IP non publiques, IPv4 comme IPv6 (T46)', function (string $ip): void {
    expect(OutboundUrlGuard::isPublic($ip))->toBeFalse();
})->with(['0.0.0.0', '::', '::1', 'fd00::1', 'fc00::1', 'fe80::1', '100.64.0.1', '169.254.169.254', '127.0.0.1', '10.0.0.1', '192.168.1.1', '::ffff:127.0.0.1']);

it('accepte une adresse IP publique', function (string $ip): void {
    expect(OutboundUrlGuard::isPublic($ip))->toBeTrue();
})->with(['8.8.8.8', '2001:4860:4860::8888']);
