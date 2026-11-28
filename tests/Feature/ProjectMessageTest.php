<?php

declare(strict_types=1);

use App\Domain\Sending\ProjectMessages;
use App\Domain\Subscriptions\FormToken;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Media;
use App\Models\ProjectMessage;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Données de départ datées d'avant les envois testés, quelle que soit la date réelle du jour.
    Carbon::setTestNow('2026-11-01 12:00:00');
    Mail::fake();
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $feed = $media->feeds()->create(['url' => 'https://basta.example/feed']);
    foreach (range(20, 30) as $day) {
        $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => "a{$day}", 'url' => "https://basta.example/{$day}", 'title' => "Article du {$day}", 'published_at' => "2026-11-{$day} 05:00:00", 'first_seen_at' => "2026-11-{$day} 05:10:00"]);
        $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
    }
});

afterEach(fn () => Carbon::setTestNow());

function messageReader(string $email, Frequency $frequency, array $times, ?int $weeklyDay = null): Subscriber
{
    $subscriber = Subscriber::create(['email' => $email, 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
    $subscriber->preferences()->create(['frequency' => $frequency, 'send_times' => $times, 'weekly_day' => $weeklyDay, 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);

    return $subscriber;
}

function sendAt(string $paris): void
{
    Carbon::setTestNow(Carbon::parse($paris, 'Europe/Paris')->utc());
    test()->artisan('lacrue:send-due')->assertSuccessful();
}

/** @return list<?string> le mot de chaque lettre reçue par cette adresse, dans l'ordre */
function wordsFor(string $email): array
{
    return Mail::sent(EditionMail::class, fn (EditionMail $m): bool => $m->hasTo($email))
        ->map(fn (EditionMail $m): ?string => $m->edition->projectMessage)->values()->all();
}

it('glisse le mot une seule fois dans le prochain envoi de chaque abonné, quel que soit son rythme', function (): void {
    messageReader('deux@exemple.fr', Frequency::TwiceDaily, ['07:00', '18:30']);
    messageReader('hebdo@exemple.fr', Frequency::Weekly, ['08:00'], 6);
    app(ProjectMessages::class)->publish('Nous cherchons des testeurs pour la version mobile.');

    foreach (['2026-11-23 07:00', '2026-11-23 18:30', '2026-11-24 07:00', '2026-11-28 08:00', '2026-11-28 18:30', '2026-12-05 08:00'] as $time) {
        sendAt($time);
    }

    expect(wordsFor('deux@exemple.fr'))->toBe(['Nous cherchons des testeurs pour la version mobile.', null, null, null])
        ->and(wordsFor('hebdo@exemple.fr'))->toBe(['Nous cherchons des testeurs pour la version mobile.', null]);
});

it('ne glisse jamais le mot dans la lettre de bienvenue', function (): void {
    app(ProjectMessages::class)->publish('Un mot important.');

    $this->post('/inscription', [
        'email' => 'nouvelle@exemple.fr', 'frequency' => 'daily', 'time_1' => '07:00', 'themes' => ['sante'],
        'form_token' => app(FormToken::class)->issue(Carbon::now()->subMinute()->toDateTimeImmutable()),
    ]);

    Mail::assertSent(EditionMail::class, fn (EditionMail $m): bool => $m->edition->welcome && $m->edition->projectMessage === null);
});

it('n’a qu’un message actif à la fois : un nouveau remplace l’ancien et part aussi à ceux qui avaient l’ancien', function (): void {
    messageReader('un@exemple.fr', Frequency::Daily, ['07:00']);
    $messages = app(ProjectMessages::class);
    $first = $messages->publish('Premier mot.');
    sendAt('2026-11-23 07:00');

    $second = $messages->publish('Second mot.');
    sendAt('2026-11-24 07:00');
    sendAt('2026-11-25 07:00');

    expect(ProjectMessage::where('is_active', true)->pluck('id')->all())->toBe([$second->id])
        ->and($first->refresh()->is_active)->toBeFalse()
        ->and(wordsFor('un@exemple.fr'))->toBe(['Premier mot.', 'Second mot.', null]);
});

it('ne glisse plus un mot retiré', function (): void {
    messageReader('un@exemple.fr', Frequency::Daily, ['07:00']);
    app(ProjectMessages::class)->publish('Mot retiré.');
    app(ProjectMessages::class)->withdraw();

    sendAt('2026-11-23 07:00');

    expect(wordsFor('un@exemple.fr'))->toBe([null]);
});

it('garde le mot pour la lettre suivante quand une édition est vide', function (): void {
    messageReader('un@exemple.fr', Frequency::Daily, ['07:00']);
    app(ProjectMessages::class)->publish('Mot patient.');
    Article::where('first_seen_at', '<', '2026-11-25')->delete();

    sendAt('2026-11-20 07:00'); // aucun article : édition vide
    sendAt('2026-11-25 07:00');

    expect(wordsFor('un@exemple.fr'))->toBe(['Mot patient.']);
});

describe('l’administration', function (): void {
    it('permet d’écrire, publier et retirer le mot', function (): void {
        $this->actingAs(adminUser())->get('/admin/mot')->assertOk()->assertSee('Aucun mot en cours');

        $this->actingAs(adminUser())->post('/admin/mot', ['body' => "Bonjour,\n<b>merci</b> de votre fidélité."])->assertRedirect('/admin/mot');
        $this->actingAs(adminUser())->get('/admin/mot')
            ->assertSee('Mot en cours')
            ->assertSee('&lt;b&gt;merci&lt;/b&gt;', false)
            ->assertSee('0 abonné l’a reçu');

        $this->actingAs(adminUser())->post('/admin/mot/retirer')->assertRedirect('/admin/mot');
        expect(app(ProjectMessages::class)->active())->toBeNull();
    });

    it('refuse un mot vide ou trop long', function (): void {
        $this->actingAs(adminUser())->post('/admin/mot', ['body' => '  '])->assertSessionHasErrors('body');
        $this->actingAs(adminUser())->post('/admin/mot', ['body' => str_repeat('a', 601)])->assertSessionHasErrors('body');

        expect(ProjectMessage::count())->toBe(0);
    });

    it('est fermée sans connexion', function (): void {
        $this->get('/admin/mot')->assertRedirect('/admin/login');
        $this->post('/admin/mot', ['body' => 'pirate'])->assertRedirect('/admin/login');
        expect(ProjectMessage::count())->toBe(0);
    });
});
