<?php

declare(strict_types=1);

use App\Domain\Feeds\LinkPlatform;

it('nomme la plateforme où mène un lien, et rien pour le site du média', function (string $url, ?string $expected): void {
    expect(LinkPlatform::name($url, 'https://www.basta.media/'))->toBe($expected);
})->with([
    'le site' => ['https://basta.media/Une-enquete', null],
    'un sous-domaine du site' => ['https://video.basta.media/w/abc', null],
    'YouTube' => ['https://www.youtube.com/watch?v=abc', 'YouTube'],
    'YouTube court' => ['https://youtu.be/abc', 'YouTube'],
    'Ausha' => ['https://podcast.ausha.co/greenletterclub/193-peche', 'Ausha'],
    'plateforme inconnue' => ['https://spectremedia.org/zoom-ecologie/', 'spectremedia.org'],
]);

it('ne nomme rien sans adresse lisible', function (): void {
    expect(LinkPlatform::name('pas une adresse', 'https://basta.media/'))->toBeNull();
});
