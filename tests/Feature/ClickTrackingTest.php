<?php

declare(strict_types=1);

use App\Domain\Mail\RedirectLinkBuilder;
use App\Domain\Mail\UtmLinkBuilder;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Link;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-23 06:00:00');
    $this->media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR', 'newsletter_url' => 'https://basta.example/lettre', 'has_newsletter' => true]);
    $feed = $this->media->feeds()->create(['url' => 'https://basta.example/feed']);
    $this->article = Article::create(['media_id' => $this->media->id, 'feed_id' => $feed->id, 'guid' => 'a', 'url' => 'https://basta.example/greve?ref=rss', 'title' => 'Grève à la papeterie', 'published_at' => '2026-11-23 05:00:00', 'first_seen_at' => '2026-11-23 05:10:00']);
    $this->article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
    $this->links = app(RedirectLinkBuilder::class);
});

afterEach(fn () => Carbon::setTestNow());

function reader2(string $email, bool $consent): Subscriber
{
    $s = Subscriber::create(['email' => $email, 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01', 'clicks_consent' => $consent]);
    $s->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);

    return $s;
}

describe('les liens comptés', function (): void {
    it('partagent un même code par article et par jour, sans rien sur l’abonné', function (): void {
        $first = $this->links->article($this->article->id, $this->media->id, $this->article->url);
        $second = $this->links->article($this->article->id, $this->media->id, $this->article->url);

        expect($first)->toBe($second)->toMatch('#/r/[A-Za-z0-9]{12}$#')
            ->and(Link::count())->toBe(1);

        Carbon::setTestNow('2026-11-24 06:00:00');
        expect($this->links->article($this->article->id, $this->media->id, $this->article->url))->not->toBe($first);
    });

    it('servent aux seuls abonnés qui ont accepté le comptage ; les autres ont un lien direct', function (): void {
        Mail::fake();
        reader2('oui@exemple.fr', true);
        reader2('non@exemple.fr', false);

        $this->artisan('lacrue:send-due');

        $html = fn (string $to): string => EditionMail::renderHtml(Mail::sent(EditionMail::class, fn ($m) => $m->hasTo($to))->first()->edition);
        expect($html('oui@exemple.fr'))->toContain('/r/')->not->toContain('https://basta.example/greve')
            ->and($html('non@exemple.fr'))->not->toContain('/r/')->toContain('https://basta.example/greve?ref=rss&amp;utm_source=lacrue');
    });
});

describe('la redirection', function (): void {
    it('compte un clic par média et par jour, puis redirige vers le média avec les paramètres UTM', function (): void {
        $url = $this->links->article($this->article->id, $this->media->id, $this->article->url);

        $this->get($url)->assertRedirect('https://basta.example/greve?ref=rss&utm_source=lacrue&utm_medium=email&utm_content=article')->assertStatus(302);
        $this->get($url);

        $count = DB::table('click_counts')->sole();
        expect($count->media_id)->toBe($this->media->id)
            ->and(substr((string) $count->date, 0, 10))->toBe('2026-11-23')
            ->and($count->clicks)->toBe(2)
            ->and($count->newsletter_clicks)->toBe(0);
    });

    it('compte à part les clics « s’abonner à son infolettre »', function (): void {
        $this->get($this->links->newsletter($this->media->id, 'https://basta.example/lettre'))
            ->assertRedirect('https://basta.example/lettre?utm_source=lacrue&utm_medium=email&utm_content=infolettre');

        $count = DB::table('click_counts')->sole();
        expect($count->clicks)->toBe(0)->and($count->newsletter_clicks)->toBe(1);
    });

    it('compte le clic le jour du clic, même pour un lien d’une lettre plus ancienne', function (): void {
        $url = $this->links->article($this->article->id, $this->media->id, $this->article->url);
        Carbon::setTestNow('2026-11-30 10:00:00');

        $this->get($url)->assertStatus(302);

        expect(substr((string) DB::table('click_counts')->value('date'), 0, 10))->toBe('2026-11-30');
    });

    it('n’écrit rien qui touche l’abonné : ni cookie, ni adresse IP, ni identifiant', function (): void {
        $subscriber = reader2('oui@exemple.fr', true);
        $url = $this->links->article($this->article->id, $this->media->id, $this->article->url);
        $before = collect(Schema::getTables())->pluck('name')->reject(fn (string $t): bool => str_starts_with($t, 'sqlite_'))
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get($url);

        expect($response->headers->getCookies())->toBe([]);
        $after = collect(Schema::getTables())->pluck('name')->reject(fn (string $t): bool => str_starts_with($t, 'sqlite_'))
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $changed = array_keys(array_filter($after, fn ($n, $t) => $n !== ($before[$t] ?? 0), ARRAY_FILTER_USE_BOTH));
        expect($changed)->toBe(['click_counts']);

        $row = (array) DB::table('click_counts')->sole();
        expect(array_keys($row))->toEqualCanonicalizing(['id', 'media_id', 'date', 'clicks', 'newsletter_clicks'])
            ->and(json_encode($row))->not->toContain('203.0.113.9')->not->toContain((string) $subscriber->email);
    });

    it('ne compte pas les robots de sécurité ni les préchargements, mais les redirige', function (array $headers, string $method): void {
        $url = $this->links->article($this->article->id, $this->media->id, $this->article->url);

        $this->call($method, $url, [], [], [], $headers)->assertStatus(302);

        expect(DB::table('click_counts')->count())->toBe(0);
    })->with([
        'robot déclaré' => [['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'], 'GET'],
        'passerelle de sécurité' => [['HTTP_USER_AGENT' => 'Barracuda Sentinel (EE)'], 'GET'],
        'outil en ligne de commande' => [['HTTP_USER_AGENT' => 'curl/8.5.0'], 'GET'],
        'sans user-agent' => [['HTTP_USER_AGENT' => ''], 'GET'],
        'requête HEAD' => [['HTTP_USER_AGENT' => 'Mozilla/5.0 Firefox/130.0'], 'HEAD'],
        'préchargement' => [['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130.0', 'HTTP_SEC_PURPOSE' => 'prefetch'], 'GET'],
    ]);

    it('répond clairement à un code inconnu', function (): void {
        $this->get('/r/inconnu12345')->assertNotFound()->assertSee('Ce lien n’est plus valable');
        expect(DB::table('click_counts')->count())->toBe(0);
    });
});

describe('l’administration', function (): void {
    it('montre les clics par média sur 7 et 30 jours', function (): void {
        $other = Media::create(['slug' => 'reporterre', 'name' => 'Reporterre', 'website_url' => 'https://reporterre.example/', 'follow_status' => 'included']);
        DB::table('click_counts')->insert([
            ['media_id' => $this->media->id, 'date' => '2026-11-22', 'clicks' => 10, 'newsletter_clicks' => 2],
            ['media_id' => $this->media->id, 'date' => '2026-11-05', 'clicks' => 5, 'newsletter_clicks' => 1],
            ['media_id' => $other->id, 'date' => '2026-11-01', 'clicks' => 3, 'newsletter_clicks' => 0],
            ['media_id' => $other->id, 'date' => '2026-09-01', 'clicks' => 99, 'newsletter_clicks' => 0],
        ]);

        $this->actingAs(adminUser())->get('/admin/clics')
            ->assertOk()
            ->assertSeeInOrder(['Basta!', '10', '2', '15', '3', 'Reporterre', '0', '0', '3', '0'])
            ->assertDontSee('99');
    });
});

it('efface les liens comptés de plus d’un an, sans toucher aux compteurs', function (): void {
    $old = $this->links->article($this->article->id, $this->media->id, $this->article->url);
    $this->get($old);
    Carbon::setTestNow('2027-11-30 06:00:00');
    $recent = $this->links->article($this->article->id, $this->media->id, $this->article->url);

    $this->artisan('lacrue:purge-links')->assertSuccessful();

    expect(Link::count())->toBe(1)
        ->and((int) DB::table('click_counts')->sum('clicks'))->toBe(1);
    $this->get($old)->assertNotFound();
    $this->get($recent)->assertStatus(302);
});

it('retrouve le code du jour depuis un autre processus d’envoi (SQLite comme PostgreSQL)', function (): void {
    $first = (new RedirectLinkBuilder(app(UtmLinkBuilder::class)))->article($this->article->id, $this->media->id, $this->article->url);
    $second = (new RedirectLinkBuilder(app(UtmLinkBuilder::class)))->article($this->article->id, $this->media->id, $this->article->url);

    expect($second)->toBe($first)->and(Link::count())->toBe(1);
});
