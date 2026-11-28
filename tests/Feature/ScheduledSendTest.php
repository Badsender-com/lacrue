<?php

declare(strict_types=1);

use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Jobs\SendEdition;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Edition;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Données de départ datées d'avant les envois testés, quelle que soit la date réelle du jour.
    Carbon::setTestNow('2026-11-01 12:00:00');
    Mail::fake();
    foreach (['basta' => 'Basta!', 'reporterre' => 'Reporterre'] as $slug => $name) {
        $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/", 'follow_status' => 'included', 'country' => 'FR']);
        $feed = $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);
        foreach (range(1, 3) as $i) {
            $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => "{$slug}-{$i}", 'url' => "https://{$slug}.example/{$i}", 'title' => "{$name} article {$i}", 'published_at' => "2026-11-2{$i} 05:00:00", 'first_seen_at' => "2026-11-2{$i} 05:10:00"]);
            $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
        }
    }
});

afterEach(fn () => Carbon::setTestNow());

function reader(string $email, Frequency $frequency, array $times, ?int $weeklyDay = null, SubscriberStatus $status = SubscriberStatus::Active, array $extra = []): Subscriber
{
    $subscriber = Subscriber::create($extra + ['email' => $email, 'status' => $status, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => '2026-11-01', 'confirmed_at' => $status === SubscriberStatus::Pending ? null : '2026-11-01']);
    $subscriber->preferences()->create([
        'frequency' => $frequency, 'send_times' => $times, 'weekly_day' => $weeklyDay, 'themes' => ['sante'],
        'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20,
    ]);

    return $subscriber;
}

/** Fait tourner la commande comme le planificateur, toutes les $step minutes, sur une journée (heure de Paris). */
function runDay(string $day, int $step = 10): void
{
    $start = Carbon::parse($day.' 00:00', 'Europe/Paris');
    for ($t = $start->copy(); $t->lt($start->copy()->addDay()); $t->addMinutes($step)) {
        Carbon::setTestNow($t->copy()->utc());
        test()->artisan('lacrue:send-due')->assertSuccessful();
    }
}

function sentTo(string $email): int
{
    return Mail::sent(EditionMail::class, fn (EditionMail $m): bool => $m->hasTo($email))->count();
}

it('envoie exactement deux lettres par jour à un abonné biquotidien, aux bonnes heures', function (): void {
    $subscriber = reader('deux@exemple.fr', Frequency::TwiceDaily, ['07:00', '18:30']);

    runDay('2026-11-23');

    expect(sentTo('deux@exemple.fr'))->toBe(2)
        ->and($subscriber->editions()->orderBy('scheduled_for')->get()->map(fn (Edition $e) => $e->scheduled_for->setTimezone('Europe/Paris')->format('H:i'))->all())->toBe(['07:00', '18:30'])
        ->and($subscriber->editions()->pluck('status')->unique()->values()->all())->toBe([EditionStatus::Sent]);
});

it('n’envoie jamais deux fois la même édition, même si la commande est relancée', function (): void {
    reader('un@exemple.fr', Frequency::Daily, ['07:00']);

    foreach (['2026-11-23 06:00:00', '2026-11-23 06:00:30', '2026-11-23 06:05:00', '2026-11-23 06:14:00'] as $utc) {
        Carbon::setTestNow($utc);
        $this->artisan('lacrue:send-due')->assertSuccessful();
    }

    expect(sentTo('un@exemple.fr'))->toBe(1)
        ->and(Edition::count())->toBe(1);
});

it('rattrape un envoi manqué de quelques minutes, pas au-delà', function (): void {
    reader('retard@exemple.fr', Frequency::Daily, ['07:00']);
    config(['lacrue.send.catch_up_minutes' => 15]);

    Carbon::setTestNow('2026-11-23 06:20:00'); // 7 h 20 à Paris : trop tard
    $this->artisan('lacrue:send-due');
    expect(sentTo('retard@exemple.fr'))->toBe(0);

    Carbon::setTestNow('2026-11-24 06:12:00'); // 7 h 12 le lendemain : rattrapé
    $this->artisan('lacrue:send-due');
    expect(sentTo('retard@exemple.fr'))->toBe(1);
});

it('n’envoie rien aux abonnés en pause, en attente ou désinscrits', function (): void {
    reader('pause@exemple.fr', Frequency::Daily, ['07:00'], extra: ['paused_until' => '2026-12-01']);
    reader('attente@exemple.fr', Frequency::Daily, ['07:00'], status: SubscriberStatus::Pending);
    reader('parti@exemple.fr', Frequency::Daily, ['07:00'], status: SubscriberStatus::Unsubscribed);

    runDay('2026-11-23', 30);

    Mail::assertNothingSent();
    expect(Edition::count())->toBe(0);
});

it('reprend les envois à la fin de la pause', function (): void {
    reader('pause@exemple.fr', Frequency::Daily, ['07:00'], extra: ['paused_until' => '2026-11-23 12:00:00']);

    runDay('2026-11-23', 30);
    runDay('2026-11-24', 30);

    expect(sentTo('pause@exemple.fr'))->toBe(1);
});

it('envoie la lettre hebdomadaire le bon jour seulement', function (): void {
    reader('samedi@exemple.fr', Frequency::Weekly, ['08:00'], 6);

    foreach (['2026-11-23', '2026-11-27', '2026-11-28', '2026-11-29'] as $day) {
        runDay($day, 30);
    }

    expect(Edition::sole()->scheduled_for->setTimezone('Europe/Paris')->format('Y-m-d H:i'))->toBe('2026-11-28 08:00');
});

it('enregistre l’édition, ses articles, les médias exposés et les articles parus', function (): void {
    $subscriber = reader('trace@exemple.fr', Frequency::Daily, ['07:00']);
    Carbon::setTestNow('2026-11-23 06:00:00');

    $this->artisan('lacrue:send-due');

    $edition = Edition::sole();
    expect($edition->subscriber_id)->toBe($subscriber->id)
        ->and($edition->items_count)->toBe(2)
        ->and($edition->media_count)->toBe(2)
        ->and($edition->subject)->toBeIn(['Basta! et Reporterre', 'Reporterre et Basta!'])
        ->and($edition->period_end->toDateTimeString())->toBe('2026-11-23 06:00:00')
        ->and($edition->period_start->lt($edition->period_end))->toBeTrue()
        ->and(DB::table('edition_items')->where('edition_id', $edition->id)->where('section', 'sante')->count())->toBe(2)
        ->and(DB::table('media_exposures')->where('theme', 'sante')->where('edition_date', '2026-11-23')->count())->toBe(2)
        ->and(DB::table('article_exposures')->where('section', 'sante')->where('frequency', 'daily')->count())->toBe(2);
});

it('n’envoie pas une édition vide, mais la garde comme vide', function (): void {
    reader('vide@exemple.fr', Frequency::Daily, ['07:00']);
    Article::query()->delete();
    Carbon::setTestNow('2026-11-23 06:00:00');

    $this->artisan('lacrue:send-due');

    Mail::assertNothingSent();
    expect(Edition::sole()->status)->toBe(EditionStatus::Empty);
});

it('compose la même sélection pour deux abonnés aux mêmes réglages', function (): void {
    reader('a@exemple.fr', Frequency::Daily, ['07:00']);
    reader('b@exemple.fr', Frequency::Daily, ['07:00']);
    Carbon::setTestNow('2026-11-23 06:00:00');

    $this->artisan('lacrue:send-due');

    $items = Edition::orderBy('id')->get()->map(fn (Edition $e) => DB::table('edition_items')->where('edition_id', $e->id)->orderBy('position')->pluck('article_id')->all());
    expect($items[0])->toBe($items[1]);
});

it('ne charge les articles de la fenêtre qu’une fois pour tous les abonnés', function (): void {
    foreach (range(1, 5) as $i) {
        reader("lecteur{$i}@exemple.fr", Frequency::Daily, ['07:00']);
    }
    Carbon::setTestNow('2026-11-23 06:00:00');
    $loads = 0;
    DB::listen(function ($query) use (&$loads): void {
        if (preg_match('/from "articles" where .*first_seen_at/i', $query->sql) === 1) {
            $loads++;
        }
    });

    $this->artisan('lacrue:send-due');

    expect(Edition::count())->toBe(5)->and($loads)->toBe(1);
});

it('limite le débit d’envoi par la file', function (): void {
    expect(collect((new SendEdition(1))->middleware())->contains(fn ($m) => $m instanceof RateLimited))->toBeTrue();
});

it('est planifiée chaque minute', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains((string) $e->command, 'lacrue:send-due'));

    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('* * * * *');
});

it('efface chaque jour les envois en échec, qui contiennent l’adresse', function (): void {
    $events = collect(app(Schedule::class)->events())->map->command->filter()->implode(' ');

    expect($events)->toContain('queue:prune-failed')->toContain('--hours=168');
});

it('efface les éditions de plus de 90 jours, et elles seules', function (): void {
    $subscriber = reader('vieux@exemple.fr', Frequency::Daily, ['07:00']);
    foreach (['2026-08-20 06:00:00', '2026-08-25 06:00:00'] as $at) {
        $e = $subscriber->editions()->create(['scheduled_for' => $at, 'period_start' => $at, 'period_end' => $at, 'status' => EditionStatus::Sent]);
        DB::table('edition_items')->insert(['edition_id' => $e->id, 'article_id' => Article::first()->id, 'section' => 'sante', 'position' => 1]);
    }
    Carbon::setTestNow('2026-11-21 12:00:00'); // 20 août : 93 jours ; 25 août : 88 jours

    $this->artisan('lacrue:purge-editions')->expectsOutputToContain('1 édition effacée')->assertSuccessful();

    expect(Edition::pluck('scheduled_for')->map->toDateString()->all())->toBe(['2026-08-25'])
        ->and(DB::table('edition_items')->count())->toBe(1);
});
