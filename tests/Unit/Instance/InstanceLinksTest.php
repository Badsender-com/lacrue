<?php

declare(strict_types=1);

use App\Domain\Instance\InstanceLinks;

it('garde les comptes renseignés en https, dans l’ordre', function (): void {
    $links = new InstanceLinks(['Mastodon' => 'https://piaille.fr/@lacrue', 'Bluesky' => null, 'Instagram' => 'http://instagram.com/x', 'LinkedIn' => 'https://www.linkedin.com/company/lacrue/']);

    expect($links->social())->toBe([
        ['name' => 'Mastodon', 'url' => 'https://piaille.fr/@lacrue'],
        ['name' => 'LinkedIn', 'url' => 'https://www.linkedin.com/company/lacrue/'],
    ]);
});

it('nomme l’hébergeur du code source quand il le reconnaît', function (?string $url, ?string $label): void {
    expect((new InstanceLinks([], $url))->source()['label'] ?? null)->toBe($label);
})->with([
    'GitHub' => ['https://github.com/Badsender-com/lacrue', 'sur GitHub'],
    'GitLab' => ['https://gitlab.example.org/collectif/lacrue', 'sur GitLab'],
    'Codeberg' => ['https://codeberg.org/collectif/lacrue', 'sur Codeberg'],
    'autre' => ['https://code.example.org/lacrue', 'en ligne'],
    'pas https' => ['http://github.com/x/y', null],
    'absent' => [null, null],
]);
