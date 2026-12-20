<?php

declare(strict_types=1);

use App\Domain\Subscriptions\Confirmation;
use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\WelcomeLinks;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-21 09:00:00');
    Mail::fake();
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $feed = $media->feeds()->create(['url' => 'https://basta.example/feed']);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => 'a', 'url' => 'https://basta.example/a', 'title' => 'Les urgences ferment la nuit', 'published_at' => '2026-11-21 06:00:00', 'first_seen_at' => '2026-11-21 06:30:00']);
    $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
});

afterEach(fn () => Carbon::setTestNow());

function welcomeSignup(string $email = 'lectrice@exemple.fr'): void
{
    test()->post('/inscription', [
        'email' => $email, 'frequency' => 'daily', 'time_1' => '07:00', 'themes' => ['sante'],
        'form_token' => app(FormToken::class)->issue(Carbon::now()->subMinute()->toDateTimeImmutable()),
    ])->assertRedirect('/inscription/merci');
}

function stats(): array
{
    $row = DB::table('signup_stats')->where('day', Carbon::now('Europe/Paris')->toDateString())->first();

    return $row === null ? [] : ['signups' => $row->signups, 'confirmed' => $row->confirmed, 'expired' => $row->expired, 'welcome_unsubscribes' => $row->welcome_unsubscribes];
}

describe('la lettre de bienvenue', function (): void {
    it('part tout de suite, composée selon les choix, avec le bloc de confirmation', function (): void {
        welcomeSignup();

        Mail::assertSent(EditionMail::class, function (EditionMail $mail): bool {
            $html = EditionMail::renderHtml($mail->edition);

            return $mail->hasTo('lectrice@exemple.fr')
                && $mail->edition->welcome
                && str_contains($mail->edition->subject, 'confirmez votre inscription')
                && str_contains($html, 'Confirmer mon inscription')
                && str_contains($html, 'Je n’ai rien demandé')
                && str_contains($html, 'Les urgences ferment la nuit')
                && str_contains($html, '/inscription/confirmer/');
        });
        expect(stats()['signups'])->toBe(1);
    });

    it('coupe le pixel de Sweego, message par message', function (): void {
        welcomeSignup();

        Mail::assertSent(EditionMail::class, fn (EditionMail $mail): bool => $mail->headers()->text['x-swg-dis-t-o'] === 'yes');
    });

    it('part aussi quand aucun article ne correspond encore aux choix', function (): void {
        Article::query()->delete();

        welcomeSignup();

        Mail::assertSent(EditionMail::class, fn (EditionMail $mail): bool => str_contains(EditionMail::renderHtml($mail->edition), 'Aucun article ne correspond à vos choix'));
    });

    it('ne repart pas pour une adresse déjà en attente depuis moins de 24 heures', function (): void {
        welcomeSignup();
        Carbon::setTestNow('2026-11-22 08:59:00');

        welcomeSignup();

        Mail::assertSentCount(1);
        expect(Subscriber::count())->toBe(1);
    });

    it('repart après 24 heures pour une adresse toujours en attente', function (): void {
        welcomeSignup();
        Carbon::setTestNow('2026-11-22 09:01:00');

        welcomeSignup();

        Mail::assertSentCount(2);
    });

    it('ne part pas pour une adresse déjà confirmée', function (): void {
        welcomeSignup();
        Subscriber::sole()->update(['status' => SubscriberStatus::Active, 'confirmed_at' => now()]);
        Carbon::setTestNow('2026-11-25 09:00:00');

        welcomeSignup();

        Mail::assertSentCount(1);
    });
});

describe('la confirmation', function (): void {
    it('ne confirme pas à la simple visite du lien : la page propose un bouton', function (): void {
        welcomeSignup();
        $subscriber = Subscriber::sole();

        $this->get(app(WelcomeLinks::class)->confirm($subscriber))
            ->assertOk()
            ->assertSee('<form method="post"', false)
            ->assertSee('Confirmer mon inscription');

        expect($subscriber->refresh()->status)->toBe(SubscriberStatus::Pending);
    });

    it('confirme par le bouton (POST), une seule fois au compteur', function (): void {
        welcomeSignup();
        $subscriber = Subscriber::sole();
        $url = app(WelcomeLinks::class)->confirm($subscriber);

        $this->post($url)->assertOk()->assertSee('Inscription confirmée');
        $this->post($url)->assertOk()->assertSee('déjà confirmée');

        $subscriber->refresh();
        expect($subscriber->status)->toBe(SubscriberStatus::Active)
            ->and($subscriber->confirmed_at?->toDateTimeString())->toBe('2026-11-21 09:00:00')
            ->and(stats()['confirmed'])->toBe(1);
    });

    it('refuse un lien modifié ou expiré, avec une page claire', function (): void {
        welcomeSignup();
        $url = app(WelcomeLinks::class)->confirm(Subscriber::sole());

        $this->get($url.'x')->assertForbidden()->assertSee('Ce lien n’est plus valable');
        $this->post(str_replace('signature=', 'signature=0', $url))->assertForbidden();

        Carbon::setTestNow('2026-11-28 09:01:00');
        $this->get($url)->assertForbidden();
        expect(Subscriber::sole()->status)->toBe(SubscriberStatus::Pending);
    });

    it('ne vaut que pour l’inscription qui a reçu le lien (T46)', function (): void {
        welcomeSignup();
        $subscriber = Subscriber::sole();
        $confirm = app(WelcomeLinks::class)->confirm($subscriber);
        $decline = app(WelcomeLinks::class)->decline($subscriber);
        // Une autre inscription qui porterait le même numéro a une autre clé.
        $subscriber->update(['preferences_key' => bin2hex(random_bytes(32))]);

        $this->get($confirm)->assertStatus(410);
        $this->post($confirm)->assertStatus(410);
        $this->post($decline)->assertStatus(410);
        expect(Subscriber::sole()->status)->toBe(SubscriberStatus::Pending);
    });

    it('accepte encore un lien envoyé avant T46, sans v, jusqu’à sa date limite', function (): void {
        welcomeSignup();
        $subscriber = Subscriber::sole();
        $old = URL::temporarySignedRoute('signup.confirm', app(WelcomeLinks::class)->expiresAt($subscriber), ['subscriber' => $subscriber->id]);

        $this->post($old)->assertOk();
        expect(Subscriber::sole()->status)->toBe(SubscriberStatus::Active);
    });

    it('ne dépose aucun cookie', function (): void {
        welcomeSignup();
        $url = app(WelcomeLinks::class)->confirm(Subscriber::sole());

        expect($this->get($url)->headers->getCookies())->toBe([])
            ->and($this->post($url)->headers->getCookies())->toBe([]);
    });

    it('n’ouvre pas les envois planifiés à un abonné en attente', function (): void {
        welcomeSignup();
        expect(Subscriber::receivingEditions()->count())->toBe(0);

        $this->post(app(WelcomeLinks::class)->confirm(Subscriber::sole()));
        expect(Subscriber::receivingEditions()->count())->toBe(1);
    });
});

describe('« je n’ai rien demandé »', function (): void {
    it('demande un clic sur un bouton, puis supprime l’abonné et compte la désinscription du jour', function (): void {
        welcomeSignup();
        $url = app(WelcomeLinks::class)->decline(Subscriber::sole());

        $this->get($url)->assertOk()->assertSee('Me désinscrire');
        expect(Subscriber::count())->toBe(1);

        $this->post($url)->assertOk()->assertSee('Votre adresse est effacée');

        expect(Subscriber::count())->toBe(0)
            ->and(DB::table('subscriber_preferences')->count())->toBe(0)
            ->and(stats()['welcome_unsubscribes'])->toBe(1)
            ->and(DB::table('signup_stats')->pluck('day')->all())->toHaveCount(1);
    });

    it('répond clairement quand l’adresse a déjà été effacée', function (): void {
        welcomeSignup();
        $url = app(WelcomeLinks::class)->decline(Subscriber::sole());
        $this->post($url);

        $this->get($url)->assertStatus(410)->assertSee('déjà été effacée');
    });
});

describe('la purge des inscriptions non confirmées', function (): void {
    it('efface tout ce qui reste après 7 jours sans confirmation, et le compte', function (): void {
        welcomeSignup('ancienne@exemple.fr');
        Carbon::setTestNow('2026-11-25 09:00:00');
        welcomeSignup('recente@exemple.fr');
        welcomeSignup('confirmee@exemple.fr');
        Subscriber::where('email', 'confirmee@exemple.fr')->update(['status' => SubscriberStatus::Active, 'confirmed_at' => now()]);

        Carbon::setTestNow('2026-11-28 09:01:00');
        $this->artisan('lacrue:purge-pending')->expectsOutputToContain('1 inscription non confirmée effacée')->assertSuccessful();

        expect(Subscriber::orderBy('email')->pluck('email')->all())->toBe(['confirmee@exemple.fr', 'recente@exemple.fr'])
            ->and(DB::table('subscriber_preferences')->count())->toBe(2)
            ->and(stats()['expired'])->toBe(1);
    });

    it('est planifiée chaque jour', function (): void {
        $events = collect(app(Schedule::class)->events())->map->command->filter()->implode(' ');

        expect($events)->toContain('lacrue:purge-pending');
    });
});

describe('les compteurs dans l’administration', function (): void {
    it('affichent les nombres du jour et les parts de désinscriptions et d’expirations', function (): void {
        DB::table('signup_stats')->insert(['day' => '2026-11-21', 'signups' => 20, 'confirmed' => 12, 'expired' => 3, 'welcome_unsubscribes' => 5]);

        $this->actingAs(adminUser())->get('/admin/inscriptions')
            ->assertOk()
            ->assertSeeInOrder(['Inscriptions', 'Confirmées', 'Expirées', 'Désinscriptions depuis la bienvenue'])
            ->assertSee('25 %')
            ->assertSee('15 %');
    });

    it('ne gardent rien d’individuel', function (): void {
        expect(Schema::getColumnListing('signup_stats'))->toEqualCanonicalizing(['day', 'signups', 'confirmed', 'expired', 'welcome_unsubscribes', 'reconfirmed', 'reconfirm_paused', 'reconfirm_erased']);
    });
});

describe('la lettre de bienvenue et la lettre suivante (ADR 012)', function (): void {
    beforeEach(function (): void {
        // Paru la veille au soir, avant le créneau de 7 h (6 h UTC) : dans l'édition de ce matin.
        $media = Media::where('slug', 'basta')->firstOrFail();
        $article = Article::create(['media_id' => $media->id, 'feed_id' => $media->feeds()->value('id'), 'guid' => 'veille', 'url' => 'https://basta.example/veille', 'title' => 'La grève des internes continue', 'published_at' => '2026-11-20 19:00:00', 'first_seen_at' => '2026-11-20 19:30:00']);
        $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
    });

    it('reprend l’édition du dernier créneau, sans rien enregistrer avant la confirmation', function (): void {
        welcomeSignup();

        $html = EditionMail::renderHtml(Mail::sent(EditionMail::class)->first()->edition);
        expect($html)->toContain('La grève des internes continue')->not->toContain('Les urgences ferment la nuit')
            ->and(DB::table('article_exposures')->count())->toBe(0)
            ->and(DB::table('media_exposures')->count())->toBe(0);
    });

    it('enregistre ses articles comme parus à la confirmation, pour ce créneau, sans toucher à la rotation', function (): void {
        welcomeSignup();
        app(Confirmation::class)->confirm(Subscriber::where('email', 'lectrice@exemple.fr')->firstOrFail());

        expect(DB::table('article_exposures')->where('section', 'sante')->where('frequency', 'daily')->pluck('edition_at')->map(fn ($d): string => substr((string) $d, 0, 16))->all())->toBe(['2026-11-21 06:00'])
            ->and(DB::table('media_exposures')->count())->toBe(0);
    });

    it('ne reprend pas ses articles dans la lettre suivante quand il y a du neuf', function (): void {
        welcomeSignup();
        app(Confirmation::class)->confirm(Subscriber::where('email', 'lectrice@exemple.fr')->firstOrFail());

        Carbon::setTestNow('2026-11-22 06:00:00');
        $this->artisan('lacrue:send-due')->assertSuccessful();

        $next = Mail::sent(EditionMail::class, fn (EditionMail $m): bool => ! $m->edition->welcome)->first();
        expect(EditionMail::renderHtml($next->edition))->toContain('Les urgences ferment la nuit')->not->toContain('La grève des internes continue');
    });

    it('est composée à l’instant quand l’édition du dernier créneau est vide', function (): void {
        Article::where('guid', 'veille')->delete();

        welcomeSignup();

        expect(EditionMail::renderHtml(Mail::sent(EditionMail::class)->first()->edition))->toContain('Les urgences ferment la nuit');
    });
});
