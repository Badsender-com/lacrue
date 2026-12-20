<?php

declare(strict_types=1);

use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\MailDomainChecker;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

function protectedSignup(array $overrides = []): array
{
    return array_replace([
        'email' => 'lectrice@exemple.fr',
        'frequency' => 'daily',
        'time_1' => '07:00',
        'themes' => ['sante'],
        'form_token' => app(FormToken::class)->issue(Carbon::now()->subMinute()->toDateTimeImmutable()),
        'website' => '',
    ], $overrides);
}

/** Domaines qui reçoivent des emails, pour les tests (aucune requête DNS). */
final class FakeMailDomains implements MailDomainChecker
{
    /** @param  list<string>  $deliverable */
    public function __construct(private readonly array $deliverable = ['exemple.fr']) {}

    public function acceptsMail(string $domain): bool
    {
        return in_array($domain, $this->deliverable, true);
    }
}

beforeEach(function (): void {
    config(['lacrue.signup.check_mx' => true]);
    $this->app->instance(MailDomainChecker::class, new FakeMailDomains);
});

describe('champ piège', function (): void {
    it('est présent mais caché aux personnes, et hors du parcours au clavier', function (): void {
        $this->get('/')->assertSee('name="website"', false)->assertSee('tabindex="-1"', false)->assertSee('autocomplete="off"', false);
    });

    it('fait semblant d’accepter un robot qui le remplit, sans rien garder', function (): void {
        Log::spy();

        $this->post('/inscription', protectedSignup(['website' => 'https://spam.example']))->assertRedirect('/inscription/merci');

        expect(Subscriber::count())->toBe(0);
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('warning');
    });
});

describe('délai minimum', function (): void {
    it('glisse un jeton signé dans le formulaire', function (): void {
        $this->get('/')->assertSee('name="form_token"', false);
    });

    it('fait semblant d’accepter un formulaire envoyé trop vite, sans rien garder', function (): void {
        $this->post('/inscription', protectedSignup(['form_token' => app(FormToken::class)->issue(Carbon::now()->toDateTimeImmutable())]))
            ->assertRedirect('/inscription/merci');

        expect(Subscriber::count())->toBe(0);
    });

    it('fait semblant d’accepter un formulaire sans jeton ou au jeton faux', function (?string $token): void {
        $this->post('/inscription', protectedSignup(['form_token' => $token]))->assertRedirect('/inscription/merci');

        expect(Subscriber::count())->toBe(0);
    })->with([null, 'faux', '1795260000.abc']);

    it('redemande l’envoi d’un formulaire resté ouvert trop longtemps, avec un nouveau jeton et les choix faits', function (): void {
        $old = app(FormToken::class)->issue(Carbon::now()->subDays(2)->toDateTimeImmutable());

        $this->post('/inscription', protectedSignup(['form_token' => $old]))
            ->assertStatus(422)
            ->assertSee('Le formulaire est resté ouvert longtemps')
            ->assertSee('value="lectrice@exemple.fr"', false)
            ->assertDontSee('value="'.$old.'"', false);

        expect(Subscriber::count())->toBe(0);
    });
});

describe('domaines jetables', function (): void {
    it('refuse une adresse jetable, avec une explication à côté du champ', function (): void {
        $this->post('/inscription', protectedSignup(['email' => 'lectrice@yopmail.com']))
            ->assertStatus(422)
            ->assertSee('id="email-error"', false)
            ->assertSee('Cette adresse est une adresse jetable');

        expect(Subscriber::count())->toBe(0);
    });
});

describe('vérification MX', function (): void {
    it('refuse un domaine qui ne reçoit pas d’email', function (): void {
        $this->post('/inscription', protectedSignup(['email' => 'lectrice@exemple.invalid']))
            ->assertStatus(422)
            ->assertSee('ne reçoit pas d’email : vérifiez qu’il est bien écrit');

        expect(Subscriber::count())->toBe(0);
    });

    it('peut être désactivée par la configuration', function (): void {
        config(['lacrue.signup.check_mx' => false]);

        $this->post('/inscription', protectedSignup(['email' => 'lectrice@exemple.invalid']))->assertRedirect('/inscription/merci');

        expect(Subscriber::count())->toBe(1);
    });

    it('accepte un domaine qui reçoit des emails', function (): void {
        $this->post('/inscription', protectedSignup())->assertRedirect('/inscription/merci');

        expect(Subscriber::sole()->email)->toBe('lectrice@exemple.fr');
    });
});

describe('limite par IP', function (): void {
    it('bloque une même adresse IP au-delà de la limite, avec une page en français, sans rien garder', function (): void {
        config(['lacrue.signup.per_minute' => 3, 'lacrue.signup.per_day' => 100]);

        foreach (range(1, 3) as $i) {
            $this->post('/inscription', protectedSignup(['email' => "lectrice{$i}@exemple.fr"]))->assertRedirect('/inscription/merci');
        }

        $this->post('/inscription', protectedSignup(['email' => 'lectrice4@exemple.fr']))
            ->assertStatus(429)
            ->assertSee('Trop d’essais')
            ->assertSee('<html lang="fr">', false);

        expect(Subscriber::count())->toBe(3);
    });

    it('compte chaque adresse IP à part', function (): void {
        config(['lacrue.signup.per_minute' => 1, 'lacrue.signup.per_day' => 100]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])->post('/inscription', protectedSignup(['email' => 'a@exemple.fr']))->assertRedirect('/inscription/merci');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])->post('/inscription', protectedSignup(['email' => 'b@exemple.fr']))->assertRedirect('/inscription/merci');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])->post('/inscription', protectedSignup(['email' => 'c@exemple.fr']))->assertStatus(429);

        expect(Subscriber::count())->toBe(2);
    });
});

describe('garde-fous de l’instance (T46)', function (): void {
    it('n’accepte un jeton de formulaire qu’une fois, sans rien dire au robot', function (): void {
        $first = protectedSignup(['email' => 'a@exemple.fr']);
        $this->post('/inscription', $first)->assertRedirect('/inscription/merci');
        $this->post('/inscription', ['email' => 'b@exemple.fr'] + $first)->assertRedirect('/inscription/merci');

        expect(Subscriber::pluck('email')->all())->toBe(['a@exemple.fr']);
    });

    it('donne un jeton différent à deux pages affichées dans la même seconde', function (): void {
        $now = Carbon::now()->toDateTimeImmutable();

        expect(app(FormToken::class)->issue($now))->not->toBe(app(FormToken::class)->issue($now));
    });

    it('suspend les inscriptions au-delà du plafond de l’instance, toutes IP confondues, et le note une fois', function (): void {
        config(['lacrue.signup.global_per_hour' => 2, 'lacrue.signup.per_minute' => 100]);
        Log::spy();

        foreach (['a', 'b'] as $i => $name) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])->post('/inscription', protectedSignup(['email' => "{$name}@exemple.fr"]))->assertRedirect('/inscription/merci');
        }
        foreach (['c', 'd'] as $name) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->post('/inscription', protectedSignup(['email' => "{$name}@exemple.fr"]))
                ->assertStatus(429)
                ->assertSee('Beaucoup d’inscriptions en ce moment');
        }

        expect(Subscriber::count())->toBe(2);
        Log::shouldHaveReceived('warning')->once();
    });

    it('ne compte pas les envois de robots dans le plafond', function (): void {
        config(['lacrue.signup.global_per_hour' => 1, 'lacrue.signup.per_minute' => 100]);

        foreach (range(1, 3) as $i) {
            $this->post('/inscription', protectedSignup(['email' => "robot{$i}@exemple.fr", 'website' => 'https://spam.example']));
        }
        $this->post('/inscription', protectedSignup(['email' => 'lectrice@exemple.fr']))->assertRedirect('/inscription/merci');

        expect(Subscriber::pluck('email')->all())->toBe(['lectrice@exemple.fr']);
    });
});
