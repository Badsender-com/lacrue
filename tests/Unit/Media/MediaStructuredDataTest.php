<?php

declare(strict_types=1);

use App\Domain\Media\MediaStructuredData;

it('décrit le média comme une organisation de presse, avec ses comptes publics', function (): void {
    $data = MediaStructuredData::build('Acrimed', 'https://lacrue.media/medias/acrimed', 'https://www.acrimed.org', 'Observatoire des médias.', 'https://lacrue.media/images/abc.png', ['https://mamot.fr/@acrimed', 'https://bsky.app/profile/acrimed.org', 'https://mamot.fr/@acrimed'], 'La Crue', 'https://lacrue.media/');

    expect($data['@type'])->toBe('ProfilePage')
        ->and($data['mainEntity'])->toBe([
            '@type' => 'NewsMediaOrganization',
            'name' => 'Acrimed',
            'url' => 'https://www.acrimed.org',
            'description' => 'Observatoire des médias.',
            'logo' => 'https://lacrue.media/images/abc.png',
            'sameAs' => ['https://mamot.fr/@acrimed', 'https://bsky.app/profile/acrimed.org'],
        ]);
});

it('omet ce qui n’est pas connu', function (): void {
    $data = MediaStructuredData::build('Alpha', 'https://lacrue.media/medias/alpha', 'https://alpha.example', '  ', null, [], 'La Crue', 'https://lacrue.media/');

    expect($data['mainEntity'])->toBe(['@type' => 'NewsMediaOrganization', 'name' => 'Alpha', 'url' => 'https://alpha.example']);
});
