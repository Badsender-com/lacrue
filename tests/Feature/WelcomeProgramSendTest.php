<?php

declare(strict_types=1);

use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-01 12:00:00');
    Mail::fake();
    config(['lacrue.social' => ['Mastodon' => 'https://piaille.fr/@lacrue', 'Bluesky' => 'https://bsky.app/profile/lacrue.media', 'Instagram' => null]]);
    foreach (['basta' => 'Basta!', 'reporterre' => 'Reporterre'] as $slug => $name) {
        $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/", 'follow_status' => 'included', 'country' => 'FR']);
        $feed = $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);
        foreach (range(1, 9) as $i) {
            $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => "{$slug}-{$i}", 'url' => "https://{$slug}.example/{$i}", 'title' => "{$name} article {$i}", 'published_at' => "2026-11-2{$i} 05:00:00", 'first_seen_at' => "2026-11-2{$i} 05:10:00"]);
            $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
        }
    }
});

afterEach(fn () => Carbon::setTestNow());

function welcomeReader(array $extra = []): Subscriber
{
    $subscriber = Subscriber::create($extra + ['email' => 'bienvenue@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01', 'last_reconfirmed_at' => '2026-11-01']);
    $subscriber->preferences()->create([
        'frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'],
        'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20,
    ]);

    return $subscriber;
}

/** Envoie la lettre de 7 h (heure de Paris) du jour donné et rend son HTML et son texte. */
function sendMorning(string $day): array
{
    Carbon::setTestNow(Carbon::parse($day.' 07:00', 'Europe/Paris')->utc());
    test()->artisan('lacrue:send-due')->assertSuccessful();
    $mail = Mail::sent(EditionMail::class)->last();

    return $mail === null ? ['', ''] : [$mail->render(), view('mail.edition-text', ['view' => $mail->edition])->render()];
}

it('montre les quatre encarts dans l’ordre, un par lettre, puis revient au titre habituel', function (): void {
    $subscriber = welcomeReader();
    $titles = [];
    foreach (['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] as $day) {
        [$html] = sendMorning($day);
        preg_match('#<h1[^>]*>(.*?)</h1>#s', $html, $m);
        $titles[] = html_entity_decode(trim($m[1] ?? ''), ENT_QUOTES);
    }

    expect($titles)->toBe([
        'Découvrez les 2 médias de La Crue',
        'Participez à la montée du niveau',
        'Faites monter la crue sur les réseaux',
        'Affinez votre lettre, média par média',
        'Le niveau monte : 2 médias à lire à la source',
    ])->and($subscriber->fresh()->welcome_steps_sent)->toBe(4);
});

it('met les liens des réseaux sans paramètre de suivi, dans le HTML et le texte', function (): void {
    welcomeReader(['welcome_steps_sent' => 2]);

    [$html, $text] = sendMorning('2026-11-23');

    expect($html)->toContain('href="https://piaille.fr/@lacrue"')
        ->toContain('href="https://bsky.app/profile/lacrue.media"')
        ->not->toContain('Instagram')
        ->and($text)->toContain('LES RÉSEAUX')
        ->toContain('Mastodon : https://piaille.fr/@lacrue');
});

it('laisse la place à « Vous lisez toujours ? » et garde l’étape pour la lettre suivante', function (): void {
    $subscriber = welcomeReader(['last_reconfirmed_at' => '2026-08-01', 'confirmed_at' => '2026-08-01', 'subscribed_at' => '2026-08-01']);

    [$html] = sendMorning('2026-11-23');

    expect($html)->toContain('Oui, je lis toujours')
        ->not->toContain('Découvrez les')
        ->and($subscriber->fresh()->welcome_steps_sent)->toBe(0);
});

it('n’avance pas quand la lettre n’est pas envoyée', function (): void {
    $subscriber = welcomeReader();
    Article::query()->delete();

    sendMorning('2026-11-23');

    expect($subscriber->fresh()->welcome_steps_sent)->toBe(0);
});
