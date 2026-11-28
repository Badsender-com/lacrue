<?php

declare(strict_types=1);

use App\Enums\SubscriberStatus;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    $this->secret = base64_encode(str_repeat('s', 48));
    config(['services.sweego.webhook_secret' => $this->secret]);
    $this->subscriber = Subscriber::create(['email' => 'camille@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => str_repeat('ab', 32), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, mixed>  $event
 */
function sweegoEvent(array $event, ?string $secret = null, ?string $id = null, ?int $timestamp = null): TestResponse
{
    $body = (string) json_encode($event + ['event_id' => $id ?? bin2hex(random_bytes(8)), 'channel' => 'email', 'timestamp' => now()->toIso8601String()]);
    $id ??= bin2hex(random_bytes(16));
    $timestamp = (string) ($timestamp ?? now()->getTimestamp());
    $key = (string) base64_decode($secret ?? test()->secret, true);
    $signature = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));

    return test()->call('POST', '/webhooks/sweego', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => $id,
        'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
        'HTTP_WEBHOOK_SIGNATURE' => $signature,
    ], $body);
}

function deliveryStat(string $column): int
{
    return (int) DB::table('delivery_stats')->where('day', '2026-11-24')->value($column);
}

describe('le webhook Sweego', function (): void {
    it('refuse une signature invalide sans rien lire ni changer', function (): void {
        sweegoEvent(['event_type' => 'hard_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 550, 'details' => '(550 5.1.1 unknown)'], base64_encode(str_repeat('x', 48)))
            ->assertStatus(401);

        expect(Subscriber::count())->toBe(1)->and(DB::table('delivery_stats')->count())->toBe(0);
    });

    it('refuse un envoi rejoué hors délai', function (): void {
        sweegoEvent(['event_type' => 'complaint', 'recipient' => 'camille@exemple.fr'], timestamp: now()->subMinutes(10)->getTimestamp())->assertStatus(401);

        expect(Subscriber::count())->toBe(1);
    });

    it('n’existe pas tant qu’aucun secret n’est configuré', function (): void {
        config(['services.sweego.webhook_secret' => '']);

        sweegoEvent(['event_type' => 'complaint', 'recipient' => 'camille@exemple.fr'])->assertNotFound();
        expect(Subscriber::count())->toBe(1);
    });

    it('efface l’abonné sur un rebond définitif, sans écrire son adresse dans le journal', function (): void {
        Log::spy();

        sweegoEvent(['event_type' => 'hard_bounce', 'recipient' => 'Camille@Exemple.fr', 'response_code' => 550, 'details' => 'to=camille@exemple.fr (550 5.1.1 The email account does not exist)'])
            ->assertOk()->assertHeaderMissing('Set-Cookie');

        expect(Subscriber::count())->toBe(0)
            ->and(deliveryStat('hard_bounces'))->toBe(1)
            ->and(deliveryStat('erased'))->toBe(1);
        Log::shouldNotHaveReceived('info', [Mockery::on(fn ($m) => str_contains((string) $m, 'camille'))]);
    });

    it('efface l’abonné sur une plainte', function (): void {
        sweegoEvent(['event_type' => 'complaint', 'recipient' => 'camille@exemple.fr'])->assertOk();

        expect(Subscriber::count())->toBe(0)->and(deliveryStat('complaints'))->toBe(1);
    });

    it('garde l’abonné quand le refus vient de l’expéditeur, et le compte à part', function (): void {
        sweegoEvent(['event_type' => 'hard_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 550, 'details' => '(550 5.7.26 Unauthenticated email)'])->assertOk();

        expect(Subscriber::count())->toBe(1)->and(deliveryStat('sender_side'))->toBe(1)->and(deliveryStat('erased'))->toBe(0);
    });

    it('garde l’abonné après un rebond temporaire isolé', function (): void {
        sweegoEvent(['event_type' => 'soft_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 452, 'details' => '(452 User quota exceeded)'])->assertOk();
        sweegoEvent(['event_type' => 'soft_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 452, 'details' => '(452 User quota exceeded)'])->assertOk();

        expect(Subscriber::count())->toBe(1)
            ->and(deliveryStat('soft_bounces'))->toBe(2)
            ->and(DB::table('subscriber_soft_bounces')->count())->toBe(1);
    });

    it('efface l’abonné après des rebonds temporaires sur 5 jours différents en 30 jours', function (): void {
        foreach (['2026-10-28', '2026-11-05', '2026-11-12', '2026-11-20'] as $day) {
            DB::table('subscriber_soft_bounces')->insert(['subscriber_id' => $this->subscriber->id, 'day' => $day]);
        }

        sweegoEvent(['event_type' => 'soft_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 452, 'details' => '(452 User quota exceeded)'])->assertOk();

        expect(Subscriber::count())->toBe(0)
            ->and(DB::table('subscriber_soft_bounces')->count())->toBe(0)
            ->and(deliveryStat('erased'))->toBe(1);
    });

    it('ne compte pas les jours sortis de la fenêtre de 30 jours', function (): void {
        foreach (['2026-10-01', '2026-10-10', '2026-10-20', '2026-11-20'] as $day) {
            DB::table('subscriber_soft_bounces')->insert(['subscriber_id' => $this->subscriber->id, 'day' => $day]);
        }

        sweegoEvent(['event_type' => 'soft_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 452, 'details' => '(452 quota)'])->assertOk();

        expect(Subscriber::count())->toBe(1);
    });

    it('traite une seule fois un même événement renvoyé par Sweego', function (): void {
        sweegoEvent(['event_type' => 'soft_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 452, 'details' => '(452 quota)'], id: 'evt-1')->assertOk();
        sweegoEvent(['event_type' => 'soft_bounce', 'recipient' => 'camille@exemple.fr', 'response_code' => 452, 'details' => '(452 quota)'], id: 'evt-1')->assertOk();

        expect(deliveryStat('soft_bounces'))->toBe(1);
    });

    it('laisse Sweego réessayer un événement dont le traitement a échoué', function (): void {
        Schema::drop('delivery_stats'); // la base refuse l'écriture
        $this->withoutExceptionHandling();

        expect(fn () => sweegoEvent(['event_type' => 'complaint', 'recipient' => 'camille@exemple.fr'], id: 'evt-2'))->toThrow(QueryException::class)
            ->and(Cache::has('sweego-webhook:'.hash('sha256', 'evt-2')))->toBeFalse();
    });

    it('accepte sans rien faire une adresse inconnue ou un événement non suivi', function (): void {
        sweegoEvent(['event_type' => 'hard_bounce', 'recipient' => 'inconnu@exemple.fr', 'response_code' => 550, 'details' => '(550 5.1.1)'])->assertOk();
        sweegoEvent(['event_type' => 'delivered', 'recipient' => 'camille@exemple.fr'])->assertOk();

        expect(Subscriber::count())->toBe(1);
    });

    it('refuse un corps qui n’est pas du JSON ou trop gros', function (): void {
        $id = 'x1';
        $ts = (string) now()->getTimestamp();
        $body = str_repeat('a', 70_000);
        $sig = base64_encode(hash_hmac('sha256', "{$id}.{$ts}.{$body}", (string) base64_decode($this->secret, true), true));

        $this->call('POST', '/webhooks/sweego', [], [], [], ['HTTP_WEBHOOK_ID' => $id, 'HTTP_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_WEBHOOK_SIGNATURE' => $sig], $body)->assertStatus(413);
    });
});

it('efface les jours de rebond temporaire sortis de la fenêtre', function (): void {
    DB::table('subscriber_soft_bounces')->insert([
        ['subscriber_id' => $this->subscriber->id, 'day' => '2026-10-01'],
        ['subscriber_id' => $this->subscriber->id, 'day' => '2026-11-20'],
    ]);

    $this->artisan('lacrue:purge-soft-bounces')->assertSuccessful();

    expect(DB::table('subscriber_soft_bounces')->pluck('day')->all())->toBe(['2026-11-20']);
});

it('montre les compteurs dans l’administration, sans aucune adresse', function (): void {
    sweegoEvent(['event_type' => 'complaint', 'recipient' => 'camille@exemple.fr'])->assertOk();
    $admin = User::factory()->create(['two_factor_confirmed_at' => now()]);

    $this->actingAs($admin)->get('/admin/inscriptions')
        ->assertOk()->assertSee('Rebonds et plaintes')->assertDontSee('camille');
});

it('donne dans le registre vie privée les durées des rebonds lues dans la configuration', function (): void {
    config(['lacrue.delivery.soft_bounce_days' => 7, 'lacrue.delivery.soft_bounce_window_days' => 45]);

    $this->get('/confidentialite')->assertOk()->assertSee('7 jours différents en 45 jours')->assertDontSee('{delivery.');
});
