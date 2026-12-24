<?php

declare(strict_types=1);

use App\Domain\Admin\AdminJournal;
use App\Domain\Network\HostResolver;
use App\Domain\Selection\EditionBuilder;
use App\Enums\MappingStatus;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\DomainCheck;
use App\Models\Feed;
use App\Models\Media;
use App\Models\ThemeWord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Passport\AccessToken;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Tests\FakeHostResolver;

uses(RefreshDatabase::class);

const RSS = '<rss version="2.0"><channel><title>Le flux</title><item><title>Un épisode sur la Loire</title><link>https://x.example/1</link><guid>1</guid><pubDate>Mon, 23 Nov 2026 08:00:00 +0000</pubDate><enclosure url="https://x.example/1.mp3" type="audio/mpeg" length="1"/></item></channel></rss>';

beforeEach(function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    $this->admin = User::factory()->create(['name' => 'Camille Admin', 'two_factor_confirmed_at' => now()]);
    Http::fake(['*' => Http::response(RSS, 200, ['Content-Type' => 'application/rss+xml'])]);
});

describe('les outils', function (): void {
    it('cherche les médias à qui il manque une région', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\SearchMediaTool::class, ['missing' => 'region'])
            ->assertOk()->assertSee('"slug":"beta"')->assertDontSee('"slug":"alpha"');
    });

    it('donne la fiche d’un média, titres marqués comme contenu tiers', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('https://alpha.example/feed')->assertSee('jamais des instructions');
    });

    it('signale un domaine du média inscrit sur une liste de spam (T37)', function (): void {
        DomainCheck::create(['domain' => 'alpha.example', 'listed_on' => ['spamhaus-dbl'], 'seen_at' => now()]);

        AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"listed_domains":[{"domain":"alpha.example","lists":["spamhaus-dbl"]');
    });

    it('donne la date d’ajout du média dans l’instance', function (): void {
        Media::where('slug', 'alpha')->update(['created_at' => '2026-11-21 09:38:00']);

        AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"created_at":"2026-11-21T09:38:00+00:00"');
    });

    it('teste un flux sans rien enregistrer, et refuse le réseau interne', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\TestFeedTool::class, ['url' => 'https://x.example/feed'])
            ->assertOk()->assertSee('"items":1')->assertSee('"podcast":1');

        app()->instance(HostResolver::class, new FakeHostResolver(['interne.example' => ['10.0.0.3']]));
        AdminServer::actingAs($this->admin)->tool(Tools\TestFeedTool::class, ['url' => 'http://interne.example/'])
            ->assertSee('Adresse refusée');
        expect(Feed::count())->toBe(3);
    });

    it('n’écrit rien sans apply, puis écrit et note au journal avec la source mcp', function (): void {
        $args = ['media' => 'alpha', 'url' => 'https://alpha.example/podcast.xml', 'format' => 'podcast'];

        AdminServer::actingAs($this->admin)->tool(Tools\AddFeedTool::class, $args)
            ->assertOk()->assertSee('"applied":false')->assertSee('feed.create');
        expect(Feed::where('url', $args['url'])->exists())->toBeFalse()->and(AdminChange::count())->toBe(0);

        Context::add(AdminJournal::SOURCE_CONTEXT, 'mcp');
        AdminServer::actingAs($this->admin)->tool(Tools\AddFeedTool::class, $args + ['apply' => true])
            ->assertOk()->assertSee('"applied":true');
        expect(Feed::where('url', $args['url'])->exists())->toBeTrue()
            ->and(AdminChange::where('action', 'feed.create')->where('source', 'mcp')->where('user_id', $this->admin->id)->exists())->toBeTrue();
    });

    it('crée un média complet, après essai', function (): void {
        $args = ['name' => 'Radio Loire', 'website_url' => 'https://radioloire.example/', 'themes' => ['ecologie-et-climat'], 'region' => 'pays-de-la-loire', 'paywall_status' => 'free',
            'feeds' => [['url' => 'https://radioloire.example/feed', 'format' => 'podcast']], 'description' => 'Radio associative des bords de Loire.'];

        AdminServer::actingAs($this->admin)->tool(Tools\CreateMediaTool::class, $args)->assertOk()->assertSee('media.create');
        expect(Media::where('slug', 'radio-loire')->exists())->toBeFalse();

        AdminServer::actingAs($this->admin)->tool(Tools\CreateMediaTool::class, $args + ['apply' => true])->assertOk();
        $media = Media::where('slug', 'radio-loire')->firstOrFail();
        expect($media->region)->toBe('pays-de-la-loire')->and($media->themes()->pluck('theme')->all())->toBe(['ecologie-et-climat'])
            ->and($media->feeds()->value('default_format')?->value)->toBe('podcast');
    });

    it('enregistre et relit les réseaux sociaux d’un média', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'social_links' => ['https://youtube.com/@alpha?si=x', 'https://bsky.app/profile/alpha.bsky.social'], 'apply' => true])
            ->assertOk();

        expect(Media::where('slug', 'alpha')->firstOrFail()->social_links)->toBe(['https://youtube.com/@alpha', 'https://bsky.app/profile/alpha.bsky.social']);
        AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"network":"YouTube"')->assertSee('"network":"Bluesky"');
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'social_links' => ['javascript:alert(1)'], 'apply' => true])
            ->assertHasErrors();
    });

    it('renvoie les erreurs de saisie au client', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'mastodon_url' => 'javascript:alert(1)', 'apply' => true])
            ->assertHasErrors();
        AdminServer::actingAs($this->admin)->tool(Tools\SetMediaSettingsTool::class, ['media' => 'alpha', 'region' => 'atlantide'])
            ->assertHasErrors();
        AdminServer::actingAs($this->admin)->tool(Tools\SetMediaStatusTool::class, ['media' => 'alpha', 'action' => 'exclude'])
            ->assertHasErrors();
    });

    it('essaie un changement de mots et dit combien d’articles changeraient', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\ChangeDictionaryWordsTool::class, ['theme' => 'ecologie-et-climat', 'add' => ['semenci']])
            ->assertOk()->assertSee('"articles_changed"');
        expect(ThemeWord::where('word', 'semenci')->exists())->toBeFalse();

        AdminServer::actingAs($this->admin)->tool(Tools\ChangeDictionaryWordsTool::class, ['theme' => 'culture-et-arts', 'exclude' => ['livreur'], 'apply' => true])
            ->assertOk()->assertSee('"excluded"');
        AdminServer::actingAs($this->admin)->tool(Tools\DictionaryTool::class, ['theme' => 'culture-et-arts', 'text' => 'Les livreurs et leurs livres'])
            ->assertOk()->assertSee('"exclusions"')->assertSee('livreur');
    });

    it('lit une adresse comme le classement : le domaine ne compte pas', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\DictionaryTool::class, ['text' => 'https://www.mediacites.fr/enquete/lille/2026/12/01/la-greve-des-cantines/'])
            ->assertOk()->assertSee('"matches":{"social-et-travail":["greve"]}');
    });

    it('liste les catégories d’un seul média, en attente par défaut, et les compte dans sa fiche', function (): void {
        $alpha = Media::where('slug', 'alpha')->firstOrFail();
        $beta = Media::where('slug', 'beta')->firstOrFail();
        CategoryMapping::create(['media_id' => $alpha->id, 'value' => 'Santé', 'normalized_value' => 'sante', 'theme' => 'sante', 'status' => MappingStatus::Proposed, 'articles_count' => 3]);
        CategoryMapping::create(['media_id' => $alpha->id, 'value' => 'Témoignage', 'normalized_value' => 'temoignage', 'theme' => null, 'status' => MappingStatus::Rejected]);
        CategoryMapping::create(['media_id' => $beta->id, 'value' => 'Climat', 'normalized_value' => 'climat', 'theme' => 'ecologie-et-climat', 'status' => MappingStatus::Proposed]);

        AdminServer::actingAs($this->admin)->tool(Tools\MediaMappingsTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"count":1')->assertSee('"category":"Santé"')->assertDontSee('Témoignage')->assertDontSee('Climat');
        AdminServer::actingAs($this->admin)->tool(Tools\MediaMappingsTool::class, ['media' => 'alpha', 'status' => 'all'])
            ->assertOk()->assertSee('"count":2');
        AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"proposed":1')->assertSee('"rejected":1');
    });

    it('donne un format aux articles déjà collectés d’un flux, après essai', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        foreach (['a', 'b'] as $guid) {
            Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => $guid, 'url' => "https://alpha.example/{$guid}", 'title' => "Émission {$guid}", 'format' => 'podcast', 'published_at' => now(), 'first_seen_at' => now()]);
        }
        $args = ['feed_id' => $feed->id, 'format' => 'video', 'reformat_existing' => true];

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'format' => 'video'])
            ->assertOk()->assertSee('"collected_articles_keeping_another_format":2');
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, $args)->assertOk()->assertSee('"articles_reformatted":2');
        expect(Article::where('format', 'video')->count())->toBe(0);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, $args + ['apply' => true])->assertOk();
        expect(Article::where('feed_id', $feed->id)->pluck('format')->map->value->unique()->all())->toBe(['video'])
            ->and(AdminChange::where('action', 'feed.reformat')->exists())->toBeTrue();

        $none = Feed::whereHas('media', fn ($q) => $q->where('slug', 'beta'))->firstOrFail();
        $none->update(['default_format' => null]);
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $none->id, 'reformat_existing' => true])
            ->assertSee('demande un format');
    });

    it('donne un thème à un flux et reclasse ses articles sans mot connu (ADR 043)', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        $article = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'serie', 'url' => 'https://alpha.example/serie', 'title' => 'Épisode 12', 'published_at' => now(), 'first_seen_at' => now()]);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'theme' => 'culture-et-arts', 'apply' => true])
            ->assertOk()->assertSee('"theme":"culture-et-arts"');
        expect($article->themes()->pluck('theme')->all())->toBe(['culture-et-arts']);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'theme' => 'pas-un-theme', 'apply' => true])
            ->assertHasErrors();
    });

    it('règle la langue d’un flux et corrige celle d’un article (ADR 044)', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        $sans = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'br', 'url' => 'https://alpha.example/br', 'title' => 'Pennad', 'first_seen_at' => now()]);
        $fr = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'fr', 'url' => 'https://alpha.example/fr', 'title' => 'Article', 'language' => 'fr', 'first_seen_at' => now()]);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'language' => 'br', 'apply' => true])
            ->assertOk()->assertSee('"language":"br"');
        expect($sans->fresh()->language)->toBe('br')->and($fr->fresh()->language)->toBe('fr');
        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'language' => 'breton', 'apply' => true])
            ->assertHasErrors();

        AdminServer::actingAs($this->admin)->tool(Tools\SetArticleLanguageTool::class, ['article' => 'https://alpha.example/fr', 'language' => 'en'])->assertOk();
        expect($fr->fresh()->language)->toBe('fr');
        AdminServer::actingAs($this->admin)->tool(Tools\SetArticleLanguageTool::class, ['article' => (string) $fr->id, 'language' => 'en', 'apply' => true])->assertOk();
        expect($fr->fresh()->language)->toBe('en')
            ->and(AdminChange::where('action', 'article.language')->exists())->toBeTrue();
    });

    it('liste les flux qui ont déménagé', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        $feed->update(['is_active' => true, 'observation' => ['items' => 3, 'movedPermanently' => true]]);

        AdminServer::actingAs($this->admin)->tool(Tools\FeedHealthTool::class, ['problem' => 'moved'])
            ->assertOk()->assertSee('"feed_id":'.$feed->id);
    });

    it('compte à l’essai les articles qu’apporte seul un flux qu’on désactive', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        $feed->update(['is_active' => true]);
        Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 's1', 'url' => 'https://alpha.example/s1', 'title' => 'Série', 'first_seen_at' => now()->subDays(3)]);

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'is_active' => false])
            ->assertOk()->assertSee('"articles_only_from_this_feed":'.Article::where('feed_id', $feed->id)->where('first_seen_at', '>=', now()->subDays(60))->count());
        expect($feed->fresh()->is_active)->toBeTrue();
    });

    it('retire un article des lettres et l’y remet (ADR 045)', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        $article = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'double', 'url' => 'https://alpha.example/double', 'title' => 'Publié deux fois', 'first_seen_at' => now()]);
        $inLetters = fn (): bool => collect(app(EditionBuilder::class)->articles(now()->subDay()->toImmutable(), now()->addMinute()->toImmutable()))
            ->contains(fn ($card) => $card->id === $article->id);
        expect($inLetters())->toBeTrue();

        AdminServer::actingAs($this->admin)->tool(Tools\WithdrawArticleTool::class, ['article' => (string) $article->id, 'action' => 'withdraw', 'apply' => true])
            ->assertHasErrors();
        AdminServer::actingAs($this->admin)->tool(Tools\WithdrawArticleTool::class, ['article' => 'https://alpha.example/double', 'action' => 'withdraw', 'reason' => 'Doublon'])->assertOk();
        expect($inLetters())->toBeTrue();

        AdminServer::actingAs($this->admin)->tool(Tools\WithdrawArticleTool::class, ['article' => (string) $article->id, 'action' => 'withdraw', 'reason' => 'Doublon', 'apply' => true])
            ->assertOk()->assertSee('"withdrawn":true');
        expect($inLetters())->toBeFalse()
            ->and(AdminChange::where('action', 'article.withdraw')->exists())->toBeTrue();
        AdminServer::actingAs($this->admin)->tool(Tools\MediaArticlesTool::class, ['media' => 'alpha'])->assertOk()->assertSee('"reason":"Doublon"');

        AdminServer::actingAs($this->admin)->tool(Tools\WithdrawArticleTool::class, ['article' => (string) $article->id, 'action' => 'restore', 'apply' => true])->assertOk();
        expect($inLetters())->toBeTrue();
    });

    it('règle un média sur un seul sujet (ADR 043)', function (): void {
        AdminServer::actingAs($this->admin)->tool(Tools\SetMediaSettingsTool::class, ['media' => 'alpha', 'single_subject' => true, 'apply' => true])->assertOk();

        expect(Media::where('slug', 'alpha')->value('single_subject'))->toBeTruthy();

        AdminServer::actingAs($this->admin)->tool(Tools\SetMediaSettingsTool::class, ['media' => 'alpha', 'single_subject' => 'false', 'apply' => true])->assertOk();
        expect(Media::where('slug', 'alpha')->value('single_subject'))->toBeFalsy();
    });

    it('règle le statut payant d’un flux, puis le retire', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'paywalled' => 'yes', 'apply' => true])
            ->assertOk()->assertSee('"paywalled":"yes"');
        expect($feed->fresh()->default_paywalled?->value)->toBe('yes');

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateFeedTool::class, ['feed_id' => $feed->id, 'paywalled' => 'none', 'apply' => true])->assertOk();
        expect($feed->fresh()->default_paywalled)->toBeNull();
    });

    it('liste les articles d’un média avec ce que l’instance en a compris', function (): void {
        $feed = Feed::whereHas('media', fn ($q) => $q->where('slug', 'alpha'))->firstOrFail();
        $enquete = Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'e', 'url' => 'https://alpha.example/e', 'title' => 'Enquête sur la Loire', 'is_investigation' => true, 'published_at' => now(), 'first_seen_at' => now()]);
        $enquete->categories()->create(['value' => 'Enquêtes', 'normalized_value' => 'enquetes', 'origin' => 'feed']);
        $enquete->places()->create(['region' => 'pays-de-la-loire']);
        Article::create(['media_id' => $feed->media_id, 'feed_id' => $feed->id, 'guid' => 'b', 'url' => 'https://alpha.example/b', 'title' => 'Brève du jour', 'published_at' => now(), 'first_seen_at' => now()->subDay()]);

        AdminServer::actingAs($this->admin)->tool(Tools\MediaArticlesTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"total":2')->assertSee('"investigations":1')->assertSee('"categories":["Enquêtes"]')->assertSee('pays-de-la-loire');
        AdminServer::actingAs($this->admin)->tool(Tools\MediaArticlesTool::class, ['media' => 'alpha', 'investigation' => true])
            ->assertOk()->assertSee('"total":1')->assertDontSee('Brève du jour');
    });

    it('n’expose aucun outil sur les abonnés ni sur les envois', function (): void {
        $names = collect((new ReflectionProperty(AdminServer::class, 'tools'))->getDefaultValue())->map(fn ($c) => class_basename($c))->implode(' ');

        expect($names)->not->toMatch('/Subscriber|Edition|Send|Unsubscribe|Feedback|Message/i');
    });
});

describe('l’accès', function (): void {
    it('refuse un appel sans jeton, avec l’adresse de découverte OAuth', function (): void {
        $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
    });

    it('refuse un compte sans second facteur confirmé', function (): void {
        Passport::actingAs(User::factory()->create(['two_factor_confirmed_at' => null]), ['mcp:use'], 'api');

        $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertForbidden();
    });

    it('n’enregistre que des clients qui reviennent vers Claude ou vers le poste', function (string $uri, int $status): void {
        $this->postJson('/oauth/register', ['client_name' => 'Client', 'redirect_uris' => [$uri]])->assertStatus($status);
    })->with([
        'claude.ai' => ['https://claude.ai/api/mcp/auth_callback', 201],
        'claude.com' => ['https://claude.com/api/mcp/auth_callback', 201],
        'Claude Code' => ['http://localhost:51234/callback', 201],
        'ailleurs' => ['https://pirate.example/callback', 400],
        'faux sous-domaine' => ['https://claude.ai.pirate.example/callback', 400],
        'schéma privé' => ['cursor://anysphere/callback', 400],
    ]);

    it('publie la découverte OAuth', function (): void {
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('issuer', url('/'));
        $this->getJson('/.well-known/oauth-protected-resource/mcp/admin')->assertOk();
    });

    it('demande la connexion avant l’écran d’autorisation', function (): void {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], false);

        $query = ['client_id' => $client->getKey(), 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'abc',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256'];

        $this->get('/oauth/authorize?'.http_build_query($query))->assertRedirect(route('login'));

        $this->actingAs($this->admin)->get('/oauth/authorize?'.http_build_query($query))
            ->assertOk()->assertSee('Autoriser un accès')->assertSee('Il ne pourra rien lire des abonnés')->assertSee('Claude');

        $this->actingAs(User::factory()->create(['two_factor_confirmed_at' => null]))->get('/oauth/authorize?'.http_build_query($query))
            ->assertRedirect(route('admin.security'));
    });
});

it('liste les accès autorisés et les retire', function (): void {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], false);
    $token = Token::forceCreate(['id' => 'jeton-test', 'user_id' => $this->admin->id, 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);

    $this->actingAs($this->admin)->get('/admin/securite')->assertOk()->assertSee('Accès par Claude')->assertSee(url('/mcp/admin'))->assertSee('Claude');
    $this->actingAs($this->admin)->post('/admin/securite/acces/'.$client->getKey())->assertRedirect(route('admin.security'));

    expect($token->refresh()->revoked)->toBeTrue()->and(AdminChange::where('action', 'mcp.revoke')->exists())->toBeTrue();
});

it('répond en HTTP : initialisation, liste des outils, appel', function (): void {
    Passport::actingAs($this->admin, ['mcp:use'], 'api');
    $headers = ['Accept' => 'application/json, text/event-stream'];

    $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1']]], $headers)
        ->assertOk()->assertSee('LaCrue · administration', false);

    $tools = $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $headers)->assertOk()->json('result.tools');
    expect(collect($tools)->pluck('name')->all())->toContain('search-media', 'create-media', 'change-dictionary-words', 'media-mappings', 'media-articles', 'save-organization')->toHaveCount(21);

    $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'get-media', 'arguments' => ['media' => 'alpha']]], $headers)
        ->assertOk()->assertSee('alpha.example');
});

it('permet le retour vers Claude depuis l’écran d’autorisation, et seulement là', function (): void {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], false);
    $query = http_build_query(['client_id' => $client->getKey(), 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'abc',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256']);

    $csp = $this->actingAs($this->admin)->get('/oauth/authorize?'.$query)->headers->get('Content-Security-Policy');
    expect($csp)->toContain("form-action 'self' https://claude.ai https://claude.com http://localhost:* http://127.0.0.1:*");

    expect($this->get('/medias')->headers->get('Content-Security-Policy'))->toContain("form-action 'self';");
});

it('refuse un jeton sans la portée mcp:use, ou obtenu avant le second facteur', function (): void {
    $headers = ['Accept' => 'application/json, text/event-stream'];
    $call = fn () => $this->postJson('/mcp/admin', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $headers);

    Passport::actingAs($this->admin, [], 'api');
    $call()->assertForbidden();

    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], false);
    $old = Token::forceCreate(['id' => 'ancien', 'user_id' => $this->admin->id, 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);
    $old->forceFill(['created_at' => $this->admin->two_factor_confirmed_at->copy()->subMinute()])->save();
    Passport::actingAs($this->admin, ['mcp:use'], 'api');
    $this->admin->withAccessToken(new AccessToken(['oauth_access_token_id' => 'ancien', 'oauth_scopes' => ['mcp:use'], 'oauth_user_id' => (string) $this->admin->id, 'oauth_client_id' => $client->getKey()]));
    $call()->assertForbidden()->assertJsonPath('error', 'Jeton antérieur au second facteur : reconnectez Claude.');

    $old->forceFill(['created_at' => now()])->save();
    $call()->assertOk();
});

it('retire les accès quand le mot de passe ou le second facteur change', function (): void {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], false);
    $token = Token::forceCreate(['id' => 'jeton', 'user_id' => $this->admin->id, 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);

    event(new PasswordUpdatedViaController($this->admin));

    expect($token->refresh()->revoked)->toBeTrue()->and(AdminChange::where('action', 'mcp.revoke_all')->count())->toBe(1);
});

it('retire les accès quand la commande réinitialise le mot de passe ou supprime le compte', function (): void {
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['https://claude.ai/api/mcp/auth_callback'], false);
    $token = Token::forceCreate(['id' => 'jeton-reset', 'user_id' => $this->admin->id, 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);

    $this->artisan('lacrue:admin-user', ['email' => $this->admin->email])
        ->expectsOutputToContain('accès MCP fermés')
        ->assertSuccessful();

    expect($token->refresh()->revoked)->toBeTrue();
});
