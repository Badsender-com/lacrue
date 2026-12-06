<?php

declare(strict_types=1);

use App\Domain\Media\SocialLinks;

it('reconnaît le réseau d’après l’adresse', function (string $url, string $label): void {
    expect(SocialLinks::label($url))->toBe($label);
})->with([
    ['https://bsky.app/profile/acrimed.bsky.social', 'Bluesky'],
    ['https://www.youtube.com/@acrimedvideos', 'YouTube'],
    ['https://youtube.com/@acrimedvideos?si=abc', 'YouTube'],
    ['https://www.instagram.com/acrimed/', 'Instagram'],
    ['https://www.facebook.com/acrimed', 'Facebook'],
    ['https://x.com/acrimed_info', 'X'],
    ['https://twitter.com/acrimed_info', 'X'],
    ['https://www.tiktok.com/@acrimed', 'TikTok'],
    ['https://fr.linkedin.com/company/acrimed', 'LinkedIn'],
    ['https://www.threads.net/@acrimed', 'Threads'],
    ['https://www.twitch.tv/acrimed', 'Twitch'],
    ['https://soundcloud.com/axellemag', 'SoundCloud'],
    ['https://t.me/acrimed', 'Telegram'],
    ['https://peertube.example.org/c/acrimed', 'peertube.example.org'],
]);

it('nettoie une liste : https seulement, sans doublon ni paramètre de partage, dix au plus', function (): void {
    $links = SocialLinks::clean([
        ' https://youtube.com/@acrimedvideos?si=61seES92Ee77xxcu ',
        'https://youtube.com/@acrimedvideos',
        'http://www.instagram.com/acrimed/',
        'javascript:alert(1)',
        '',
        'https://www.facebook.com/acrimed',
    ]);

    expect($links)->toBe(['https://youtube.com/@acrimedvideos', 'https://www.facebook.com/acrimed']);
    expect(SocialLinks::clean(array_map(fn (int $i): string => "https://a{$i}.example/x", range(1, 15))))->toHaveCount(10);
    expect(SocialLinks::clean([]))->toBe([]);
});

it('range les comptes dans un ordre fixe, Mastodon d’abord', function (): void {
    $items = SocialLinks::forDisplay('https://mamot.fr/@acrimed', ['https://www.youtube.com/@acrimedvideos', 'https://bsky.app/profile/acrimed.bsky.social', 'https://peertube.example.org/c/acrimed']);

    expect(array_column($items, 'label'))->toBe(['Mastodon', 'Bluesky', 'YouTube', 'peertube.example.org'])
        ->and($items[0]['text'])->toBe('@acrimed@mamot.fr');
});
