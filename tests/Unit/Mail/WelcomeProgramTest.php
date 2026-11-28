<?php

declare(strict_types=1);

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\WelcomeProgram;

function welcomeUrls(): EditionUrls
{
    return new EditionUrls(preferences: 'https://lacrue.test/preferences/cle', pause: 'https://lacrue.test/preferences/cle#pause', unsubscribe: 'https://lacrue.test/u', media: 'https://lacrue.test/medias', rule: 'https://lacrue.test/la-regle');
}

it('suit l’ordre annuaire, partager, réseaux, réglages, puis s’arrête', function (): void {
    $program = new WelcomeProgram(['Mastodon' => 'https://piaille.fr/@lacrue']);

    expect(array_map(fn (int $n): ?string => $program->keyFor($n, false), [0, 1, 2, 3, 4, 9]))
        ->toBe(['directory', 'share', 'social', 'media', null, null]);
});

it('n’a pas d’encart quand la lettre pose « Vous lisez toujours ? »', function (): void {
    expect((new WelcomeProgram)->keyFor(0, true))->toBeNull();
});

it('saute l’encart des réseaux sans compte configuré, et écarte les adresses non https', function (): void {
    $program = new WelcomeProgram(['Mastodon' => null, 'Bluesky' => '', 'Facebook' => 'http://facebook.com/x', 'X' => 'javascript:alert(1)']);

    expect($program->keys())->toBe(['directory', 'share', 'media']);
});

it('compose les textes validés, avec le nombre de médias et le nom de l’instance', function (): void {
    $program = new WelcomeProgram(['Mastodon' => 'https://piaille.fr/@lacrue', 'WhatsApp' => null, 'Bluesky' => 'https://bsky.app/profile/lacrue.media']);

    $directory = $program->stepFor(0, false, 160, welcomeUrls(), 'mailto:?subject=x', 'La Crue');
    $share = $program->stepFor(1, false, 160, welcomeUrls(), 'mailto:?subject=x', 'La Crue');
    $social = $program->stepFor(2, false, 160, welcomeUrls(), 'mailto:?subject=x', 'La Crue');
    $media = $program->stepFor(3, false, 160, welcomeUrls(), 'mailto:?subject=x', 'La Crue');

    expect($directory?->label)->toBe('L’annuaire des médias')
        ->and($directory?->title)->toBe('Découvrez les 160 médias de La Crue')
        ->and($directory?->actionUrl)->toBe('https://lacrue.test/medias')
        ->and($directory?->rank)->toBe(0)
        ->and($share?->title)->toBe('Participez à la montée du niveau')
        ->and($share?->actionLabel)->toBe('Partager La Crue par email')
        ->and($share?->actionUrl)->toBe('mailto:?subject=x')
        ->and($social?->title)->toBe('Faites monter la crue sur les réseaux')
        ->and($social?->links)->toBe([['name' => 'Mastodon', 'url' => 'https://piaille.fr/@lacrue'], ['name' => 'Bluesky', 'url' => 'https://bsky.app/profile/lacrue.media']])
        ->and($social?->actionUrl)->toBeNull()
        ->and($media?->title)->toBe('Affinez votre lettre, média par média')
        ->and($media?->actionUrl)->toBe('https://lacrue.test/preferences/cle#media-title')
        ->and($program->stepFor(4, false, 160, welcomeUrls(), null, 'La Crue'))->toBeNull();
});
