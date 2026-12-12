<?php

declare(strict_types=1);

use App\Domain\Mail\ClickCounter;
use App\Domain\Reports\MonthlyLetterCounter;
use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Enums\LinkKind;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Jobs\SendEdition;
use App\Models\Article;
use App\Models\Edition;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    config(['lacrue.media_report.min_count' => 10, 'lacrue.media_report.months' => 6]);
    $this->alpha = Media::create(['slug' => 'alpha', 'name' => 'Alpha', 'website_url' => 'https://alpha.example/', 'follow_status' => 'included', 'country' => 'FR', 'newsletter_url' => 'https://alpha.example/lettre']);
    $this->beta = Media::create(['slug' => 'beta', 'name' => 'Beta', 'website_url' => 'https://beta.example/', 'follow_status' => 'included', 'country' => 'FR']);
});

afterEach(fn () => Carbon::setTestNow());

function clicksOn(Media $media, string $date, int $clicks, int $newsletter = 0): void
{
    DB::table('click_counts')->insert(['media_id' => $media->id, 'date' => $date, 'clicks' => $clicks, 'newsletter_clicks' => $newsletter]);
}

function lettersOf(Media $media, string $month): ?int
{
    $value = DB::table('media_monthly_stats')->where('media_id', $media->id)->where('month', $month)->value('letters');

    return $value === null ? null : (int) $value;
}

/** Contenu de la section « rapport » de la fiche, sans le reste de la page. */
function reportSection(string $html): string
{
    preg_match('#<section class="part" aria-labelledby="rapport">.*?</section>#s', $html, $m);

    return $m[0] ?? '';
}

/** Ligne du tableau pour un mois (« Novembre 2026 »), cellules sans balises. */
function reportLine(string $html, string $label): array
{
    preg_match('#<tr[^>]*>\s*<th scope="row">'.preg_quote($label, '#').'.*?</tr>#s', reportSection($html), $m);
    preg_match_all('#<td>(.*?)</td>#s', $m[0] ?? '', $cells);

    return array_map(static fn (string $c): string => html_entity_decode(trim(strip_tags($c))), $cells[1]);
}

function articleFor(Media $media, string $guid, string $published, string $theme = 'sante'): Article
{
    $feed = $media->feeds()->firstOrCreate(['url' => $media->website_url.'feed']);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => $guid, 'url' => $media->website_url.$guid, 'title' => "Article {$guid}", 'published_at' => $published, 'first_seen_at' => $published]);
    $article->themes()->create(['theme' => $theme, 'source' => ThemeSource::MediaDefault, 'weight' => 1]);

    return $article;
}

function reportReader(string $email, array $times = ['07:00'], bool $consent = false): Subscriber
{
    $s = Subscriber::create(['email' => $email, 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01', 'clicks_consent' => $consent]);
    $s->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => $times, 'themes' => ['sante', 'ecologie-et-climat'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);

    return $s;
}

describe('la fiche publique', function (): void {
    it('montre les clics et les lettres de chaque mois, le mois en cours marqué, avec une ancre', function (): void {
        clicksOn($this->alpha, '2026-10-01', 20, 4);
        clicksOn($this->alpha, '2026-10-31', 15, 8);
        clicksOn($this->alpha, '2026-11-02', 42, 12);
        DB::table('media_monthly_stats')->insert([
            ['media_id' => $this->alpha->id, 'month' => '2026-10', 'letters' => 130],
            ['media_id' => $this->alpha->id, 'month' => '2026-11', 'letters' => 1234],
        ]);

        $html = $this->get('/medias/alpha')->assertOk()
            ->assertSee('id="rapport"', false)
            ->assertSee('<caption>', false)
            ->assertSee('<th scope="col">Clics vers ses articles</th>', false)
            ->getContent();

        expect(reportLine($html, 'Novembre 2026'))->toBe(['42', '12', "1\u{202F}234"])
            ->and(reportLine($html, 'Octobre 2026'))->toBe(['35', '12', '130'])
            ->and(reportSection($html))->toContain('Novembre 2026<span class="report-note"> (en cours)</span>')
            ->and(reportSection($html))->not->toContain('Octobre 2026<span class="report-note">');
    });

    it('écrit « moins de 10 » sous le seuil, zéro compris, et jamais le nombre exact', function (): void {
        clicksOn($this->alpha, '2026-11-02', 9, 1);
        DB::table('media_monthly_stats')->insert(['media_id' => $this->alpha->id, 'month' => '2026-11', 'letters' => 10]);

        $html = $this->get('/medias/alpha')->assertOk()->getContent();

        expect(reportLine($html, 'Novembre 2026'))->toBe(['moins de 10', 'moins de 10', '10'])
            ->and(reportSection($html))->not->toMatch('#<td>\s*[0-9]\s*</td>#');
    });

    it('suit le seuil de la configuration', function (): void {
        config(['lacrue.media_report.min_count' => 5]);
        clicksOn($this->alpha, '2026-11-02', 5, 4);

        expect(reportLine($this->get('/medias/alpha')->getContent(), 'Novembre 2026'))->toBe(['5', 'moins de 5', 'moins de 5']);
    });

    it('montre les mois depuis le premier compté par l’instance, dans la limite de la configuration', function (): void {
        clicksOn($this->beta, '2026-09-12', 50); // un autre média : l'instance comptait déjà en septembre

        $section = reportSection($this->get('/medias/alpha')->getContent());

        expect($section)->toContain('Novembre 2026')->toContain('Octobre 2026')->toContain('Septembre 2026')
            ->not->toContain('Août 2026');

        clicksOn($this->beta, '2025-01-12', 50);
        $section = reportSection($this->get('/medias/alpha')->getContent());
        expect(substr_count($section, '<th scope="row">'))->toBe(6)
            ->and($section)->toContain('Juin 2026')->not->toContain('Mai 2026');
    });

    it('montre le mois en cours pour un média repris sans aucune donnée', function (): void {
        $section = reportSection($this->get('/medias/beta')->assertOk()->getContent());

        expect(substr_count($section, '<th scope="row">'))->toBe(1)
            ->and(reportLine($this->get('/medias/beta')->getContent(), 'Novembre 2026'))->toBe(['moins de 10', 'moins de 10', 'moins de 10']);
    });

    it('n’a pas de rapport pour un média pas encore repris', function (): void {
        $this->beta->update(['follow_status' => 'to_follow']);
        clicksOn($this->beta, '2026-11-02', 50);

        $this->get('/medias/beta')->assertOk()->assertDontSee('id="rapport"', false)->assertDontSee('Clics vers ses articles');
    });

    it('n’a pas de fiche, donc pas de rapport, pour un média écarté (ADR 041)', function (): void {
        $this->beta->update(['follow_status' => 'excluded', 'excluded_reason' => 'Ligne éditoriale']);
        clicksOn($this->beta, '2026-11-02', 50);

        $this->get('/medias/beta')->assertNotFound()->assertDontSee('Clics vers ses articles');
    });

    it('explique en trois points comment lire les nombres', function (): void {
        $section = reportSection($this->get('/medias/alpha')->getContent());

        expect($section)
            ->toContain('Pour lire ces nombres')
            ->toContain('moins de 10')
            ->toContain('les clics des personnes qui l’ont accepté')
            ->toContain('utm_source=lacrue')
            ->toContain('Un clic n’est pas une personne')
            ->not->toContain('—');
    });

    it('ne montre rien de personnel, ne dépose aucun cookie et ne charge aucune ressource extérieure', function (): void {
        reportReader('lectrice@exemple.fr', consent: true);
        clicksOn($this->alpha, '2026-11-02', 30);

        $response = $this->get('/medias/alpha')->assertOk();
        $html = (string) $response->getContent();

        expect($response->headers->getCookies())->toBe([])
            ->and($html)->not->toContain('lectrice@exemple.fr')
            ->and($html)->not->toContain('fonts.googleapis')
            ->and($html)->not->toMatch('/<script[^>]+src=/')
            // L'adresse canonique (T44) n'est pas une ressource chargée : seules les autres comptent.
            ->and($html)->not->toMatch('/<link(?![^>]*rel="canonical")[^>]+href="https?:/');
    });
});

describe('les lettres par média et par mois', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow('2026-11-23 05:00:00');
        Mail::fake();
        articleFor($this->alpha, 'a1', '2026-11-22 20:00:00');
        articleFor($this->alpha, 'a2', '2026-11-22 21:00:00', 'ecologie-et-climat'); // une autre rubrique : deux articles d'Alpha par lettre
        articleFor($this->beta, 'b1', '2026-11-22 22:00:00');
    });

    it('comptent chaque lettre envoyée une fois par média, même avec plusieurs de ses articles', function (): void {
        reportReader('un@exemple.fr');
        reportReader('deux@exemple.fr');

        Carbon::setTestNow('2026-11-23 06:00:00'); // 7 h à Paris
        $this->artisan('lacrue:send-due')->assertSuccessful();

        expect(Edition::where('status', EditionStatus::Sent)->count())->toBe(2)
            ->and(DB::table('edition_items')->join('articles', 'articles.id', '=', 'article_id')->where('articles.media_id', $this->alpha->id)->count())->toBe(4)
            ->and(lettersOf($this->alpha, '2026-11'))->toBe(2)
            ->and(lettersOf($this->beta, '2026-11'))->toBe(2);
    });

    it('ne comptent pas deux fois une lettre si l’envoi est rejoué ou la commande relancée', function (): void {
        Queue::fake();
        reportReader('un@exemple.fr');
        Carbon::setTestNow('2026-11-23 06:00:00');
        $this->artisan('lacrue:send-due')->assertSuccessful();
        $this->artisan('lacrue:send-due')->assertSuccessful();
        $job = Queue::pushed(SendEdition::class)->sole();

        $job->handle();
        $job->handle();
        (clone $job)->handle();

        expect(lettersOf($this->alpha, '2026-11'))->toBe(1)
            ->and(Edition::sole()->status)->toBe(EditionStatus::Sent);
        Mail::assertSentCount(1);
    });

    it('ne comptent ni une lettre annulée, ni une lettre en échec', function (): void {
        Queue::fake();
        $subscriber = reportReader('un@exemple.fr');
        reportReader('deux@exemple.fr');
        Carbon::setTestNow('2026-11-23 06:00:00');
        $this->artisan('lacrue:send-due')->assertSuccessful();
        [$first, $second] = Queue::pushed(SendEdition::class)->sortBy('editionId')->values()->all();

        $subscriber->update(['status' => SubscriberStatus::Unsubscribed]);
        $first->handle();
        $second->failed(new RuntimeException('relais injoignable'));
        $second->handle();

        expect(Edition::pluck('status')->map->value->sort()->values()->all())->toBe(['cancelled', 'failed'])
            ->and(DB::table('media_monthly_stats')->count())->toBe(0);
    });

    it('rangent la lettre dans le mois de Paris de son heure prévue, à cheval sur minuit', function (): void {
        Carbon::setTestNow('2026-11-29 12:00:00');
        articleFor($this->alpha, 'a3', '2026-11-30 20:00:00');
        reportReader('nuit@exemple.fr', ['00:30']);

        Carbon::setTestNow('2026-11-30 23:30:00'); // 1er décembre, 0 h 30 à Paris
        $this->artisan('lacrue:send-due')->assertSuccessful();

        expect(Edition::sole()->status)->toBe(EditionStatus::Sent)
            ->and(lettersOf($this->alpha, '2026-12'))->toBe(1)
            ->and(lettersOf($this->alpha, '2026-11'))->toBeNull();
    });

    it('survivent à l’effacement des éditions', function (): void {
        reportReader('un@exemple.fr');
        Carbon::setTestNow('2026-11-23 06:00:00');
        $this->artisan('lacrue:send-due')->assertSuccessful();

        Carbon::setTestNow('2027-03-01 12:00:00');
        $this->artisan('lacrue:purge-editions')->assertSuccessful();

        expect(Edition::count())->toBe(0)
            ->and(DB::table('edition_items')->count())->toBe(0)
            ->and(lettersOf($this->alpha, '2026-11'))->toBe(1)
            ->and(lettersOf($this->beta, '2026-11'))->toBe(1);
    });

    it('ne gardent rien qui désigne un abonné', function (): void {
        expect(collect(Schema::getColumnListing('media_monthly_stats'))->sort()->values()->all())->toBe(['id', 'letters', 'media_id', 'month']);
    });

    it('n’ajoutent rien pour une édition sans article', function (): void {
        app(MonthlyLetterCounter::class)->recordSent(999, Carbon::now());

        expect(DB::table('media_monthly_stats')->count())->toBe(0);
    });

    it('sont reprises une fois des éditions envoyées déjà gardées, à la migration', function (): void {
        reportReader('un@exemple.fr');
        reportReader('deux@exemple.fr');
        Carbon::setTestNow('2026-11-23 06:00:00');
        $this->artisan('lacrue:send-due')->assertSuccessful();
        Edition::query()->orderBy('id')->first()?->update(['status' => EditionStatus::Failed]);

        Schema::drop('media_monthly_stats');
        (require database_path('migrations/2026_11_25_000024_create_media_monthly_stats_table.php'))->up();

        expect(lettersOf($this->alpha, '2026-11'))->toBe(1)
            ->and(lettersOf($this->beta, '2026-11'))->toBe(1)
            ->and(DB::table('media_monthly_stats')->count())->toBe(2);
    });
});

describe('les clics du rapport', function (): void {
    it('comptent un clic de 23 h 30 UTC le 31 janvier dans le février de Paris', function (): void {
        Carbon::setTestNow('2027-01-31 23:30:00');
        app(ClickCounter::class)->record($this->alpha->id, LinkKind::Article);
        Carbon::setTestNow('2027-01-31 22:30:00');
        app(ClickCounter::class)->record($this->alpha->id, LinkKind::Article);

        expect(DB::table('click_counts')->orderBy('date')->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->all())->toBe(['2027-01-31', '2027-02-01']);
    });

    it('rangent le mois en cours selon l’heure de Paris, pas l’heure UTC', function (): void {
        clicksOn($this->alpha, '2026-12-01', 25);
        Carbon::setTestNow('2026-11-30 23:30:00'); // déjà décembre à Paris

        $html = $this->get('/medias/alpha')->getContent();

        expect(reportLine($html, 'Décembre 2026'))->toBe(['25', 'moins de 10', 'moins de 10'])
            ->and(reportSection($html))->toContain('Décembre 2026<span class="report-note"> (en cours)</span>');
    });
});

describe('l’administration', function (): void {
    it('liste le dernier mois complet de chaque média repris, avec le lien à envoyer', function (): void {
        clicksOn($this->alpha, '2026-10-15', 33, 2);
        clicksOn($this->alpha, '2026-11-02', 99);
        DB::table('media_monthly_stats')->insert(['media_id' => $this->alpha->id, 'month' => '2026-10', 'letters' => 48]);
        Media::create(['slug' => 'gamma', 'name' => 'Gamma', 'website_url' => 'https://gamma.example/', 'follow_status' => 'to_follow']);

        $this->actingAs(adminUser())->get('/admin/rapports')->assertOk()
            ->assertSee('Octobre 2026, heure de Paris')
            ->assertSeeInOrder(['Alpha', '33', 'moins de 10', '48', url('/medias/alpha').'#rapport', 'Beta', url('/medias/beta').'#rapport'], false)
            ->assertDontSee('Gamma')
            ->assertDontSee('>99<', false);
    });

    it('montre un autre mois de la période, et ignore un mois hors période ou mal formé', function (): void {
        clicksOn($this->alpha, '2026-09-15', 12);
        clicksOn($this->alpha, '2026-11-02', 99);
        $admin = adminUser();

        $this->actingAs($admin)->get('/admin/rapports?mois=2026-11')->assertOk()->assertSee('Novembre 2026, mois en cours (partiel)')->assertSee('99');
        $this->actingAs($admin)->get('/admin/rapports?mois=2026-09')->assertOk()->assertSee('Septembre 2026, heure de Paris')->assertSee('12');
        foreach (['2020-01', 'nimporte', '2026-13'] as $asked) {
            $this->actingAs($admin)->get('/admin/rapports?mois='.$asked)->assertOk()->assertSee('Octobre 2026, heure de Paris');
        }
        $this->actingAs($admin)->get('/admin/rapports?mois[]=2026-11')->assertOk()->assertSee('Octobre 2026, heure de Paris');
    });

    it('est réservée à l’équipe', function (): void {
        $this->get('/admin/rapports')->assertRedirect('/admin/login');
    });
});

it('dit sur « La règle » ce qui est publié pour chaque média, avec le seuil de la configuration', function (): void {
    config(['lacrue.media_report.min_count' => 12, 'lacrue.media_report.months' => 6]);

    $this->get('/la-regle')->assertOk()
        ->assertSee('sur les 6 derniers mois')
        ->assertSee('sous 12, la fiche écrit “moins de 12”', false);
});

it('remplace le seuil dans la page vie privée', function (): void {
    config(['lacrue.media_report.min_count' => 10]);

    $this->get('/confidentialite')->assertOk()->assertDontSee('{media_report.min_count}');
});
