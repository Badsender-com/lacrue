<?php

declare(strict_types=1);

use App\Domain\Subscriptions\FormToken;
use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
use App\Enums\SubscriberStatus;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->basta = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'description' => 'Enquêtes sociales']);
    $this->basta->themes()->create(['theme' => 'social-et-travail', 'rank' => 1]);
    $this->postillon = Media::create(['slug' => 'postillon', 'name' => 'Le Postillon', 'website_url' => 'https://postillon.example/', 'follow_status' => 'included', 'region' => 'auvergne-rhone-alpes']);
    $this->postillon->themes()->create(['theme' => 'luttes-et-mouvements', 'rank' => 1]);
    $this->hidden = Media::create(['slug' => 'pas-repris', 'name' => 'Pas repris', 'website_url' => 'https://pas-repris.example/', 'follow_status' => 'to_follow']);
});

function signup(array $overrides = []): array
{
    return array_replace([
        'email' => 'Lectrice@Example.org ',
        'frequency' => 'daily',
        'time_1' => '07:00',
        'themes' => ['social-et-travail', 'ecologie-et-climat'],
        'form_token' => app(FormToken::class)->issue(now()->subMinute()->toDateTimeImmutable()),
    ], $overrides);
}

describe('le formulaire', function (): void {
    it('s’affiche en page d’accueil, avec de vraies étiquettes et sans cookie', function (): void {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('<label for="email"', false)
            ->assertSeeInOrder(['Votre adresse email', 'À quel rythme ?', 'Quels thèmes ?', 'Actualité locale', 'Pas d’articles réservés aux abonnés', 'comptés', 'Recevoir ma première lettre'])
            ->assertSee('Écologie et climat')->assertSee('Sport et grand air')
            ->assertSee('Auvergne-Rhône-Alpes');
        expect($response->headers->getCookies())->toBe([]);
    });

    it('propose les heures de la configuration, en heure de Paris', function (): void {
        $this->get('/')->assertSee('<option value="07:00" selected>7 h</option>', false)->assertSee('<option value="18:30" selected>18 h 30</option>', false)->assertSee('value="22:00"', false)->assertDontSee('value="05:30"', false);
    });
});

describe('une inscription valide', function (): void {
    it('crée un abonné en attente et ses préférences, puis mène à la page qui suit', function (): void {
        $response = $this->post('/inscription', signup([
            'regions' => ['auvergne-rhone-alpes'],
            'exclude_paywalled' => '1',
            'clicks_consent' => '1',
        ]));

        $response->assertRedirect('/inscription/merci');
        expect($response->headers->getCookies())->toBe([]);

        $subscriber = Subscriber::sole();
        expect($subscriber->email)->toBe('lectrice@example.org')
            ->and($subscriber->status)->toBe(SubscriberStatus::Pending)
            ->and($subscriber->confirmed_at)->toBeNull()
            ->and($subscriber->clicks_consent)->toBeTrue()
            ->and(strlen($subscriber->preferences_key))->toBe(64)
            ->and($subscriber->signup_ip)->toBeNull();

        $preferences = $subscriber->preferences;
        expect($preferences->frequency)->toBe(Frequency::Daily)
            ->and($preferences->send_times)->toBe(['07:00'])
            ->and($preferences->weekly_day)->toBeNull()
            ->and($preferences->themes)->toBe(['ecologie-et-climat', 'social-et-travail'])
            ->and($preferences->regions)->toBe(['auvergne-rhone-alpes'])
            ->and($preferences->countries)->toBe([])
            ->and($preferences->formats)->toBe([])
            ->and($preferences->exclude_paywalled)->toBeTrue()
            ->and($preferences->max_items)->toBe(20);

        expect($subscriber->mediaChoices)->toHaveCount(0);
    });

    it('ne propose plus de choix par média : ils se font dans le centre de préférences', function (): void {
        $this->get('/')->assertOk()->assertDontSee('Les médias de vos thèmes')->assertDontSee('Déjà abonné')->assertDontSee('name="media[', false);

        // Un ancien formulaire qui enverrait encore des choix : ignorés, l'inscription passe.
        $this->post('/inscription', signup(['media' => [$this->basta->id => 'excluded', 999 => 'n-importe-quoi']]))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->mediaChoices)->toHaveCount(0);
    });

    it('garde deux heures, dans l’ordre, pour deux lettres par jour', function (): void {
        $this->post('/inscription', signup(['frequency' => 'twice_daily', 'time_1' => '18:30', 'time_2' => '07:00']))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->preferences->send_times)->toBe(['07:00', '18:30']);
    });

    it('garde le jour et l’heure pour une lettre par semaine', function (): void {
        $this->post('/inscription', signup(['frequency' => 'weekly', 'time_1' => '08:00', 'weekly_day' => '6']))->assertRedirect('/inscription/merci');

        $preferences = Subscriber::sole()->preferences;
        expect($preferences->frequency)->toBe(Frequency::Weekly)
            ->and($preferences->weekly_day)->toBe(6)
            ->and($preferences->send_times)->toBe(['08:00']);
    });

    it('accepte le formulaire sans jeton de session : la page ne dépose aucun cookie', function (): void {
        $this->withMiddleware()->post('/inscription', signup())->assertRedirect('/inscription/merci');
    });
});

describe('les erreurs', function (): void {
    it('réaffiche le formulaire avec chaque erreur à côté de son champ, sans rien créer', function (): void {
        $response = $this->post('/inscription', signup(['email' => 'pas-une-adresse', 'themes' => []]));

        $response->assertStatus(422)
            ->assertSee('id="email-error"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('Cette adresse ne semble pas complète')
            ->assertSee('id="themes-error"', false)
            ->assertSee('Choisissez au moins un thème')
            ->assertSee('value="pas-une-adresse"', false);
        expect(Subscriber::count())->toBe(0)
            ->and($response->headers->getCookies())->toBe([]);
    });

    it('garde les choix déjà faits quand il faut corriger', function (): void {
        $this->post('/inscription', signup(['email' => '', 'frequency' => 'weekly', 'weekly_day' => '3', 'regions' => ['bretagne']]))
            ->assertStatus(422)
            ->assertSee('Indiquez votre adresse email')
            ->assertSee('value="weekly" checked', false)
            ->assertSee('value="3" selected', false)
            ->assertSee('value="bretagne" checked', false)
            ->assertSee('value="social-et-travail" checked', false);
    });

    it('demande une seconde heure différente pour deux lettres par jour', function (): void {
        $this->post('/inscription', signup(['frequency' => 'twice_daily', 'time_1' => '07:00', 'time_2' => '07:00']))
            ->assertStatus(422)->assertSee('Choisissez une seconde heure, différente de la première');
    });

    it('demande le jour pour une lettre par semaine', function (): void {
        $this->post('/inscription', signup(['frequency' => 'weekly', 'weekly_day' => '']))
            ->assertStatus(422)->assertSee('Choisissez le jour d’envoi');
    });

    it('refuse les valeurs qui ne sont pas proposées', function (array $values): void {
        $this->post('/inscription', signup($values))->assertStatus(422);
        expect(Subscriber::count())->toBe(0);
    })->with([
        'thème inconnu' => [['themes' => ['astrologie']]],
        'région inconnue' => [['regions' => ['atlantide']]],
        'heure hors liste' => [['time_1' => '03:17']],
        'rythme inconnu' => [['frequency' => 'hourly']],
        'adresse trop longue' => [['email' => str_repeat('a', 250).'@example.org']],
    ]);
});

describe('une adresse déjà connue', function (): void {
    it('ne change rien et répond comme pour une nouvelle inscription', function (SubscriberStatus $status): void {
        $existing = Subscriber::create(['email' => 'lectrice@example.org', 'status' => $status, 'preferences_key' => str_repeat('b', 64), 'subscribed_at' => now()->subHour()]);
        $existing->preferences()->create(['frequency' => Frequency::Weekly, 'send_times' => ['08:00'], 'weekly_day' => 6, 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => []]);

        $this->post('/inscription', signup())->assertRedirect('/inscription/merci');

        $existing->refresh();
        expect(Subscriber::count())->toBe(1)
            ->and($existing->status)->toBe($status)
            ->and($existing->preferences->themes)->toBe(['sante']);
    })->with([SubscriberStatus::Pending, SubscriberStatus::Active, SubscriberStatus::Paused]);

    it('réinscrit une adresse désinscrite, en attente, avec ses nouveaux choix', function (): void {
        $existing = Subscriber::create(['email' => 'lectrice@example.org', 'status' => SubscriberStatus::Unsubscribed, 'preferences_key' => str_repeat('b', 64), 'subscribed_at' => now()->subYear(), 'confirmed_at' => now()->subYear()]);
        $existing->preferences()->create(['frequency' => Frequency::Weekly, 'send_times' => ['08:00'], 'weekly_day' => 6, 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => []]);
        $existing->mediaChoices()->create(['media_id' => $this->basta->id, 'mode' => SubscriberMediaMode::Excluded]);

        $this->post('/inscription', signup())->assertRedirect('/inscription/merci');

        $existing->refresh();
        expect($existing->status)->toBe(SubscriberStatus::Pending)
            ->and($existing->confirmed_at)->toBeNull()
            ->and($existing->preferences_key)->not->toBe(str_repeat('b', 64))
            ->and($existing->preferences->themes)->toBe(['ecologie-et-climat', 'social-et-travail'])
            ->and($existing->mediaChoices)->toHaveCount(0);
    });
});

it('annonce la première lettre et la confirmation à faire', function (): void {
    $response = $this->get('/inscription/merci');

    $response->assertOk()
        ->assertSee('Votre première lettre arrive')
        ->assertSee('Confirmer mon inscription')
        ->assertSee('7 jours');
    expect($response->headers->getCookies())->toBe([]);
});

describe('cas limites (revue)', function (): void {
    it('répond 422, pas 500, à un champ envoyé en tableau', function (): void {
        $this->post('/inscription', signup(['email' => ['a@b.fr'], 'frequency' => ['daily']]))->assertStatus(422);

        expect(Subscriber::count())->toBe(0);
    });

    it('garde une inscription corrigée et renvoyée aussitôt après une erreur', function (): void {
        $first = $this->post('/inscription', signup(['email' => 'pas-une-adresse']))->assertStatus(422);
        preg_match('/name="form_token" value="([^"]+)"/', (string) $first->getContent(), $m);

        $this->post('/inscription', signup(['form_token' => $m[1]]))->assertRedirect('/inscription/merci');

        expect(Subscriber::count())->toBe(1);
    });
});

it('enregistre « aussi les médias locaux d’autres régions », décochée par défaut', function (): void {
    $this->get('/')->assertSee('Aussi les médias locaux d’ailleurs')->assertDontSee('name="other_local_media" value="1" checked', false);

    $this->post('/inscription', signup(['other_local_media' => '1']))->assertRedirect('/inscription/merci');
    expect(Subscriber::sole()->readerSettings()->otherLocalMedia)->toBeTrue();
});

describe('les départements à privilégier (ADR 038)', function (): void {
    it('les propose sous chaque région qui en compte plusieurs, repliés', function (): void {
        $this->get('/')
            ->assertSee('data-affiner="auvergne-rhone-alpes"', false)
            ->assertSee('Toute la région · préciser des départements')
            ->assertSee('value="FR-38"', false)
            ->assertDontSee('data-affiner="la-reunion"', false);
    });

    it('enregistre ceux des régions choisies et ignore les autres', function (): void {
        $this->post('/inscription', signup([
            'regions' => ['auvergne-rhone-alpes'],
            'subdivisions' => ['FR-38', 'FR-26', 'FR-29'],
        ]))->assertRedirect('/inscription/merci');

        $subscriber = Subscriber::sole();
        expect($subscriber->preferences->subdivisions)->toBe(['FR-26', 'FR-38'])
            ->and($subscriber->readerSettings()->subdivisions)->toBe(['auvergne-rhone-alpes' => ['FR-26', 'FR-38']]);
    });

    it('refuse un code inconnu', function (): void {
        $this->post('/inscription', signup(['regions' => ['bretagne'], 'subdivisions' => ['FR-99']]))
            ->assertStatus(422)->assertSee('Choisissez des zones dans la liste.');
        expect(Subscriber::count())->toBe(0);
    });
});

describe('les pays et l’actualité locale de tous les pays (ADR 048)', function (): void {
    it('propose les pays par ordre alphabétique, et les zones de chaque pays', function (): void {
        $this->get('/')
            ->assertSee('Médias de quels pays ?')
            ->assertSeeInOrder(['data-pays="BE"', 'data-pays="FR"', 'data-pays="QC"', 'data-pays="CH"'], false)
            ->assertSee('value="BE-BRU"', false)
            ->assertSee('value="CH-GE"', false)
            ->assertSee('value="QC-01"', false);
    });

    it('propose chaque pays qui a des médias, avec leur nombre, par ordre alphabétique', function (): void {
        Media::create(['slug' => 'stuut', 'name' => 'Stuut', 'website_url' => 'https://stuut.example/', 'follow_status' => 'included', 'country' => 'BE']);
        Media::create(['slug' => 'medor', 'name' => 'Médor', 'website_url' => 'https://medor.example/', 'follow_status' => 'included', 'country' => 'BE']);
        Media::create(['slug' => 'nawaat', 'name' => 'Nawaat', 'website_url' => 'https://nawaat.example/', 'follow_status' => 'included', 'country' => 'TN']);
        Media::create(['slug' => 'ailleurs', 'name' => 'Ailleurs', 'website_url' => 'https://ailleurs.example/', 'follow_status' => 'to_follow', 'country' => 'DZ']);

        $this->get('/')
            ->assertSeeInOrder(['<strong>Belgique</strong><span>2 médias</span>', '<strong>Tunisie</strong><span>1 média</span>'], false)
            ->assertDontSee('value="dz"', false)
            ->assertDontSee('Maghreb');
    });

    it('enregistre les pays et les zones des autres pays, chacune une rubrique locale', function (): void {
        $this->post('/inscription', signup([
            'countries' => ['be', 'tn'],
            'regions' => ['bretagne'],
            'subdivisions' => ['CH-GE', 'BE-BRU', 'FR-29'],
        ]))->assertRedirect('/inscription/merci');

        $subscriber = Subscriber::sole();
        $settings = $subscriber->readerSettings();
        expect($subscriber->preferences->countries)->toBe(['BE', 'TN'])
            ->and($subscriber->preferences->subdivisions)->toBe(['FR-29', 'BE-BRU', 'CH-GE'])
            ->and($settings->regions)->toBe(['bretagne', 'BE-BRU', 'CH-GE'])
            ->and($settings->subdivisions)->toBe(['bretagne' => ['FR-29'], 'BE-BRU' => ['BE-BRU'], 'CH-GE' => ['CH-GE']]);
    });

    it('refuse un pays inconnu', function (): void {
        $this->post('/inscription', signup(['countries' => ['atlantide']]))
            ->assertStatus(422)->assertSee('Choisissez des pays dans la liste.');
        expect(Subscriber::count())->toBe(0);
    });
});

it('invite à regarder dans les indésirables, en disant pourquoi', function (): void {
    config(['mail.from.address' => 'bonjour@exemple.fr']);
    $this->get('/inscription/merci')->assertOk()
        ->assertSee('Regardez aussi dans vos indésirables')
        ->assertSee('les filtres anti-spam ne la connaissent pas encore')
        ->assertSee('ajoutez bonjour@exemple.fr à vos contacts');
});
