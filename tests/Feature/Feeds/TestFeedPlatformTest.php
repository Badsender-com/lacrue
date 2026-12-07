<?php

declare(strict_types=1);

use App\Domain\Feeds\FeedPlatform;
use App\Domain\Feeds\FeedTester;
use App\Enums\ContentFormat;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools\TestFeedTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const YOUTUBE_FEED_URL = 'https://www.youtube.com/feeds/videos.xml?channel_id=UCexemple';

it('dit la plateforme d’un flux YouTube et compte ses éléments comme des vidéos', function (): void {
    Http::fake(['*' => Http::response(feedFixture('youtube.xml'), 200, ['Content-Type' => 'application/atom+xml'])]);

    $result = app(FeedTester::class)->test(YOUTUBE_FEED_URL);

    expect($result['ok'])->toBeTrue()
        ->and($result['platform'])->toBe('YouTube')
        ->and($result['suggested_format'])->toBe('video')
        ->and($result['formats'])->toBe(['video' => 1]);
});

it('le dit aussi par l’outil MCP test-feed', function (): void {
    Http::fake(['*' => Http::response(feedFixture('youtube.xml'), 200, ['Content-Type' => 'application/atom+xml'])]);
    $admin = User::factory()->create(['two_factor_confirmed_at' => now()]);

    AdminServer::actingAs($admin)->tool(TestFeedTool::class, ['url' => YOUTUBE_FEED_URL])
        ->assertOk()
        ->assertSee('"platform":"YouTube"')
        ->assertSee('"suggested_format":"video"')
        ->assertSee('"video":1')
        ->assertDontSee('"article":1');
});

it('ne propose rien pour un flux d’articles ordinaire', function (): void {
    Http::fake(['*' => Http::response(feedFixture('wordpress.xml'), 200, ['Content-Type' => 'application/rss+xml'])]);

    $result = app(FeedTester::class)->test('https://courrier-vallees.example/feed/');

    expect($result['platform'])->toBeNull()
        ->and($result['suggested_format'])->toBeNull()
        ->and($result['formats'])->toBe(['article' => 2, 'podcast' => 1]);
});

it('dit la plateforme même quand le flux est illisible', function (): void {
    Http::fake(['*' => Http::response('', 404)]);

    $result = app(FeedTester::class)->test('https://feeds.soundcloud.com/users/soundcloud:users:1/sounds.rss');

    expect($result['ok'])->toBeFalse()
        ->and($result['platform'])->toBe('SoundCloud')
        ->and($result['suggested_format'])->toBe('podcast');
});

it('donne le format des plateformes de vidéo et de son, rien pour les lettres', function (): void {
    expect(FeedPlatform::format('https://vimeo.com/channels/x/videos/rss'))->toBe(ContentFormat::Video)
        ->and(FeedPlatform::format('https://feed.ausha.co/abc'))->toBe(ContentFormat::Podcast)
        ->and(FeedPlatform::format('https://exemple.substack.com/feed'))->toBeNull()
        ->and(FeedPlatform::format('https://journal.example/feed'))->toBeNull()
        ->and(FeedPlatform::format(null))->toBeNull();
});

it('refuse un flux dont aucun élément n’a de lien vers une page du site', function (): void {
    $url = 'https://api.podcasts.example/rss.xml';
    Http::fake([$url => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><title>Pagaille</title><item><title>Épisode 1</title><guid isPermaLink="false">ep1</guid><enclosure url="https://cdn.podcasts.example/ep1.mp3" type="audio/mpeg" length="1"/></item></channel></rss>')]);

    $result = app(FeedTester::class)->test($url);

    expect($result['ok'])->toBeFalse()
        ->and($result['items_without_link'])->toBe(1)
        ->and($result['error'])->toContain('lien');
});
