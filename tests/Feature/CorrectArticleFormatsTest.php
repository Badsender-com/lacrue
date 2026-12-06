<?php

declare(strict_types=1);

use App\Enums\ContentFormat;
use App\Models\Article;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function formatArticle(Feed $feed, string $guid, string $url, ContentFormat $format, ?string $excerpt = 'Un extrait.', array $categories = []): Article
{
    $article = Article::create([
        'media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => $guid, 'url' => $url, 'title' => 'Un titre',
        'excerpt' => $excerpt, 'format' => $format, 'first_seen_at' => now(),
    ]);
    foreach ($categories as $value) {
        $article->categories()->create(['value' => $value, 'normalized_value' => mb_strtolower($value)]);
    }

    return $article;
}

it('corrige une fois les formats lus dans le titre de l’adresse ou tirés d’une vidéo jointe à un article', function (): void {
    $media = Media::create(['slug' => 'vert', 'name' => 'Vert', 'website_url' => 'https://vert.example/']);
    $articles = $media->feeds()->create(['url' => 'https://vert.example/feed/']);
    $videos = $media->feeds()->create(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=x', 'default_format' => ContentFormat::Video]);

    $co2 = formatArticle($articles, 'a', 'https://vert.example/climat/les-emissions-de-co2-repartent', ContentFormat::Podcast);
    $campaign = formatArticle($articles, 'b', 'https://vert.example/vert-vous-parle/vert-se-plie-en-quatre', ContentFormat::Video);
    $episode = formatArticle($articles, 'c', 'https://vert.example/podcasts/episode-12', ContentFormat::Podcast);
    $audio = formatArticle($articles, 'd', 'https://vert.example/climat/la-crue-racontee', ContentFormat::Podcast);
    $category = formatArticle($articles, 'e', 'https://vert.example/climat/la-video-du-jour', ContentFormat::Video, categories: ['Vidéos']);
    $silent = formatArticle($articles, 'f', 'https://vert.example/climat/sans-texte', ContentFormat::Video, excerpt: null);
    $youtube = formatArticle($videos, 'g', 'https://www.youtube.com/watch?v=abc', ContentFormat::Video);

    $migration = require database_path('migrations/2026_12_06_000033_correct_misread_article_formats.php');
    $migration->up();
    $migration->up();

    expect($co2->fresh()->format)->toBe(ContentFormat::Article)
        ->and($campaign->fresh()->format)->toBe(ContentFormat::Article)
        ->and($episode->fresh()->format)->toBe(ContentFormat::Podcast)
        ->and($audio->fresh()->format)->toBe(ContentFormat::Podcast)
        ->and($category->fresh()->format)->toBe(ContentFormat::Video)
        ->and($silent->fresh()->format)->toBe(ContentFormat::Video)
        ->and($youtube->fresh()->format)->toBe(ContentFormat::Video);
});
