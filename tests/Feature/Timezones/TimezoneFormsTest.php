<?php

declare(strict_types=1);

use App\Domain\Subscriptions\FormToken;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Mail\EditionMail;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
| T41 : le champ « Fuseau horaire » de l'inscription et du centre de préférences. Choix déclaré,
| valeur par défaut tirée des territoires cochés, liste blanche, pas de cookie ni de script qui lit
| le fuseau de l'appareil.
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-25 09:00:00');
    $this->basta = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $this->basta->themes()->create(['theme' => 'sante', 'rank' => 1]);
});

afterEach(fn () => Carbon::setTestNow());

function tzSignup(array $overrides = []): array
{
    return array_replace([
        'email' => 'lectrice@example.org',
        'frequency' => 'daily',
        'time_1' => '07:00',
        'themes' => ['sante'],
        'form_token' => app(FormToken::class)->issue(now()->subMinute()->toDateTimeImmutable()),
    ], $overrides);
}

function tzSubscriber(string $timezone = 'Europe/Paris'): Subscriber
{
    $subscriber = Subscriber::create(['email' => 'camille@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => str_repeat('ab', 32), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
    $subscriber->preferences()->create([
        'frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [],
        'regions' => [], 'formats' => [], 'investigations_only' => false, 'exclude_paywalled' => false, 'max_items' => 20, 'timezone' => $timezone,
    ]);
    // Réglages enregistrés il y a longtemps : pas de rattrapage du jour d'un changement.
    $subscriber->preferences->forceFill(['updated_at' => '2026-11-01 00:00:00'])->saveQuietly();

    return $subscriber;
}

function tzPreferences(array $overrides = []): array
{
    return array_replace([
        'frequency' => 'daily', 'time_1' => '07:00', 'themes' => ['sante'], 'regions' => [],
        'countries' => [], 'formats' => [], 'max_items' => '20', 'timezone' => 'Europe/Paris',
    ], $overrides);
}

describe('à l’inscription', function (): void {
    it('montre un vrai champ étiqueté, sur la liste courte, « selon mes territoires » choisi par défaut', function (): void {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('<label for="timezone" class="lc-label">Fuseau horaire des heures d’envoi</label>', false)
            ->assertSee('<select id="timezone" name="timezone" class="lc-champ" aria-describedby="timezone-hint"', false)
            ->assertSee('<option value="" selected>Selon les régions et territoires cochés (heure de Paris par défaut)</option>', false)
            ->assertSee('<option value="America/Toronto" >Québec (Montréal)</option>', false)
            ->assertSee('<option value="Indian/Reunion" >La Réunion</option>', false)
            ->assertSee('<option value="Africa/Casablanca" >Maroc (Casablanca)</option>', false)
            ->assertSee('(heure du fuseau choisi ci-dessous)')
            ->assertDontSee('(heure de Paris)')
            ->assertDontSee('value="Asia/Tokyo"', false)
            ->assertSee('D’autres fuseaux sont proposés dans vos réglages');
        expect($response->headers->getCookies())->toBe([]);
    });

    it('ne lit jamais le fuseau de l’appareil : ni script, ni champ caché', function (): void {
        $html = $this->get('/')->getContent();

        expect($html)->not->toContain('Intl.DateTimeFormat')
            ->not->toContain('resolvedOptions')
            ->not->toContain('getTimezoneOffset')
            ->not->toMatch('/<input[^>]+type="hidden"[^>]+name="timezone"/');
    });

    it('garde le champ dans le parcours au clavier : pas de tabindex négatif, pas caché', function (): void {
        $html = $this->get('/')->getContent();
        preg_match('/<div class="lc-groupe">\s*<label for="timezone".*?<\/div>/s', $html, $m);

        expect($m)->not->toBeEmpty()
            ->and($m[0])->not->toContain('tabindex')
            ->and($m[0])->not->toMatch('/\shidden[\s>=]/')
            ->and($m[0])->not->toContain('data-for'); // reste visible quel que soit le rythme choisi
    });

    it('enregistre le fuseau choisi', function (): void {
        $this->post('/inscription', tzSignup(['timezone' => 'Africa/Casablanca']))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->preferences->timezone)->toBe('Africa/Casablanca');
    });

    it('déduit le fuseau de la région d’outre-mer cochée', function (): void {
        $this->post('/inscription', tzSignup(['timezone' => '', 'regions' => ['la-reunion']]))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->preferences->timezone)->toBe('Indian/Reunion');
    });

    it('prend Paris par défaut sans territoire, ou avec des régions de fuseaux différents', function (array $regions): void {
        $this->post('/inscription', tzSignup(['regions' => $regions]))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->preferences->timezone)->toBe('Europe/Paris');
    })->with([[[]], [['bretagne']], [['bretagne', 'guadeloupe']]]);

    it('préfère le choix explicite à la région cochée', function (): void {
        $this->post('/inscription', tzSignup(['timezone' => 'Europe/Paris', 'regions' => ['martinique']]))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->preferences->timezone)->toBe('Europe/Paris');
    });

    it('refuse un fuseau hors liste, avec un message et un lien vers le champ', function (mixed $zone): void {
        $response = $this->post('/inscription', tzSignup(['timezone' => $zone]));

        $response->assertStatus(422)
            ->assertSee('Choisissez un fuseau horaire dans la liste.')
            ->assertSee('<a class="lc-lien" href="#timezone">Fuseau horaire</a> : Choisissez un fuseau horaire dans la liste.', false)
            ->assertSee('aria-invalid="true"', false);
        expect(Subscriber::count())->toBe(0);
    })->with(['Mars/Olympus', 'europe/paris', 'UTC+2', '<script>alert(1)</script>', str_repeat('A/', 40)]);

    it('lit un champ envoyé en tableau comme vide (selon mes territoires), sans erreur 500', function (): void {
        $this->post('/inscription', tzSignup(['timezone' => ['Mars/Olympus']]))->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->preferences->timezone)->toBe('Europe/Paris');
    });

    it('date la lettre de bienvenue et ses heures dans le fuseau choisi', function (): void {
        Mail::fake();
        $this->post('/inscription', tzSignup(['timezone' => 'America/Toronto']))->assertRedirect('/inscription/merci');

        $mail = Mail::sent(EditionMail::class)->first();
        expect($mail->edition->settingsLine)->toContain('chaque jour à 7 h (heure de Montréal)')
            // 9 h UTC : 4 h à Montréal, le 25.
            ->and($mail->edition->dateLabel)->toBe('mercredi 25 novembre 2026')
            ->and($mail->edition->subscribedOn)->toBe('25 novembre 2026');
    });
});

describe('dans le centre de préférences', function (): void {
    it('montre le fuseau enregistré, la liste courte et tous les fuseaux IANA', function (): void {
        tzSubscriber('Indian/Reunion');

        $response = $this->get('/preferences/'.str_repeat('ab', 32));

        $response->assertOk()
            ->assertSee('<label for="timezone" class="lc-label">', false)
            ->assertSee('<option value="Indian/Reunion" selected>La Réunion</option>', false)
            ->assertSee('<optgroup label="Autre fuseau (nom international)">', false)
            ->assertSee('<option value="Asia/Tokyo" >Asia/Tokyo</option>', false)
            ->assertSee('<option value="America/New_York" >America/New York</option>', false)
            ->assertDontSee('D’autres fuseaux sont proposés dans vos réglages');
        expect($response->headers->getCookies())->toBe([]);
    });

    it('annonce la prochaine lettre à l’heure du lecteur', function (): void {
        tzSubscriber('America/Toronto');

        // 9 h UTC le 25 : 4 h à Montréal ; prochaine lettre à 7 h, heure de Montréal (12 h UTC).
        $this->get('/preferences/'.str_repeat('ab', 32))
            ->assertSee('Prochaine lettre : mercredi 25 novembre 2026 à 7 h (heure de Montréal).');
    });

    it('enregistre un changement de fuseau, y compris un fuseau hors de la liste courte', function (string $zone): void {
        $subscriber = tzSubscriber();

        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => $zone]))->assertRedirect();

        expect($subscriber->preferences->fresh()->timezone)->toBe($zone);
    })->with(['America/Toronto', 'Indian/Reunion', 'Asia/Tokyo']);

    it('déduit le fuseau du seul pays coché quand le lecteur choisit « selon mes territoires »', function (): void {
        $subscriber = tzSubscriber();

        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => '', 'countries' => ['qc']]))->assertRedirect();
        expect($subscriber->preferences->fresh()->timezone)->toBe('America/Toronto');

        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => '', 'countries' => ['fr'], 'regions' => ['guyane']]))->assertRedirect();
        expect($subscriber->preferences->fresh()->timezone)->toBe('America/Cayenne');
    });

    it('ne change pas le fuseau enregistré quand le lecteur modifie autre chose', function (): void {
        $subscriber = tzSubscriber('America/Toronto');
        $values = $this->get('/preferences/'.str_repeat('ab', 32))->getContent();
        expect($values)->toContain('<option value="America/Toronto" selected>');

        // Le formulaire renvoie le fuseau affiché : changer le volume ne touche pas au fuseau.
        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => 'America/Toronto', 'max_items' => '30', 'countries' => ['fr']]))->assertRedirect();

        expect($subscriber->preferences->fresh()->timezone)->toBe('America/Toronto');
    });

    it('refuse un fuseau hors liste sans rien changer', function (): void {
        $subscriber = tzSubscriber('America/Toronto');

        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => 'Mars/Olympus', 'max_items' => '30']))
            ->assertStatus(422)
            ->assertSee('Choisissez un fuseau horaire dans la liste.');

        expect($subscriber->preferences->fresh()->timezone)->toBe('America/Toronto')
            ->and($subscriber->preferences->fresh()->max_items)->toBe(20);
    });

    it('après un passage de Montréal à Paris à 10 h, annonce la lettre du jour tout de suite', function (): void {
        tzSubscriber('America/Toronto');

        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => 'Europe/Paris']))->assertRedirect();

        // La lettre de 7 h (heure de Paris) n'est pas partie aujourd'hui : elle part à la passe suivante.
        $this->get('/preferences/'.str_repeat('ab', 32))
            ->assertSee('Prochaine lettre : mercredi 25 novembre 2026 à 10 h (heure de Paris).');

        $this->artisan('lacrue:send-due')->assertSuccessful();
        expect(Subscriber::sole()->editions()->sole()->scheduled_for->format('Y-m-d H:i'))->toBe('2026-11-25 06:00');
        $this->get('/preferences/'.str_repeat('ab', 32))
            ->assertSee('Prochaine lettre : jeudi 26 novembre 2026 à 7 h (heure de Paris).');
    });

    it('après un passage de Paris à Montréal, n’annonce pas une seconde lettre le même jour', function (): void {
        $subscriber = tzSubscriber('Europe/Paris');
        $subscriber->editions()->create(['scheduled_for' => '2026-11-25 06:00:00', 'period_start' => '2026-11-22 06:00:00', 'period_end' => '2026-11-25 06:00:00', 'status' => 'sent']);

        $this->post('/preferences/'.str_repeat('ab', 32), tzPreferences(['timezone' => 'America/Toronto']))->assertRedirect();

        $this->get('/preferences/'.str_repeat('ab', 32))
            ->assertSee('Prochaine lettre : jeudi 26 novembre 2026 à 7 h (heure de Montréal).');
    });
});

describe('sur « La règle »', function (): void {
    it('dit que le tirage se compte en heure de l’instance et que le fuseau ne change que l’heure', function (): void {
        $this->get('/la-regle')->assertOk()
            ->assertSee('comptés en heure de Paris quel que soit votre fuseau')
            ->assertSee('12 fuseaux proposés')
            ->assertSee('Vous recevez au plus une lettre par jour de votre fuseau');
    });

    it('lit le fuseau de l’instance dans la configuration, pas dans le texte', function (): void {
        config(['lacrue.timezone' => 'Europe/Brussels']);

        $this->get('/la-regle')->assertOk()->assertSee('comptés en heure de Bruxelles');
    });
});
