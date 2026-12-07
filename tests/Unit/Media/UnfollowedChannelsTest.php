<?php

declare(strict_types=1);

use App\Domain\Media\UnfollowedChannels;

it('signale une chaîne vidéo ou audio des réseaux qu’aucun flux ne lit', function (): void {
    $links = [
        'https://www.youtube.com/@bonpote',
        'https://soundcloud.com/basta',
        'https://bsky.app/profile/bonpote.com',
        'https://vimeo.com/blast',
    ];

    expect(UnfollowedChannels::of($links, ['https://bonpote.com/feed/']))->toBe([
        ['platform' => 'YouTube', 'url' => 'https://www.youtube.com/@bonpote'],
        ['platform' => 'SoundCloud', 'url' => 'https://soundcloud.com/basta'],
        ['platform' => 'Vimeo', 'url' => 'https://vimeo.com/blast'],
    ]);
});

it('ne signale pas une chaîne déjà suivie, même par un flux arrêté', function (): void {
    $feeds = ['https://bonpote.com/feed/', 'https://www.youtube.com/feeds/videos.xml?channel_id=UC9mes7ZXbrZ_UXn0jzBt21A', 'https://feeds.soundcloud.com/users/soundcloud:users:1/sounds.rss'];

    expect(UnfollowedChannels::of(['https://m.youtube.com/@bonpote', 'https://soundcloud.com/basta'], $feeds))->toBe([])
        ->and(UnfollowedChannels::of(null, $feeds))->toBe([]);
});
