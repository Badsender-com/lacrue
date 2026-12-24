<?php

declare(strict_types=1);

use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Models\Article;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-21 09:00:00');
    $this->basta = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR', 'newsletter_url' => 'https://basta.example/lettre', 'has_newsletter' => true]);
    $this->basta->themes()->create(['theme' => 'social-et-travail', 'rank' => 1]);
    $this->reporterre = Media::create(['slug' => 'reporterre', 'name' => 'Reporterre', 'website_url' => 'https://reporterre.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $this->reporterre->themes()->create(['theme' => 'ecologie-et-climat', 'rank' => 1]);
    $this->reporterre->feeds()->create(['url' => 'https://reporterre.example/feed']);

    $this->subscriber = Subscriber::create(['email' => 'camille@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => str_repeat('ab', 32), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
    $this->subscriber->preferences()->create([
        'frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['social-et-travail'], 'countries' => [],
        'regions' => ['bretagne'], 'formats' => [], 'investigations_only' => false, 'exclude_paywalled' => false, 'max_items' => 20,
    ]);
    $this->url = '/preferences/'.str_repeat('ab', 32);
});

afterEach(fn () => Carbon::setTestNow());

function preferences(array $overrides = []): array
{
    return array_replace([
        'frequency' => 'weekly', 'time_1' => '08:00', 'weekly_day' => '6',
        'themes' => ['ecologie-et-climat', 'sante'], 'regions' => [],
        'countries' => ['fr', 'maghreb'], 'formats' => ['article', 'podcast'],
        'investigations_only' => '1', 'exclude_paywalled' => '1', 'max_items' => '30',
        'media' => [test()->basta->id => 'priority', test()->reporterre->id => 'excluded'],
    ], $overrides);
}

describe('la page', function (): void {
    it('montre les réglages actuels, l’adresse masquée, sans cookie ni fuite du lien', function (): void {
        $response = $this->get($this->url);

        $response->assertOk()
            ->assertSee('Vos réglages')
            ->assertSee('c••••••@exemple.fr')
            ->assertDontSee('camille@exemple.fr')
            ->assertSee('value="daily" checked', false)
            ->assertSee('value="social-et-travail" checked', false)
            ->assertSee('value="bretagne" checked', false)
            ->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Prochaine lettre :');
        expect($response->headers->getCookies())->toBe([])
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    });

    it('ne propose « Revues » que si un média en publie', function (): void {
        $this->get($this->url)->assertSee('Podcasts et radio')->assertDontSee('value="magazine"', false);

        $this->reporterre->feeds()->first()->update(['default_format' => 'magazine']);

        $this->get($this->url)->assertSee('value="magazine"', false);
    });

    it('répond clairement à une clé inconnue', function (): void {
        $this->get('/preferences/'.str_repeat('cd', 32))->assertNotFound()->assertSee('Ce lien n’est plus valable');
        $this->get('/preferences/pas-une-cle')->assertNotFound();
    });
});

describe('les réglages', function (): void {
    it('enregistre tous les réglages et le dit sur la page', function (): void {
        $this->post($this->url, preferences())->assertRedirect($this->url.'?enregistre=1');

        $p = $this->subscriber->refresh()->preferences;
        expect($p->frequency)->toBe(Frequency::Weekly)
            ->and($p->send_times)->toBe(['08:00'])
            ->and($p->weekly_day)->toBe(6)
            ->and($p->themes)->toBe(['ecologie-et-climat', 'sante'])
            ->and($p->regions)->toBe([])
            ->and($p->countries)->toBe(['FR', 'DZ', 'MA', 'TN'])
            ->and($p->formats)->toBe(['article', 'podcast'])
            ->and($p->investigations_only)->toBeTrue()
            ->and($p->exclude_paywalled)->toBeTrue()
            ->and($p->max_items)->toBe(30);

        $settings = $this->subscriber->refresh()->readerSettings();
        expect($settings->priorityMediaIds)->toBe([$this->basta->id])
            ->and($settings->excludedMediaIds)->toBe([$this->reporterre->id]);

        $this->get($this->url.'?enregistre=1')->assertSee('Vos réglages sont enregistrés')
            ->assertSee('value="maghreb" checked', false)
            ->assertSee('name="media['.$this->basta->id.']" value="priority" checked', false);
    });

    it('propose de s’abonner chez un média suivi en priorité', function (): void {
        $this->post($this->url, preferences());

        $this->get($this->url)->assertSee('Vous suivez Basta! en priorité')->assertSee('https://basta.example/lettre', false);
    });

    it('réaffiche les erreurs à côté des champs, sans rien changer', function (): void {
        $this->post($this->url, preferences(['themes' => [], 'max_items' => '25']))
            ->assertStatus(422)
            ->assertSee('Choisissez au moins un thème')
            ->assertSee('Choisissez un nombre d’articles dans la liste')
            ->assertSee('value="weekly" checked', false);

        expect($this->subscriber->refresh()->preferences->themes)->toBe(['social-et-travail']);
    });

    it('change la lettre suivante : la prévisualisation suit les nouveaux réglages', function (): void {
        $feed = $this->reporterre->feeds()->first();
        $article = Article::create(['media_id' => $this->reporterre->id, 'feed_id' => $feed->id, 'guid' => 'x', 'url' => 'https://reporterre.example/x', 'title' => 'La sécheresse gagne le Sud', 'published_at' => '2026-11-21 06:00:00', 'first_seen_at' => '2026-11-21 06:30:00', 'paywalled' => 'no']); // média libre
        $article->themes()->create(['theme' => 'ecologie-et-climat', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
        $dir = sys_get_temp_dir().'/lacrue-pref-'.uniqid();

        $this->artisan('lacrue:preview', ['cible' => 'camille@exemple.fr', '--date' => '2026-11-21 10:00', '--dossier' => $dir])->expectsOutputToContain('aucun article');

        $this->post($this->url, preferences(['frequency' => 'daily', 'themes' => ['ecologie-et-climat'], 'formats' => [], 'investigations_only' => '0', 'media' => []]));

        $this->artisan('lacrue:preview', ['cible' => 'camille@exemple.fr', '--date' => '2026-11-21 10:00', '--dossier' => $dir])
            ->expectsTable(['Rubrique', 'Articles'], [['Écologie et climat', 1]])
            ->assertSuccessful();
        File::deleteDirectory($dir);
    });
});

describe('la confirmation pour un abonné en attente', function (): void {
    it('est proposée en tête, et se fait par le bouton', function (): void {
        $this->subscriber->update(['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);

        $html = $this->get($this->url)->assertSee('Votre inscription n’est pas encore confirmée')->assertDontSee('Prochaine lettre')
            ->assertSee(config('lacrue.signup.pending_days').' jours après l’inscription')->getContent();
        // Un seul bouton primaire : « Confirmer mon inscription » ; l'enregistrement passe en secondaire.
        expect(substr_count((string) $html, 'lc-bouton--primaire'))->toBe(1)
            ->and($html)->toContain('lc-bouton--primaire">Confirmer mon inscription');
        $this->post($this->url.'/confirmer')->assertRedirect($this->url.'?confirme=1');

        expect($this->subscriber->refresh()->status)->toBe(SubscriberStatus::Active)
            ->and(DB::table('signup_stats')->value('confirmed'))->toBe(1);
        $this->get($this->url.'?confirme=1')->assertSee('Inscription confirmée');
    });
});

describe('la pause', function (): void {
    it('suspend les envois pour la durée choisie, puis peut être levée', function (string $duration, string $until): void {
        $this->post($this->url.'/pause', ['duration' => $duration])->assertRedirect($this->url.'?pause=1');

        expect($this->subscriber->refresh()->paused_until?->toDateString())->toBe($until)
            ->and(Subscriber::receivingEditions()->count())->toBe(0);
        $this->get($this->url)->assertSee('Vos lettres sont en pause jusqu’au');
        $this->get($this->url.'?pause=1')->assertSee('Vos lettres reprennent d’elles-mêmes le');

        $this->post($this->url.'/reprendre')->assertRedirect($this->url.'?reprise=1');
        expect($this->subscriber->refresh()->paused_until)->toBeNull()
            ->and(Subscriber::receivingEditions()->count())->toBe(1);
    })->with([
        'une semaine' => ['1w', '2026-11-28'],
        'un mois' => ['1m', '2026-12-21'],
        'trois mois' => ['3m', '2027-02-21'],
    ]);

    it('refuse une durée non proposée', function (): void {
        $this->post($this->url.'/pause', ['duration' => '10y'])->assertStatus(422);
        expect($this->subscriber->refresh()->paused_until)->toBeNull();
    });
});

describe('la désinscription et l’effacement', function (): void {
    it('désinscrit en effaçant l’adresse et tout ce qui s’y rattache, et rend le lien caduc', function (): void {
        $this->subscriber->mediaChoices()->create(['media_id' => $this->basta->id, 'mode' => SubscriberMediaMode::Priority]);

        $this->post($this->url.'/desinscription')->assertOk()->assertSee('Votre adresse est effacée')->assertSee('Nous avons effacé votre adresse et vos réglages');

        expect(Subscriber::count())->toBe(0)
            ->and(DB::table('subscriber_preferences')->count())->toBe(0)
            ->and(DB::table('subscriber_media')->count())->toBe(0);
        $this->get($this->url)->assertNotFound();
    });

    it('efface tout pour un abonné en attente qui se désinscrit', function (): void {
        $this->subscriber->update(['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);

        $this->post($this->url.'/desinscription')->assertOk();

        expect(Subscriber::count())->toBe(0);
    });

    it('n’a qu’un bouton d’effacement : « Me désinscrire » (A121)', function (): void {
        $this->get($this->url)->assertSee('Me désinscrire')->assertDontSee('Supprimer mes données')->assertDontSee('/effacer', false);
        $this->post($this->url.'/effacer')->assertNotFound();
        expect(Subscriber::count())->toBe(1);
    });

    it('ne fait rien à la simple visite : ces actions demandent un POST', function (): void {
        $this->get($this->url.'/desinscription')->assertStatus(405);
        expect(Subscriber::count())->toBe(1);
    });
});

it('enregistre et réaffiche « aussi les médias locaux d’autres régions »', function (): void {
    $this->get($this->url)->assertSee('Aussi les médias locaux d’ailleurs')->assertDontSee('name="other_local_media" value="1" checked', false);

    $this->post($this->url, preferences(['other_local_media' => '1']));

    expect($this->subscriber->refresh()->readerSettings()->otherLocalMedia)->toBeTrue();
    $this->get($this->url)->assertSee('name="other_local_media" value="1" checked', false);
});

it('enregistre et réaffiche les départements à privilégier', function (): void {
    $this->post($this->url, preferences(['regions' => ['bretagne'], 'subdivisions' => ['FR-29', 'FR-56']]));

    expect($this->subscriber->refresh()->preferences->subdivisions)->toBe(['FR-29', 'FR-56']);
    $this->get($this->url)
        ->assertSee('En priorité : Finistère, Morbihan')
        ->assertSee('value="FR-29" data-nom="Finistère" checked', false);

    $this->post($this->url, preferences(['regions' => []]));
    expect($this->subscriber->refresh()->preferences->subdivisions)->toBeNull();
});

it('enregistre et réaffiche une zone d’un autre pays, dépliée sous son pays (ADR 048)', function (): void {
    $this->post($this->url, preferences(['regions' => [], 'subdivisions' => ['BE-BRU'], 'countries' => ['fr']]));

    expect($this->subscriber->refresh()->preferences->subdivisions)->toBe(['BE-BRU'])
        ->and($this->subscriber->readerSettings()->regions)->toBe(['BE-BRU']);
    $this->get($this->url)
        ->assertSee('Belgique : Bruxelles-Capitale')
        ->assertSee('value="BE-BRU" checked', false);
});

it('montre d’abord les médias mis à part, et les autres dans un dépliant', function (): void {
    $this->get($this->url)->assertSee('Tous vos médias sont en “Normal”.')->assertSee('Régler un média (2)');

    $this->post($this->url, preferences(['media' => [$this->basta->id => 'priority']]));

    $this->get($this->url)
        ->assertSeeInOrder(['Vos choix (1)', 'Basta!', 'Régler un autre média (1)', 'Reporterre', 'Enregistrer mes réglages'])
        ->assertSee('class="lc-barre-enregistrer"', false);
});
