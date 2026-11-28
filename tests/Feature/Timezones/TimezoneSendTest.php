<?php

declare(strict_types=1);

use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Edition;
use App\Models\Media;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
| T41 : envois à l'heure locale du lecteur (Paris, Montréal, La Réunion, Casablanca), changements
| d'heure, changement de fuseau sans double envoi ni envoi manqué, dates et Expires de la lettre.
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-01-01 12:00:00');
    Mail::fake();
    foreach (['basta' => 'Basta!', 'reporterre' => 'Reporterre', 'mediapart' => 'Mediapart'] as $slug => $name) {
        $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/", 'follow_status' => 'included', 'country' => 'FR']);
        $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);
    }
});

afterEach(fn () => Carbon::setTestNow());

/** Articles en santé, publiés dans les heures qui précèdent un instant (UTC). */
function zoneArticles(string $utc, int $perMedia = 2): void
{
    // Décalage par rang du média, pas par identifiant : sur PostgreSQL, les séquences avancent d'un test à l'autre.
    foreach (Media::with('feeds')->orderBy('id')->get()->values() as $rank => $media) {
        foreach (range(1, $perMedia) as $i) {
            $at = CarbonImmutable::parse($utc, 'UTC')->subHours($i * 3 + $rank + 1);
            $article = Article::create(['media_id' => $media->id, 'feed_id' => $media->feeds->first()->id, 'guid' => "{$media->slug}-{$utc}-{$i}", 'url' => "https://{$media->slug}.example/{$at->timestamp}-{$i}", 'title' => "{$media->name} {$i} du {$utc}", 'published_at' => $at, 'first_seen_at' => $at->addMinutes(5)]);
            $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
        }
    }
}

/** @param  array<string, mixed>  $extra */
function zoneReader(string $email, ?string $timezone, Frequency $frequency = Frequency::Daily, array $times = ['07:00'], ?int $weeklyDay = null, array $extra = []): Subscriber
{
    $subscriber = Subscriber::create($extra + ['email' => $email, 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => '2025-12-01', 'confirmed_at' => '2025-12-01']);
    $subscriber->preferences()->create([
        'frequency' => $frequency, 'send_times' => $times, 'weekly_day' => $weeklyDay, 'themes' => ['sante'],
        'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20,
    ] + ($timezone === null ? [] : ['timezone' => $timezone])); // sans fuseau : valeur par défaut de la colonne

    return $subscriber;
}

/** Fait tourner la commande toutes les $step minutes, de $fromUtc (inclus) à $toUtc (exclu). */
function runBetween(string $fromUtc, string $toUtc, int $step = 10): void
{
    $end = CarbonImmutable::parse($toUtc, 'UTC');
    for ($t = CarbonImmutable::parse($fromUtc, 'UTC'); $t->lt($end); $t = $t->addMinutes($step)) {
        Carbon::setTestNow($t);
        test()->artisan('lacrue:send-due')->assertSuccessful();
    }
}

/** @return list<string> heures d'envoi enregistrées, « AAAA-MM-JJ HH:MM » dans un fuseau */
function slotsOf(Subscriber $subscriber, string $zone = 'UTC'): array
{
    return $subscriber->editions()->where('status', '!=', EditionStatus::Cancelled)->orderBy('scheduled_for')->get()
        ->map(fn (Edition $e): string => $e->scheduled_for->setTimezone($zone)->format('Y-m-d H:i'))->all();
}

function lastMailTo(string $email): EditionMail
{
    $mails = Mail::sent(EditionMail::class, fn (EditionMail $m): bool => $m->hasTo($email));
    expect($mails)->not->toBeEmpty();

    return $mails->last();
}

describe('l’heure locale du lecteur', function (): void {
    it('envoie à 7 h à Montréal, en hiver (12 h UTC) comme en été (11 h UTC)', function (): void {
        $reader = zoneReader('montreal@exemple.fr', 'America/Toronto');

        runBetween('2026-01-15 00:00', '2026-01-16 00:00', 30);
        runBetween('2026-07-15 00:00', '2026-07-16 00:00', 30);

        expect(slotsOf($reader))->toBe(['2026-01-15 12:00', '2026-07-15 11:00'])
            ->and(slotsOf($reader, 'America/Toronto'))->toBe(['2026-01-15 07:00', '2026-07-15 07:00']);
    });

    it('suit le changement d’heure de Montréal (8 mars 2026), trois semaines avant celui de Paris', function (): void {
        $reader = zoneReader('montreal@exemple.fr', 'America/Toronto');
        $paris = zoneReader('paris@exemple.fr', 'Europe/Paris');

        runBetween('2026-03-07 00:00', '2026-03-10 00:00', 30);

        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-03-07 07:00', '2026-03-08 07:00', '2026-03-09 07:00'])
            ->and(slotsOf($reader))->toBe(['2026-03-07 12:00', '2026-03-08 11:00', '2026-03-09 11:00'])
            ->and(slotsOf($paris))->toBe(['2026-03-07 06:00', '2026-03-08 06:00', '2026-03-09 06:00']);
    });

    it('suit le retour à l’heure d’hiver à Montréal (1er novembre 2026) et à Paris (25 octobre)', function (): void {
        $reader = zoneReader('montreal@exemple.fr', 'America/Toronto');
        $paris = zoneReader('paris@exemple.fr', null);

        runBetween('2026-10-24 00:00', '2026-10-27 00:00', 30);
        runBetween('2026-10-31 00:00', '2026-11-03 00:00', 30);

        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-10-24 07:00', '2026-10-25 07:00', '2026-10-26 07:00', '2026-10-31 07:00', '2026-11-01 07:00', '2026-11-02 07:00'])
            ->and(slotsOf($reader))->toBe(['2026-10-24 11:00', '2026-10-25 11:00', '2026-10-26 11:00', '2026-10-31 11:00', '2026-11-01 12:00', '2026-11-02 12:00'])
            ->and(slotsOf($paris))->toBe(['2026-10-24 05:00', '2026-10-25 06:00', '2026-10-26 06:00', '2026-10-31 06:00', '2026-11-01 06:00', '2026-11-02 06:00']);
    });

    it('envoie à 7 h à La Réunion, sans bouger quand Paris change d’heure', function (): void {
        $reader = zoneReader('reunion@exemple.fr', 'Indian/Reunion');

        runBetween('2026-03-28 00:00', '2026-03-31 00:00', 30); // Paris passe à l’heure d’été le 29

        expect(slotsOf($reader))->toBe(['2026-03-28 03:00', '2026-03-29 03:00', '2026-03-30 03:00'])
            ->and(slotsOf($reader, 'Indian/Reunion'))->toBe(['2026-03-28 07:00', '2026-03-29 07:00', '2026-03-30 07:00']);
    });

    it('envoie à 7 h à Casablanca avant et pendant le ramadan (UTC+1 puis UTC+0)', function (): void {
        $reader = zoneReader('casablanca@exemple.fr', 'Africa/Casablanca');

        runBetween('2026-02-14 00:00', '2026-02-17 00:00', 30);

        expect(slotsOf($reader))->toBe(['2026-02-14 06:00', '2026-02-15 07:00', '2026-02-16 07:00']);
    });

    it('envoie la lettre hebdomadaire le bon jour local : samedi 22 h à Montréal, dimanche 4 h à Paris', function (): void {
        $reader = zoneReader('samedi@exemple.fr', 'America/Toronto', Frequency::Weekly, ['22:00'], 6);

        runBetween('2026-11-27 00:00', '2026-11-30 12:00', 30);

        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-11-28 22:00'])
            ->and(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-29 04:00']);
    });

    it('n’envoie pas deux lettres hebdomadaires quand le lecteur passe vers l’ouest le jour même', function (): void {
        zoneArticles('2026-11-29 12:00');
        $reader = zoneReader('ouest@exemple.fr', 'Asia/Tokyo', Frequency::Weekly, ['07:00'], 1);

        runBetween('2026-11-29 21:00', '2026-11-29 23:00', 10); // lundi 30 à 7 h à Tokyo = dimanche 22 h UTC
        expect(slotsOf($reader))->toBe(['2026-11-29 22:00']);

        Carbon::setTestNow('2026-11-29 23:00');
        $reader->preferences()->update(['timezone' => 'Pacific/Honolulu', 'updated_at' => now()]);
        runBetween('2026-11-29 23:00', '2026-12-01 12:00', 30); // lundi 7 h à Honolulu = lundi 17 h UTC

        expect(slotsOf($reader))->toBe(['2026-11-29 22:00']);

        runBetween('2026-12-07 12:00', '2026-12-07 18:00', 30); // la semaine suivante part normalement
        expect(slotsOf($reader))->toBe(['2026-11-29 22:00', '2026-12-07 17:00']);
    });

    it('envoie deux lettres par jour à Montréal, la seconde après minuit à Paris', function (): void {
        $reader = zoneReader('deux@exemple.fr', 'America/Toronto', Frequency::TwiceDaily, ['07:00', '18:30']);

        runBetween('2026-11-25 05:00', '2026-11-26 05:00', 10); // une journée de Montréal

        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-11-25 07:00', '2026-11-25 18:30'])
            ->and(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-25 13:00', '2026-11-26 00:30']);
    });

    it('rattrape une passe manquée de quelques minutes à l’heure locale, pas au-delà', function (): void {
        config(['lacrue.send.catch_up_minutes' => 15]);
        $reader = zoneReader('retard@exemple.fr', 'America/Toronto');

        Carbon::setTestNow('2026-11-24 12:20:00'); // 7 h 20 à Montréal : trop tard
        $this->artisan('lacrue:send-due');
        Carbon::setTestNow('2026-11-25 12:12:00'); // 7 h 12 le lendemain : rattrapé
        $this->artisan('lacrue:send-due');

        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-11-25 07:00']);
    });

    it('ne change rien pour les abonnés existants : fuseau de l’instance par défaut', function (): void {
        $reader = zoneReader('ancien@exemple.fr', null);

        expect($reader->preferences->fresh()->timezone)->toBe('Europe/Paris');
        runBetween('2026-11-23 00:00', '2026-11-24 00:00', 30);

        expect(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-23 07:00']);
    });

    it('lit un fuseau enregistré devenu inconnu comme celui de l’instance, sans erreur', function (): void {
        $reader = zoneReader('bizarre@exemple.fr', 'Europe/Paris');
        DB::table('subscriber_preferences')->where('subscriber_id', $reader->id)->update(['timezone' => 'Mars/Olympus']);

        runBetween('2026-11-23 05:30', '2026-11-23 06:30', 10);

        expect(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-23 07:00']);
    });
});

describe('la lettre dans le fuseau du lecteur', function (): void {
    it('date la lettre, ses articles et Expires à l’heure de Montréal', function (): void {
        // Mardi 24 novembre, 21 h à Montréal : déjà mercredi 3 h à Paris.
        $reader = zoneReader('soir@exemple.fr', 'America/Toronto', times: ['21:00']);
        zoneArticles('2026-11-25 02:00');
        Carbon::setTestNow('2026-11-25 02:00:00');

        $this->artisan('lacrue:send-due')->assertSuccessful();

        $mail = lastMailTo('soir@exemple.fr');
        $article = Article::query()->whereIn('id', DB::table('edition_items')->pluck('article_id'))->orderBy('published_at')->first();
        $articleDay = $article->published_at->setTimezone('America/Toronto')->locale('fr')->isoFormat('ddd D MMM');
        expect($mail->edition->dateLabel)->toBe('mardi 24 novembre 2026')
            ->and($mail->edition->expiresOn)->toBe('mercredi 25 novembre 2026')
            ->and($mail->headers()->text['Expires'])->toBe('Thu, 26 Nov 2026 02:00:00 +0000')
            ->and($mail->edition->settingsLine)->toStartWith('Votre lettre : chaque jour à 21 h (heure de Montréal)')
            ->and($mail->edition->subscribedOn)->toBe('30 novembre 2025')
            ->and(collect($mail->edition->sections)->flatMap->items->pluck('dateLabel')->all())->toContain($articleDay);
        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-11-24 21:00']);
    });

    it('garde la lettre d’un lecteur de Paris telle qu’avant', function (): void {
        zoneReader('paris@exemple.fr', 'Europe/Paris');
        zoneArticles('2026-11-23 06:00');
        Carbon::setTestNow('2026-11-23 06:00:00');

        $this->artisan('lacrue:send-due');

        $mail = lastMailTo('paris@exemple.fr');
        expect($mail->edition->dateLabel)->toBe('lundi 23 novembre 2026')
            ->and($mail->headers()->text['Expires'])->toBe('Tue, 24 Nov 2026 06:00:00 +0000')
            ->and($mail->edition->settingsLine)->toStartWith('Votre lettre : chaque jour à 7 h')
            ->and($mail->edition->settingsLine)->not->toContain('heure de');
    });

    it('donne à La Réunion la date réunionnaise et l’expiration au lendemain 7 h locale', function (): void {
        zoneReader('reunion@exemple.fr', 'Indian/Reunion');
        zoneArticles('2026-11-25 03:00');
        Carbon::setTestNow('2026-11-25 03:00:00');

        $this->artisan('lacrue:send-due');

        $mail = lastMailTo('reunion@exemple.fr');
        expect($mail->edition->dateLabel)->toBe('mercredi 25 novembre 2026')
            ->and($mail->headers()->text['Expires'])->toBe('Thu, 26 Nov 2026 03:00:00 +0000')
            ->and($mail->edition->settingsLine)->toContain('à 7 h (heure de La Réunion)');
    });

    it('n’ajoute pas de cookie ni de pixel : la lettre ne dit rien du fuseau dans ses liens', function (): void {
        zoneReader('montreal@exemple.fr', 'America/Toronto');
        zoneArticles('2026-11-25 12:00');
        Carbon::setTestNow('2026-11-25 12:00:00');

        $this->artisan('lacrue:send-due');

        $html = EditionMail::renderHtml(lastMailTo('montreal@exemple.fr')->edition);
        expect($html)->not->toContain('America')->not->toContain('Toronto')->not->toContain('timezone');
    });
});

describe('la sélection ne dépend pas du lecteur', function (): void {
    it('compose la même sélection pour deux lecteurs de Montréal aux mêmes réglages', function (): void {
        zoneReader('a@exemple.fr', 'America/Toronto');
        zoneReader('b@exemple.fr', 'America/Toronto');
        zoneArticles('2026-11-25 12:00', 4);
        Carbon::setTestNow('2026-11-25 12:00:00');

        $this->artisan('lacrue:send-due');

        $items = Edition::orderBy('id')->get()->map(fn (Edition $e) => DB::table('edition_items')->where('edition_id', $e->id)->orderBy('position')->pluck('article_id')->all());
        expect($items)->toHaveCount(2)->and($items[0])->not->toBeEmpty()->and($items[0])->toBe($items[1]);
    });

    it('compose la même sélection au même instant, quel que soit le fuseau (13 h à Paris, 7 h à Montréal)', function (): void {
        zoneReader('montreal@exemple.fr', 'America/Toronto', times: ['07:00']);
        zoneReader('paris@exemple.fr', 'Europe/Paris', times: ['13:00']);
        zoneArticles('2026-11-25 12:00', 4);
        Carbon::setTestNow('2026-11-25 12:00:00');

        $this->artisan('lacrue:send-due');

        $items = Edition::orderBy('id')->get()->map(fn (Edition $e) => DB::table('edition_items')->where('edition_id', $e->id)->orderBy('position')->pluck('article_id')->all());
        expect($items)->toHaveCount(2)->and($items[0])->toBe($items[1])
            // La rotation des médias se compte en jour de l'instance (graine et expositions), pas du lecteur.
            ->and(DB::table('media_exposures')->distinct()->pluck('edition_date')->all())->toBe(['2026-11-25']);
    });
});

describe('le jour où le lecteur change de fuseau', function (): void {
    it('passe de Paris à Montréal sans seconde lettre le même jour', function (): void {
        $reader = zoneReader('voyage@exemple.fr', 'Europe/Paris');
        runBetween('2026-11-25 05:00', '2026-11-25 09:00', 10); // lettre de 7 h à Paris

        Carbon::setTestNow('2026-11-25 09:00:00'); // 10 h à Paris, 4 h à Montréal
        $reader->preferences->update(['timezone' => 'America/Toronto']);
        runBetween('2026-11-25 09:00', '2026-11-27 00:00', 10);

        // 7 h à Montréal le 25 (13 h à Paris) : la journée de Montréal a déjà reçu la lettre de 1 h (7 h à Paris).
        expect(slotsOf($reader))->toBe(['2026-11-25 06:00', '2026-11-26 12:00']);
    });

    it('passe de Montréal à Paris sans journée sans lettre', function (): void {
        $reader = zoneReader('retour@exemple.fr', 'America/Toronto');
        runBetween('2026-11-24 11:00', '2026-11-25 09:00', 10); // lettre de 7 h à Montréal le 24

        Carbon::setTestNow('2026-11-25 09:00:00'); // 10 h à Paris : la lettre de 7 h à Paris est passée
        $reader->preferences->update(['timezone' => 'Europe/Paris']);
        runBetween('2026-11-25 09:00', '2026-11-27 00:00', 10);

        // La lettre du 25 (celle de 7 h à Paris, même sélection que les autres lecteurs) part à la passe suivante.
        expect(slotsOf($reader))->toBe(['2026-11-24 12:00', '2026-11-25 06:00', '2026-11-26 06:00'])
            ->and($reader->editions()->where('scheduled_for', '2026-11-25 06:00:00')->sole()->created_at->format('Y-m-d H:i'))->toBe('2026-11-25 09:00');
    });

    it('fait l’aller-retour Paris, Montréal, Paris sans double envoi', function (): void {
        $reader = zoneReader('hesite@exemple.fr', 'Europe/Paris');
        runBetween('2026-11-25 05:00', '2026-11-25 09:00', 10);

        Carbon::setTestNow('2026-11-25 09:00:00');
        $reader->preferences->update(['timezone' => 'America/Toronto']);
        runBetween('2026-11-25 09:00', '2026-11-25 10:00', 10);
        Carbon::setTestNow('2026-11-25 10:00:00');
        $reader->preferences->refresh()->update(['timezone' => 'Europe/Paris']);
        runBetween('2026-11-25 10:00', '2026-11-26 07:00', 10);

        expect(slotsOf($reader))->toBe(['2026-11-25 06:00', '2026-11-26 06:00']);
    });

    it('passe de Paris à La Réunion sans seconde lettre ce jour-là', function (): void {
        $reader = zoneReader('ile@exemple.fr', 'Europe/Paris');
        runBetween('2026-11-25 05:00', '2026-11-25 09:00', 10);

        Carbon::setTestNow('2026-11-25 09:00:00');
        $reader->preferences->update(['timezone' => 'Indian/Reunion']);
        runBetween('2026-11-25 09:00', '2026-11-27 00:00', 10);

        // 7 h à Paris = 10 h à La Réunion : la journée réunionnaise du 25 a déjà sa lettre.
        expect(slotsOf($reader, 'Indian/Reunion'))->toBe(['2026-11-25 10:00', '2026-11-26 07:00']);
    });

    it('passe de La Réunion à Montréal sans rien manquer ni doubler', function (): void {
        $reader = zoneReader('loin@exemple.fr', 'Indian/Reunion');
        runBetween('2026-11-25 02:00', '2026-11-25 09:00', 10); // 7 h à La Réunion = 3 h UTC

        Carbon::setTestNow('2026-11-25 09:00:00'); // 4 h à Montréal, le 25
        $reader->preferences->update(['timezone' => 'America/Toronto']);
        runBetween('2026-11-25 09:00', '2026-11-27 00:00', 10);

        // Journée du 25 à Montréal (de 5 h UTC le 25 à 5 h UTC le 26) : rien reçu (3 h UTC, c'était le 24 à Montréal).
        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-11-24 22:00', '2026-11-25 07:00', '2026-11-26 07:00']);
    });

    it('rattrape aussi la lettre du jour quand le lecteur avance son heure après l’heure passée', function (): void {
        $reader = zoneReader('tot@exemple.fr', 'Europe/Paris', times: ['18:30']);

        Carbon::setTestNow('2026-11-25 09:00:00'); // 10 h : la lettre de 18 h 30 n'est pas partie
        $reader->preferences->update(['send_times' => ['07:00']]);
        runBetween('2026-11-25 09:00', '2026-11-26 18:00', 10);

        expect(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-25 07:00', '2026-11-26 07:00']);
    });

    it('n’envoie pas une seconde lettre quand le lecteur recule son heure après avoir reçu celle du jour', function (): void {
        $reader = zoneReader('tard@exemple.fr', 'Europe/Paris', times: ['07:00']);
        runBetween('2026-11-25 05:00', '2026-11-25 09:00', 10);

        Carbon::setTestNow('2026-11-25 09:00:00');
        $reader->preferences->update(['send_times' => ['18:30']]);
        runBetween('2026-11-25 09:00', '2026-11-26 18:00', 10);

        expect(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-25 07:00', '2026-11-26 18:30']);
    });

    it('ne rattrape rien pour un lecteur confirmé après l’heure du jour (la bienvenue a suffi)', function (): void {
        $reader = zoneReader('nouveau@exemple.fr', 'America/Toronto', extra: ['confirmed_at' => '2026-11-25 13:00:00']);

        Carbon::setTestNow('2026-11-25 13:05:00');
        $reader->preferences->update(['timezone' => 'Europe/Paris']);
        runBetween('2026-11-25 13:05', '2026-11-26 07:00', 10);

        expect(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-26 07:00']);
    });

    it('ne rattrape rien si le changement date de plus que la fenêtre de rattrapage', function (): void {
        $reader = zoneReader('lent@exemple.fr', 'America/Toronto');
        Carbon::setTestNow('2026-11-25 09:00:00');
        $reader->preferences->update(['timezone' => 'Europe/Paris']);

        runBetween('2026-11-25 09:30', '2026-11-26 07:00', 10); // aucune passe pendant 30 minutes

        expect(slotsOf($reader, 'Europe/Paris'))->toBe(['2026-11-26 07:00']);
    });

    it('rattrape la seconde lettre du jour en « deux fois par jour », pas la première déjà reçue', function (): void {
        $reader = zoneReader('deux@exemple.fr', 'Europe/Paris', Frequency::TwiceDaily, ['07:00', '18:30']);
        runBetween('2026-11-25 05:00', '2026-11-25 09:00', 10); // 7 h à Paris

        Carbon::setTestNow('2026-11-25 09:00:00'); // 4 h à Montréal
        $reader->preferences->update(['timezone' => 'America/Toronto']);
        runBetween('2026-11-25 09:00', '2026-11-26 05:00', 10);

        // Journée du 25 à Montréal : la lettre de 7 h à Paris en est la première ; 18 h 30 à Montréal la seconde.
        expect(slotsOf($reader, 'America/Toronto'))->toBe(['2026-11-25 01:00', '2026-11-25 18:30']);
    });
});
