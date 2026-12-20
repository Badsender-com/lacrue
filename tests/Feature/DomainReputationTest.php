<?php

declare(strict_types=1);

use App\Domain\Reputation\DnsLookup;
use App\Domain\Selection\EditionBuilder;
use App\Mail\DomainReputationAlert;
use App\Models\Article;
use App\Models\DomainCheck;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

/** Résolveur des listes : réponses données à l'avance, panne simulée par null. */
final class ListsDns extends DnsLookup
{
    public int $queries = 0;

    /** @param  array<string, list<string>|null>  $answers */
    public function __construct(public array $answers = []) {}

    public function a(string $name): ?array
    {
        $this->queries++;

        return array_key_exists($name, $this->answers) ? $this->answers[$name] : [];
    }
}

function reputationMedia(string $slug, array $attributes = []): Media
{
    $media = Media::create(['slug' => $slug, 'name' => ucfirst($slug), 'website_url' => "https://www.{$slug}.example/"] + $attributes);
    $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);

    return $media;
}

function reputationArticle(Media $media, string $url): Article
{
    return Article::create([
        'media_id' => $media->id, 'feed_id' => $media->feeds()->first()->id, 'guid' => uniqid(), 'url' => $url,
        'title' => 'Un titre', 'excerpt' => 'Un extrait.', 'first_seen_at' => CarbonImmutable::now()->subHour(), 'published_at' => CarbonImmutable::now()->subHours(2),
    ]);
}

function lettersArticleUrls(): array
{
    $ids = array_map(static fn ($c): int => $c->id, app(EditionBuilder::class)->articles(CarbonImmutable::now()->subDays(3), CarbonImmutable::now()->addMinute()));

    return Article::query()->whereIn('id', $ids)->orderBy('id')->pluck('url')->all();
}

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-20 12:00:00');
    config(['lacrue.reputation.lists' => ['spamhaus-dbl', 'uribl']]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('retire des lettres les articles d’un domaine inscrit, et le note', function (): void {
    $sain = reputationMedia('sain');
    $pirate = reputationMedia('pirate');
    reputationArticle($sain, 'https://sain.example/a');
    reputationArticle($pirate, 'https://www.pirate.example/b');
    $this->app->instance(DnsLookup::class, new ListsDns(['pirate.example.dbl.spamhaus.org' => ['127.0.1.2']]));
    Log::spy();

    $this->artisan('lacrue:check-domains')->assertSuccessful();

    expect(DomainCheck::where('domain', 'pirate.example')->sole()->listed_on)->toBe(['spamhaus-dbl'])
        ->and(DomainCheck::where('domain', 'sain.example')->sole()->isListed())->toBeFalse()
        ->and(lettersArticleUrls())->toBe(['https://sain.example/a']);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $m, array $c): bool => ($c['domain'] ?? null) === 'pirate.example')->once();
});

it('envoie quand même quand une liste ne répond pas, et garde ce qu’elle disait avant', function (): void {
    $media = reputationMedia('flou');
    reputationArticle($media, 'https://flou.example/a');
    $this->app->instance(DnsLookup::class, new ListsDns(['flou.example.dbl.spamhaus.org' => ['127.255.255.254']]));

    $this->artisan('lacrue:check-domains')->assertSuccessful();

    $check = DomainCheck::where('domain', 'flou.example')->sole();
    expect($check->failed_at)->not->toBeNull()->and($check->checked_at)->toBeNull()
        ->and(lettersArticleUrls())->toBe(['https://flou.example/a']);

    // Inscrit auparavant : il reste écarté tant que la liste ne dit pas le contraire.
    $check->update(['listed_on' => ['spamhaus-dbl'], 'failed_at' => null]);
    $this->artisan('lacrue:check-domains')->assertSuccessful();
    expect(DomainCheck::where('domain', 'flou.example')->sole()->listed_on)->toBe(['spamhaus-dbl'])
        ->and(lettersArticleUrls())->toBe([]);
});

it('ne revérifie pas un domaine avant la fin de sa durée de cache', function (): void {
    reputationArticle(reputationMedia('calme'), 'https://calme.example/a');
    $dns = new ListsDns;
    $this->app->instance(DnsLookup::class, $dns);

    $this->artisan('lacrue:check-domains');
    $first = $dns->queries;
    $this->artisan('lacrue:check-domains');
    expect($first)->toBeGreaterThan(0)->and($dns->queries)->toBe($first);

    CarbonImmutable::setTestNow('2026-12-20 18:30:00');
    $this->artisan('lacrue:check-domains');
    expect($dns->queries)->toBeGreaterThan($first);
});

it('rend ses articles à un domaine sorti des listes', function (): void {
    reputationArticle(reputationMedia('repenti'), 'https://repenti.example/a');
    DomainCheck::create(['domain' => 'repenti.example', 'listed_on' => ['uribl'], 'listed_since' => now()->subDay(), 'checked_at' => now()->subDays(1), 'seen_at' => now()]);
    $this->app->instance(DnsLookup::class, new ListsDns);
    expect(lettersArticleUrls())->toBe([]);

    $this->artisan('lacrue:check-domains')->assertSuccessful();

    expect(DomainCheck::where('domain', 'repenti.example')->sole()->listed_since)->toBeNull()
        ->and(lettersArticleUrls())->toBe(['https://repenti.example/a']);
});

it('ne propose pas à la découverte un média dont l’infolettre est sur un domaine inscrit', function (): void {
    reputationMedia('bon', ['follow_status' => 'included', 'newsletter_url' => 'https://bon.example/lettre']);
    reputationMedia('mauvais', ['follow_status' => 'included', 'newsletter_url' => 'https://lettres.mauvais.example/inscription']);
    DomainCheck::create(['domain' => 'lettres.mauvais.example', 'listed_on' => ['spamhaus-dbl'], 'seen_at' => now()]);

    $ids = array_map(static fn ($o): int => $o->mediaId, app(EditionBuilder::class)->discoverable());

    expect(Media::whereIn('id', $ids)->pluck('slug')->all())->toBe(['bon']);
});

it('ne fait aucune requête sans liste configurée', function (): void {
    config(['lacrue.reputation.lists' => []]);
    reputationArticle(reputationMedia('seul'), 'https://seul.example/a');
    $dns = new ListsDns;
    $this->app->instance(DnsLookup::class, $dns);

    $this->artisan('lacrue:check-domains')->assertSuccessful();

    expect($dns->queries)->toBe(0)->and(DomainCheck::count())->toBe(0);
});

it('oublie les domaines vers lesquels plus rien ne renvoie', function (): void {
    DomainCheck::create(['domain' => 'ancien.example', 'seen_at' => now()->subDays(40)]);
    $this->app->instance(DnsLookup::class, new ListsDns);

    $this->artisan('lacrue:check-domains')->assertSuccessful();

    expect(DomainCheck::where('domain', 'ancien.example')->exists())->toBeFalse();
});

it('est planifiée toutes les heures', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('lacrue:check-domains');
});

it('montre à l’équipe les domaines inscrits, sur l’état des flux et sur la fiche', function (): void {
    $media = reputationMedia('pirate');
    DomainCheck::create(['domain' => 'pirate.example', 'listed_on' => ['spamhaus-dbl'], 'listed_since' => now(), 'seen_at' => now()]);

    $this->actingAs(adminUser())->get('/admin/flux')->assertOk()
        ->assertSee('Domaines inscrits sur une liste de spam')->assertSee('pirate.example (spamhaus-dbl')
        ->assertSee(route('admin.media.edit', $media).'#reputation', false);
    $this->actingAs(adminUser())->get(route('admin.media.edit', $media))->assertOk()
        ->assertSee('Liens écartés des lettres')->assertSee('pirate.example : spamhaus-dbl');
});

it('ne montre rien quand aucun domaine n’est inscrit', function (): void {
    reputationMedia('sain');
    DomainCheck::create(['domain' => 'sain.example', 'seen_at' => now()]);

    $this->actingAs(adminUser())->get('/admin/flux')->assertOk()->assertDontSee('Domaines inscrits sur une liste de spam');
});

describe('alerte à l’équipe', function (): void {
    it('écrit aux comptes d’administration quand un domaine entre sur une liste, avec le média', function (): void {
        Mail::fake();
        $first = adminUser();
        $second = adminUser();
        $media = reputationMedia('pirate');
        reputationArticle($media, 'https://pirate.example/a');
        $this->app->instance(DnsLookup::class, new ListsDns(['pirate.example.dbl.spamhaus.org' => ['127.0.1.2']]));

        $this->artisan('lacrue:check-domains')->assertSuccessful();

        Mail::assertQueued(DomainReputationAlert::class, 2);
        Mail::assertQueued(DomainReputationAlert::class, fn ($mail): bool => $mail->hasTo($first->email)
            && $mail->envelope()->subject === '[La Crue] Domaine inscrit sur une liste de spam : pirate.example');

        $mail = new DomainReputationAlert('La Crue', [['domain' => 'pirate.example', 'lists' => ['Spamhaus DBL'], 'media' => 'Pirate', 'mediaUrl' => 'https://www.pirate.example/', 'editUrl' => route('admin.media.edit', $media)]], [], route('admin.feeds').'#reputation');
        $mail->assertSeeInText('pirate.example (Spamhaus DBL)')->assertSeeInText('Média : Pirate')
            ->assertSeeInText(route('admin.media.edit', $media))->assertSeeInText('Prévenez le média');
        expect($mail->headers()->text)->toHaveKey('x-swg-dis-t-o', 'yes');
    });

    it('n’écrit qu’une fois : pas de nouvel email tant que le domaine reste inscrit', function (): void {
        Mail::fake();
        adminUser();
        reputationArticle(reputationMedia('pirate'), 'https://pirate.example/a');
        $this->app->instance(DnsLookup::class, new ListsDns(['pirate.example.dbl.spamhaus.org' => ['127.0.1.2']]));

        $this->artisan('lacrue:check-domains');
        CarbonImmutable::setTestNow('2026-12-20 19:00:00');
        $this->artisan('lacrue:check-domains');

        Mail::assertQueued(DomainReputationAlert::class, 1);
    });

    it('prévient aussi quand le domaine sort des listes, et se tait quand rien ne change', function (): void {
        Mail::fake();
        adminUser();
        reputationArticle(reputationMedia('repenti'), 'https://repenti.example/a');
        reputationArticle(reputationMedia('calme'), 'https://calme.example/a');
        DomainCheck::create(['domain' => 'repenti.example', 'listed_on' => ['uribl'], 'checked_at' => now()->subDay(), 'seen_at' => now()]);
        $this->app->instance(DnsLookup::class, new ListsDns);

        $this->artisan('lacrue:check-domains');

        Mail::assertQueued(DomainReputationAlert::class, fn ($mail): bool => $mail->envelope()->subject === '[La Crue] Domaine sorti des listes de spam : repenti.example');
        Mail::assertQueuedCount(1);
    });
});
