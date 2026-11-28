<?php

declare(strict_types=1);

use App\Domain\Subscriptions\Signup;
use App\Domain\Subscriptions\SignupData;
use App\Domain\Subscriptions\WelcomeLinks;
use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Http\Controllers\Site\PreferencesController;
use App\Jobs\SendEdition;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Edition;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $feed = $media->feeds()->create(['url' => 'https://basta.example/feed']);
    foreach (range(21, 25) as $d) {
        $a = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => "a{$d}", 'url' => "https://basta.example/{$d}", 'title' => "Article {$d}", 'published_at' => "2026-11-{$d} 05:00:00", 'first_seen_at' => "2026-11-{$d} 05:10:00"]);
        $a->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
    }
});

afterEach(fn () => Carbon::setTestNow());

function subscriberAt(string $paris, array $extra = []): Subscriber
{
    Carbon::setTestNow(Carbon::parse($paris, 'Europe/Paris')->utc());
    $s = Subscriber::create($extra + ['email' => 'lecteur@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => now(), 'confirmed_at' => now()]);
    $s->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);

    return $s;
}

function runAt(string $paris): void
{
    Carbon::setTestNow(Carbon::parse($paris, 'Europe/Paris')->utc());
    test()->artisan('lacrue:send-due')->assertSuccessful();
}

describe('la file ne renvoie pas une lettre à qui s’est désinscrit ou mis en pause entre-temps', function (): void {
    it('annule l’édition au moment de l’envoi', function (array $change): void {
        Mail::fake();
        Queue::fake();
        $subscriber = subscriberAt('2026-11-22 12:00');
        runAt('2026-11-23 07:00');
        $edition = Edition::sole();
        $job = Queue::pushed(SendEdition::class)->first();

        $subscriber->update($change);
        $job->handle();

        Mail::assertNothingSent();
        expect($edition->refresh()->status)->toBe(EditionStatus::Cancelled);
    })->with([
        'désinscrit' => [['status' => SubscriberStatus::Unsubscribed]],
        'en pause' => [['paused_until' => '2026-12-01']],
    ]);
});

describe('le rattrapage n’envoie que les heures dues', function (): void {
    beforeEach(fn () => Mail::fake());

    it('pas d’édition pour une heure passée avant la confirmation', function (): void {
        subscriberAt('2026-11-23 07:10');
        runAt('2026-11-23 07:12');

        Mail::assertNothingSent();
    });

    it('pas de seconde lettre le même matin après un changement d’heure', function (): void {
        $subscriber = subscriberAt('2026-11-22 12:00');
        runAt('2026-11-23 07:00');
        Carbon::setTestNow(Carbon::parse('2026-11-23 07:40', 'Europe/Paris')->utc());
        $subscriber->preferences->update(['send_times' => ['07:30']]);
        runAt('2026-11-23 07:41');

        expect(Mail::sent(EditionMail::class)->count())->toBe(1);
    });

    it('pas d’édition pour une heure tombée pendant la pause', function (): void {
        subscriberAt('2026-11-22 12:00', ['paused_until' => Carbon::parse('2026-11-23 07:05', 'Europe/Paris')->utc()]);
        runAt('2026-11-23 07:10');

        Mail::assertNothingSent();
        runAt('2026-11-24 07:00');
        expect(Mail::sent(EditionMail::class)->count())->toBe(1);
    });

    it('rattrape toujours une passe manquée de quelques minutes', function (): void {
        subscriberAt('2026-11-22 12:00');
        runAt('2026-11-23 07:12');

        expect(Mail::sent(EditionMail::class)->count())->toBe(1);
    });
});

it('ne plante pas quand la même adresse est inscrite deux fois au même instant (double clic)', function (): void {
    // Une requête concurrente insère la même adresse entre la lecture et l'enregistrement.
    Subscriber::creating(function (Subscriber $s): void {
        if (Subscriber::where('email', $s->email)->doesntExist()) {
            DB::table('subscribers')->insert(['email' => $s->email, 'status' => 'pending', 'preferences_key' => str_repeat('b', 64), 'subscribed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    $data = new SignupData('double@exemple.fr', Frequency::Daily, ['07:00'], null, ['sante'], [], false, false, false);

    try {
        expect(app(Signup::class)->register($data))->toBeNull();
    } finally {
        Subscriber::flushEventListeners();
    }
});

it('dit à un lecteur désinscrit que le lien de confirmation ne vaut plus', function (): void {
    $subscriber = subscriberAt('2026-11-22 12:00', ['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);
    $url = app(WelcomeLinks::class)->confirm($subscriber);
    $subscriber->update(['status' => SubscriberStatus::Unsubscribed]);

    $this->get($url)->assertStatus(410)->assertSee('n’existe plus');
    $this->post($url)->assertStatus(410);
    expect($subscriber->refresh()->status)->toBe(SubscriberStatus::Unsubscribed);
});

it('masque correctement une adresse accentuée', function (): void {
    expect(PreferencesController::mask('zoé@exemple.fr'))->toBe('z••@exemple.fr')
        ->and(PreferencesController::mask('camille@exemple.fr'))->toBe('c••••••@exemple.fr');
});
