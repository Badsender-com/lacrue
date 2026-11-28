<?php

declare(strict_types=1);

use App\Enums\ContentFormat;
use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Enums\LinkKind;
use App\Enums\Paywalled;
use App\Enums\SubscriberMediaMode;
use App\Models\Article;
use App\Models\ClickCount;
use App\Models\Edition;
use App\Models\Feed;
use App\Models\Link;
use App\Models\Media;
use App\Models\ProjectMessage;
use App\Models\Subscriber;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

function makeMedia(string $slug = 'basta'): Media
{
    return Media::create(['slug' => $slug, 'name' => ucfirst($slug), 'website_url' => "https://{$slug}.example"]);
}

function makeArticle(Media $media, string $guid = 'guid-1'): Article
{
    $feed = $media->feeds()->first() ?? $media->feeds()->create(['url' => "https://{$media->slug}.example/feed"]);

    return Article::create([
        'media_id' => $media->id,
        'feed_id' => $feed->id,
        'guid' => $guid,
        'url' => "https://{$media->slug}.example/{$guid}",
        'title' => 'Un titre',
        'first_seen_at' => now(),
    ]);
}

function makeSubscriber(string $email = 'lecteur@example.org'): Subscriber
{
    return Subscriber::create([
        'email' => $email,
        'preferences_key' => bin2hex(random_bytes(32)),
        'subscribed_at' => now(),
    ]);
}

it('crée toutes les tables du modèle de données', function (string $table): void {
    expect(Schema::hasTable($table))->toBeTrue();
})->with([
    'media', 'media_themes', 'feeds', 'feed_fetches', 'articles', 'article_categories',
    'article_themes', 'article_places', 'category_mappings', 'subscribers',
    'subscriber_preferences', 'subscriber_media', 'editions', 'edition_items',
    'media_exposures', 'links', 'click_counts', 'project_messages', 'project_message_deliveries',
    'media_monthly_stats',
]);

it('ne garde aucune colonne d’abonné dans la mesure des clics', function (string $table): void {
    $columns = Schema::getColumnListing($table);

    expect(collect($columns)->filter(fn (string $c): bool => str_contains($c, 'subscriber') || str_contains($c, 'ip')))
        ->toBeEmpty();
})->with(['links', 'click_counts', 'media_monthly_stats']);

it('refuse deux articles avec le même guid pour un même média', function (): void {
    $media = makeMedia();
    makeArticle($media, 'meme-guid');

    expect(fn () => makeArticle($media, 'meme-guid'))->toThrow(QueryException::class);
});

it('accepte le même guid pour deux médias différents', function (): void {
    makeArticle(makeMedia('basta'), 'meme-guid');
    makeArticle(makeMedia('reporterre'), 'meme-guid');

    expect(Article::count())->toBe(2);
});

it('applique les valeurs par défaut et les conversions d’un article', function (): void {
    $article = makeArticle(makeMedia())->refresh();

    expect($article->format)->toBe(ContentFormat::Article)
        ->and($article->paywalled)->toBe(Paywalled::Unknown)
        ->and($article->is_investigation)->toBeFalse()
        ->and($article->media->slug)->toBe('basta')
        ->and($article->feed)->toBeInstanceOf(Feed::class);
});

it('refuse deux éditions prévues à la même heure pour un abonné', function (): void {
    $subscriber = makeSubscriber();
    $at = now()->startOfMinute();
    $edition = ['scheduled_for' => $at, 'period_start' => $at->copy()->subDay(), 'period_end' => $at];

    $subscriber->editions()->create($edition);

    expect(fn () => $subscriber->editions()->create($edition))->toThrow(QueryException::class);
});

it('supprime toutes les données d’un abonné, et rien que les siennes', function (): void {
    $media = makeMedia();
    $article = makeArticle($media);
    $subscriber = makeSubscriber();
    $other = makeSubscriber('autre@example.org');

    $subscriber->preferences()->create([
        'frequency' => Frequency::Daily,
        'send_times' => ['07:00'],
        'themes' => ['ecologie-et-climat'],
        'countries' => ['FR'],
        'regions' => [],
        'formats' => ['article'],
    ]);
    $subscriber->mediaChoices()->create(['media_id' => $media->id, 'mode' => SubscriberMediaMode::Priority]);
    $edition = $subscriber->editions()->create([
        'scheduled_for' => now(), 'period_start' => now()->subDay(), 'period_end' => now(),
        'status' => EditionStatus::Sent,
    ]);
    $edition->items()->create(['article_id' => $article->id, 'section' => 'ecologie-et-climat', 'position' => 1]);
    $message = ProjectMessage::create(['body' => 'Bonjour', 'is_active' => true]);
    $message->deliveries()->create(['subscriber_id' => $subscriber->id, 'delivered_at' => now()]);
    Link::create(['code' => 'abc123', 'kind' => LinkKind::Article, 'media_id' => $media->id,
        'article_id' => $article->id, 'valid_on' => today(), 'target_url' => $article->url]);
    ClickCount::create(['media_id' => $media->id, 'date' => today(), 'clicks' => 3]);

    $subscriber->delete();

    foreach (['subscriber_preferences', 'subscriber_media', 'editions', 'edition_items', 'project_message_deliveries'] as $table) {
        expect(DB::table($table)->count())->toBe(0, $table);
    }
    expect(Subscriber::find($other->id))->not->toBeNull()
        ->and(Link::count())->toBe(1)
        ->and(ClickCount::first()?->clicks)->toBe(3)
        ->and(Edition::count())->toBe(0);
});

it('relit les réglages d’un abonné avec leurs types', function (): void {
    $subscriber = makeSubscriber();
    $subscriber->preferences()->create([
        'frequency' => Frequency::TwiceDaily,
        'send_times' => ['07:00', '18:30'],
        'themes' => ['luttes-et-mouvements', 'politique-et-institutions'],
        'countries' => ['FR'],
        'regions' => ['auvergne-rhone-alpes'],
        'formats' => ['article', 'video'],
        'max_items' => 10,
    ]);

    $preferences = $subscriber->refresh()->preferences;

    expect($preferences?->frequency)->toBe(Frequency::TwiceDaily)
        ->and($preferences?->send_times)->toBe(['07:00', '18:30'])
        ->and($preferences?->themes)->toBe(['luttes-et-mouvements', 'politique-et-institutions'])
        ->and($preferences?->exclude_paywalled)->toBeFalse()
        ->and($preferences?->max_items)->toBe(10);
});
