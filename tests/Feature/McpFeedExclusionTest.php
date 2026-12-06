<?php

declare(strict_types=1);

use App\Domain\Classification\Normalizer;
use App\Enums\MappingStatus;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Feed;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $this->media = Media::create(['slug' => 'vert', 'name' => 'Vert', 'website_url' => 'https://vert.example/']);
    $this->feed = $this->media->feeds()->create(['url' => 'https://vert.example/feed/']);
    Http::fake(['*' => Http::response('<rss version="2.0"><channel><title>Vert</title></channel></rss>', 200)]);
});

function vertArticle(Feed $feed, string $path, string $category = 'Climat'): Article
{
    $article = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => $path, 'url' => 'https://vert.example'.$path, 'title' => 'Un titre neutre', 'first_seen_at' => now()]);
    $article->categories()->create(['value' => $category, 'normalized_value' => (new Normalizer)->normalize($category)]);

    return $article;
}

describe('update-feed : chemins exclus', function (): void {
    it('essaie sans rien écrire et dit combien d’articles déjà collectés répondent, puis écrit et note au journal', function (): void {
        vertArticle($this->feed, '/en/the-news/');
        vertArticle($this->feed, '/les-nouvelles/');
        $args = ['feed_id' => $this->feed->id, 'excluded_paths' => ['/en/']];

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, $args)
            ->assertOk()->assertSee('"applied":false')->assertSee('"already_collected_matching_excluded_paths":1');
        expect($this->feed->refresh()->excluded_paths)->toBeNull()->and(AdminChange::count())->toBe(0);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, $args + ['apply' => true])
            ->assertOk()->assertSee('"applied":true');
        expect($this->feed->refresh()->excluded_paths)->toBe(['/en/'])
            ->and(AdminChange::where('action', 'feed.update')->sole()->after)->toMatchArray(['excluded_paths' => ['/en/']]);
    });

    it('vide la liste avec une liste vide', function (): void {
        $this->feed->update(['excluded_paths' => ['/en/']]);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $this->feed->id, 'excluded_paths' => [], 'apply' => true])->assertOk();

        expect($this->feed->refresh()->excluded_paths)->toBeNull();
    });

    it('refuse une expression régulière ou une adresse complète', function (string $path): void {
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $this->feed->id, 'excluded_paths' => [$path], 'apply' => true])
            ->assertSee('n’est pas un début de chemin');

        expect($this->feed->refresh()->excluded_paths)->toBeNull();
    })->with(['/(a+)+$', 'https://vert.example/en/', 'en']);
});

describe('add-feed : chemins exclus', function (): void {
    it('ajoute un flux avec ses chemins exclus', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\AddFeedTool::class, ['media' => 'vert', 'url' => 'https://vert.example/autre.xml', 'excluded_paths' => ['/EN/', '/es/'], 'apply' => true])
            ->assertOk()->assertSee('"applied":true');

        expect(Feed::where('url', 'https://vert.example/autre.xml')->sole()->excluded_paths)->toBe(['/en/', '/es/']);
    });
});

describe('review-mappings : hors sélection', function (): void {
    it('met une catégorie hors sélection, après essai, et reclasse ses articles', function (): void {
        $article = vertArticle($this->feed, '/soutenez-vert/', 'Vert vous parle');
        $mapping = CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Vert vous parle', 'normalized_value' => 'vert vous parle', 'theme' => 'medias-et-numerique', 'status' => MappingStatus::Validated, 'articles_count' => 1]);
        $args = ['decisions' => [['mapping_id' => $mapping->id, 'action' => 'exclude']]];

        AdminServer::actingAs($this->admin)->tool(Tools\ReviewMappingsTool::class, $args)
            ->assertOk()->assertSee('"applied":false')->assertSee('"excluded":1');
        expect($mapping->refresh()->status)->toBe(MappingStatus::Validated);

        AdminServer::actingAs($this->admin)->tool(Tools\ReviewMappingsTool::class, $args + ['apply' => true])->assertOk();
        expect($mapping->refresh()->status)->toBe(MappingStatus::Excluded)
            ->and($article->refresh()->in_excluded_category)->toBeTrue()
            ->and(AdminChange::where('action', 'mapping.exclude')->exists())->toBeTrue();

        AdminServer::actingAs($this->admin)->tool(Tools\MediaMappingsTool::class, ['media' => 'vert', 'status' => 'excluded'])
            ->assertOk()->assertSee('Vert vous parle')->assertSee('"status":"excluded"');
    });
});
