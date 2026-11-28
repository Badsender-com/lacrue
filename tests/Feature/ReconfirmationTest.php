<?php

declare(strict_types=1);

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Subscriptions\Preferences;
use App\Domain\Subscriptions\Reconfirmation;
use App\Domain\Subscriptions\ReconfirmLinks;
use App\Enums\EditionStatus;
use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Jobs\SendEdition;
use App\Jobs\SendReconfirmationPause;
use App\Mail\EditionMail;
use App\Mail\ReconfirmationPauseMail;
use App\Models\Article;
use App\Models\Edition;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/*
| Calendrier type : confirmé le 24 novembre 2026 (jour 0), lettre chaque jour à 7 h (Paris).
| Jour 60 = 23 janvier 2027 : premier bandeau. Jour 90 = 22 février 2027 : pause. Effacement le
| 22 août 2027.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-24 10:00', 'Europe/Paris')->utc());
    Mail::fake();
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $media->feeds()->create(['url' => 'https://basta.example/feed']);
});

afterEach(fn () => Carbon::setTestNow());

function rcReader(string $email = 'lectrice@exemple.fr', array $extra = []): Subscriber
{
    $subscriber = Subscriber::create($extra + [
        'email' => $email, 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)),
        'subscribed_at' => Carbon::now(), 'confirmed_at' => Carbon::now(),
    ]);
    $subscriber->preferences()->create([
        'frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'weekly_day' => null, 'themes' => ['sante'],
        'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20,
    ]);
    // Réglages enregistrés bien avant les envois testés (le rattrapage ne remonte pas avant).
    $subscriber->preferences()->update(['updated_at' => Carbon::now()->subDay()]);

    return $subscriber;
}

function rcAt(string $paris): void
{
    Carbon::setTestNow(Carbon::parse($paris, 'Europe/Paris')->utc());
}

/** Un article frais, puis la commande d'envoi à 7 h (Paris) ce jour-là. */
function rcSendOn(string $day): void
{
    rcArticle($day);
    rcAt($day.' 07:00');
    test()->artisan('lacrue:send-due')->assertSuccessful();
}

/** Un article paru à 6 h (Paris) ce jour-là. */
function rcArticle(string $day): void
{
    rcAt($day.' 06:00');
    $media = Media::sole();
    $article = Article::create([
        'media_id' => $media->id, 'feed_id' => $media->feeds()->first()->id, 'guid' => 'g-'.$day.'-'.uniqid(),
        'url' => 'https://basta.example/'.$day.'-'.uniqid(), 'title' => 'Article du '.$day, 'excerpt' => 'Un extrait.',
        'published_at' => Carbon::now(), 'first_seen_at' => Carbon::now(),
    ]);
    $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
}

function rcLastLetter(string $email = 'lectrice@exemple.fr'): ?EditionMail
{
    return Mail::sent(EditionMail::class, fn (EditionMail $m): bool => $m->hasTo($email))->last();
}

function rcText(EditionMail $mail): string
{
    return view('mail.edition-text', ['view' => $mail->edition])->render();
}

function rcRun(?string $paris = null): void
{
    if ($paris !== null) {
        rcAt($paris);
    }
    test()->artisan('lacrue:reconfirmations')->assertSuccessful();
}

function rcStat(string $column): int
{
    return (int) DB::table('signup_stats')->sum($column);
}

function rcPauseMails(string $email = 'lectrice@exemple.fr'): int
{
    return Mail::sent(ReconfirmationPauseMail::class, fn (ReconfirmationPauseMail $m): bool => $m->hasTo($email))->count();
}

describe('le bandeau dans la lettre', function (): void {
    it('n’apparaît pas avant le 60e jour (HTML et texte)', function (): void {
        $subscriber = rcReader();

        rcSendOn('2027-01-22'); // jour 59

        $mail = rcLastLetter();
        expect($mail)->not->toBeNull()
            ->and(EditionMail::renderHtml($mail->edition))->not->toContain('Vous lisez toujours')->not->toContain('je-lis-toujours')
            ->and(rcText($mail))->not->toContain('VOUS LISEZ TOUJOURS')
            ->and($subscriber->refresh()->reconfirmation_asked_at)->toBeNull();
    });

    it('apparaît en tête dès le 60e jour, avec un vrai bouton et la date limite (HTML et texte)', function (): void {
        $subscriber = rcReader();

        rcSendOn('2027-01-23'); // jour 60

        $mail = rcLastLetter();
        $html = EditionMail::renderHtml($mail->edition);
        $text = rcText($mail);
        expect($html)->toContain('Vous lisez toujours ?')
            ->toContain('Oui, je lis toujours')
            ->toContain('/je-lis-toujours/'.$subscriber->id)
            ->toContain('Sans réponse avant le 22 février')
            ->and(strpos($html, 'Vous lisez toujours ?'))->toBeLessThan(strpos($html, 'Article du 2027-01-23'))
            // Bouton primaire : 16 px + 20 px + 16 px = 52 px de haut (zone de clic d'au moins 44 px).
            ->and($html)->toMatch('/<a href="[^"]*je-lis-toujours[^"]*" class="btn-primaire" style="[^"]*padding: 16px 24px/')
            ->and($text)->toContain('VOUS LISEZ TOUJOURS ?')
            ->toContain('Oui, je lis toujours : http')
            ->toContain('Sans réponse avant le 22 février')
            ->and($subscriber->refresh()->reconfirmation_asked_at?->toDateTimeString())->toBe('2027-01-23 06:00:00');
    });

    it('garde la date de la première lettre qui a posé la question', function (): void {
        $subscriber = rcReader();

        rcSendOn('2027-01-23');
        rcSendOn('2027-01-24');
        rcSendOn('2027-02-10');

        expect($subscriber->refresh()->reconfirmation_asked_at?->toDateTimeString())->toBe('2027-01-23 06:00:00')
            ->and(EditionMail::renderHtml(rcLastLetter()->edition))->toContain('Sans réponse avant le 22 février');
    });

    it('ne note pas la question quand la lettre est vide (rien n’est parti)', function (): void {
        $subscriber = rcReader();
        rcAt('2027-01-23 07:00');

        $this->artisan('lacrue:send-due')->assertSuccessful();

        expect(Edition::sole()->status)->toBe(EditionStatus::Empty)
            ->and($subscriber->refresh()->reconfirmation_asked_at)->toBeNull();
    });

    it('ne change ni la sélection des articles ni les liens d’articles, sans identifiant d’abonné', function (): void {
        $asked = rcReader('ancienne@exemple.fr');
        rcAt('2026-12-30 10:00');
        $fresh = rcReader('nouvelle@exemple.fr');

        rcSendOn('2027-01-23');

        $old = rcLastLetter('ancienne@exemple.fr');
        $new = rcLastLetter('nouvelle@exemple.fr');
        $items = fn (Subscriber $s): array => Edition::query()->where('subscriber_id', $s->id)->sole()->items()->pluck('article_id')->all();
        $articleUrls = fn (EditionMail $m): array => collect($m->edition->sections)->flatMap(fn ($s) => collect($s->items)->map(fn ($i) => $i->url))->all();

        expect($old->edition->asksReconfirmation())->toBeTrue()
            ->and($new->edition->asksReconfirmation())->toBeFalse()
            ->and($items($asked))->toBe($items($fresh))
            ->and($articleUrls($old))->toBe($articleUrls($new));
        foreach ($articleUrls($old) as $url) {
            expect($url)->not->toContain('je-lis-toujours')->not->toContain($asked->preferences_key)->not->toContain('exemple.fr');
        }
    });

    it('ne change pas les en-têtes de la lettre', function (): void {
        rcReader('ancienne@exemple.fr');
        rcAt('2026-12-30 10:00');
        rcReader('nouvelle@exemple.fr');

        rcSendOn('2027-01-23');

        $keys = fn (EditionMail $m): array => array_keys($m->headers()->text);
        expect($keys(rcLastLetter('ancienne@exemple.fr')))->toBe($keys(rcLastLetter('nouvelle@exemple.fr')))
            ->and(rcLastLetter('ancienne@exemple.fr')->headers()->text['x-campaign-id'])->toBe('edition');
    });

    it('n’apparaît jamais dans la lettre de bienvenue, même avec un lien de reconfirmation', function (): void {
        $subscriber = rcReader();
        $urls = new EditionUrls(preferences: 'https://x/p', pause: 'https://x/p#pause', unsubscribe: 'https://x/u', media: 'https://x/m', rule: 'https://x/r', confirm: 'https://x/c', welcomeUnsubscribe: 'https://x/d', reconfirm: 'https://x/je-lis-toujours/1');
        $view = app(EditionViewFactory::class)->make(
            new ComposedEdition([], null, null, null),
            $subscriber->readerSettings(),
            $urls,
            Carbon::now()->toImmutable(),
            welcome: true,
            reconfirmBy: Carbon::now()->addDays(30)->toImmutable(),
        );

        expect($view->asksReconfirmation())->toBeFalse()
            ->and($view->reconfirmBy)->toBeNull()
            ->and(EditionMail::renderHtml($view))->not->toContain('Vous lisez toujours')
            ->and(view('mail.edition-text', ['view' => $view])->render())->not->toContain('VOUS LISEZ TOUJOURS');
    });

    it('n’apparaît pas dans une lettre de test (lacrue:preview)', function (): void {
        $subscriber = rcReader();
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        rcArticle('2027-03-01');
        rcAt('2027-03-01 08:00'); // bien après le 60e jour
        $dir = sys_get_temp_dir().'/lacrue-reconfirm-'.uniqid();

        $this->artisan('lacrue:preview', ['cible' => $subscriber->email, '--dossier' => $dir, '--envoyer' => 'equipe@exemple.fr'])->assertSuccessful();

        $files = glob($dir.'/*') ?: [];
        expect($files)->not->toBeEmpty();
        foreach ($files as $file) {
            expect((string) file_get_contents($file))->not->toContain('Vous lisez toujours')->not->toContain('VOUS LISEZ TOUJOURS')->not->toContain('je-lis-toujours');
            unlink($file);
        }
        rmdir($dir);
        Mail::assertSent(EditionMail::class, fn (EditionMail $m): bool => $m->hasTo('equipe@exemple.fr') && ! $m->edition->asksReconfirmation());
        // Une lettre de test ne pose pas la question : rien n'est enregistré.
        expect($subscriber->refresh()->reconfirmation_asked_at?->toDateTimeString())->toBe('2027-01-23 06:00:00');
    });

    it('n’apparaît pas pendant une pause volontaire : aucune lettre ne part', function (): void {
        rcReader(extra: ['paused_until' => Carbon::parse('2027-03-01')]);

        rcSendOn('2027-01-23');

        expect(rcLastLetter())->toBeNull();
    });
});

describe('la page « Je lis toujours »', function (): void {
    beforeEach(function (): void {
        $this->subscriber = rcReader();
        $this->subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        rcAt('2027-02-01 12:00');
        $this->url = app(ReconfirmLinks::class)->for($this->subscriber);
    });

    it('ne fait rien à la simple visite : elle propose un bouton', function (): void {
        $this->get($this->url)
            ->assertOk()
            ->assertSee('<form method="post"', false)
            ->assertSee('Oui, je lis toujours')
            ->assertSee('noindex', false);

        $this->subscriber->refresh();
        expect($this->subscriber->last_reconfirmed_at)->toBeNull()
            ->and($this->subscriber->reconfirmation_asked_at)->not->toBeNull()
            ->and(rcStat('reconfirmed'))->toBe(0);
    });

    it('reconfirme par le bouton (POST) : le bandeau disparaît de la lettre suivante', function (): void {
        $this->post($this->url)->assertOk()->assertSee('C’est noté');

        $this->subscriber->refresh();
        expect($this->subscriber->last_reconfirmed_at?->toDateTimeString())->toBe('2027-02-01 11:00:00')
            ->and($this->subscriber->reconfirmation_asked_at)->toBeNull()
            ->and(rcStat('reconfirmed'))->toBe(1);

        rcSendOn('2027-02-02');
        expect(rcLastLetter()->edition->asksReconfirmation())->toBeFalse();
    });

    it('compte un double clic une seule fois', function (): void {
        $this->post($this->url)->assertOk();
        $this->post($this->url)->assertOk()->assertSee('C’est noté');

        expect(rcStat('reconfirmed'))->toBe(1);
    });

    it('refuse une signature modifiée, avec une page claire, sans rien changer', function (): void {
        $this->get($this->url.'x')->assertForbidden()->assertSee('Ce lien n’est plus valable');
        $this->post(str_replace('signature=', 'signature=0', $this->url))->assertForbidden();
        $this->post(str_replace('/je-lis-toujours/'.$this->subscriber->id, '/je-lis-toujours/'.($this->subscriber->id + 1), $this->url))->assertForbidden();
        $this->post(str_replace('v=', 'v=0', $this->url))->assertForbidden();

        expect($this->subscriber->refresh()->last_reconfirmed_at)->toBeNull();
    });

    it('répond 410 quand l’abonné a été effacé', function (): void {
        $this->subscriber->delete();

        $this->get($this->url)->assertStatus(410)->assertSee('Cette inscription n’existe plus');
        $this->post($this->url)->assertStatus(410);
    });

    it('répond 410 quand l’adresse s’est réinscrite depuis (nouvelle clé)', function (): void {
        $this->subscriber->update(['preferences_key' => bin2hex(random_bytes(32))]);

        $this->post($this->url)->assertStatus(410);
        expect($this->subscriber->refresh()->last_reconfirmed_at)->toBeNull();
    });

    it('répond 410 pour une inscription en attente (elle se confirme, elle ne se reconfirme pas)', function (): void {
        $this->subscriber->update(['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);

        $this->post($this->url)->assertStatus(410);
        expect($this->subscriber->refresh()->last_reconfirmed_at)->toBeNull();
    });

    it('ne dépose aucun cookie', function (): void {
        expect($this->get($this->url)->headers->getCookies())->toBe([])
            ->and($this->post($this->url)->headers->getCookies())->toBe([]);
    });
});

describe('la commande quotidienne', function (): void {
    it('est planifiée chaque jour, sur un seul serveur', function (): void {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'lacrue:reconfirmations'));

        expect($events)->toHaveCount(1)
            ->and($events->first()->onOneServer)->toBeTrue()
            ->and($events->first()->expression)->toBe('0 5 * * *')
            ->and($events->first()->timezone)->toBe('Europe/Paris');
    });

    it('met en pause le 30e jour du bandeau, pas le 29e, avec un seul dernier message', function (): void {
        $subscriber = rcReader();
        rcSendOn('2027-01-23');

        rcRun('2027-02-21 05:00'); // jour 89
        expect($subscriber->refresh()->reconfirmation_paused_at)->toBeNull()
            ->and(rcPauseMails())->toBe(0);

        rcRun('2027-02-22 05:00'); // jour 90
        expect($subscriber->refresh()->reconfirmation_paused_at?->toDateTimeString())->toBe('2027-02-22 04:00:00')
            ->and(rcPauseMails())->toBe(1)
            ->and(rcStat('reconfirm_paused'))->toBe(1);

        Mail::assertSent(ReconfirmationPauseMail::class, function (ReconfirmationPauseMail $mail) use ($subscriber): bool {
            $html = $mail->renderHtml();
            $text = view('mail.reconfirmation-pause-text', $mail->templateData())->render();

            return $mail->hasTo('lectrice@exemple.fr')
                && $mail->envelope()->subject === 'Vos lettres La Crue sont en pause'
                && str_contains($html, 'Reprendre mes lettres')
                && str_contains($html, '/je-lis-toujours/'.$subscriber->id)
                && str_contains($html, '22 août 2027')
                && str_contains($text, 'Reprendre mes lettres : http')
                && str_contains($text, '22 août 2027')
                && $mail->headers()->text['x-campaign-id'] === 'reconfirmation'
                && $mail->headers()->text['x-swg-dis-t-o'] === 'yes'
                && str_contains($mail->headers()->text['List-Unsubscribe'], '/desinscription/');
        });
    });

    it('ne renvoie jamais le dernier message, relancée le même jour ou les jours suivants', function (): void {
        rcReader()->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);

        rcRun('2027-02-22 05:00');
        rcRun('2027-02-22 05:00');
        rcRun('2027-02-22 18:00');
        rcRun('2027-02-23 05:00');
        rcRun('2027-04-01 05:00');

        expect(rcPauseMails())->toBe(1)
            ->and(rcStat('reconfirm_paused'))->toBe(1);
    });

    it('arrête les lettres pendant la pause, y compris une lettre déjà en file', function (): void {
        $subscriber = rcReader();
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        Queue::fake([SendEdition::class]);
        rcSendOn('2027-02-21');
        Queue::assertPushed(SendEdition::class, 1);
        $job = Queue::pushed(SendEdition::class)->first();

        rcRun('2027-02-22 05:00');
        $job->handle();

        expect(Edition::sole()->status)->toBe(EditionStatus::Cancelled);
        rcSendOn('2027-02-22');
        rcSendOn('2027-03-15');
        expect(Edition::query()->count())->toBe(1)
            ->and(Subscriber::query()->receivingEditions()->count())->toBe(0);
    });

    it('n’envoie pas le dernier message à un abonné qui a repris avant son départ', function (): void {
        $subscriber = rcReader();
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        Queue::fake([SendReconfirmationPause::class]);

        rcRun('2027-02-22 05:00');
        $this->post(app(ReconfirmLinks::class)->for($subscriber))->assertOk();
        Queue::pushed(SendReconfirmationPause::class)->first()->handle(app(Reconfirmation::class), app(ReconfirmLinks::class));

        expect(rcPauseMails())->toBe(0);
    });

    it('ne met dans la file que le numéro de l’abonné, et n’écrit pas son adresse dans la sortie', function (): void {
        rcReader()->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        Queue::fake([SendReconfirmationPause::class]);
        rcAt('2027-02-22 05:00');

        Artisan::call('lacrue:reconfirmations');

        expect(Artisan::output())->not->toContain('lectrice@exemple.fr')->toContain('1 abonné mis en pause');
        Queue::assertPushed(SendReconfirmationPause::class, fn (SendReconfirmationPause $job): bool => ! str_contains(serialize($job), 'lectrice@exemple.fr') && ! str_contains(serialize($job), 'exemple.fr'));
    });

    it('efface l’adresse pile six mois après le début de la pause, pas la veille', function (): void {
        $subscriber = rcReader();
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        $url = app(ReconfirmLinks::class)->for($subscriber);
        rcRun('2027-02-22 05:00');

        rcRun('2027-08-21 05:00');
        expect(Subscriber::query()->whereKey($subscriber->id)->exists())->toBeTrue();

        rcRun('2027-08-22 05:00');
        expect(Subscriber::query()->whereKey($subscriber->id)->exists())->toBeFalse()
            ->and(DB::table('subscriber_preferences')->count())->toBe(0)
            ->and(rcStat('reconfirm_erased'))->toBe(1)
            ->and(rcPauseMails())->toBe(1);

        $this->get($url)->assertStatus(410);
        rcRun('2027-08-23 05:00');
        expect(rcStat('reconfirm_erased'))->toBe(1);
    });

    it('rattrape une passe manquée : pause en retard, effacement compté depuis la vraie pause', function (): void {
        $subscriber = rcReader();
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);

        rcRun('2027-03-04 05:00'); // dix jours de passes manquées
        expect($subscriber->refresh()->reconfirmation_paused_at?->toDateString())->toBe('2027-03-04')
            ->and(rcPauseMails())->toBe(1);

        rcRun('2027-09-03 05:00');
        expect(Subscriber::query()->whereKey($subscriber->id)->exists())->toBeTrue();
        rcRun('2027-09-10 05:00'); // passe du 4 septembre manquée aussi
        expect(Subscriber::query()->whereKey($subscriber->id)->exists())->toBeFalse();
    });

    it('ne touche pas un abonné à qui aucune lettre n’a posé la question', function (): void {
        $subscriber = rcReader();

        rcRun('2027-08-01 05:00');

        expect($subscriber->refresh()->reconfirmation_paused_at)->toBeNull()
            ->and(rcPauseMails())->toBe(0);
    });

    it('ne touche pas un abonné reconfirmé entre-temps', function (): void {
        $subscriber = rcReader();
        rcSendOn('2027-01-23');
        rcAt('2027-02-10 12:00');
        $this->post(app(ReconfirmLinks::class)->for($subscriber))->assertOk();

        rcRun('2027-02-22 05:00');
        rcRun('2027-03-30 05:00');

        expect($subscriber->refresh()->reconfirmation_paused_at)->toBeNull()
            ->and(rcPauseMails())->toBe(0);
        // La question revient 60 jours après la reconfirmation du 10 février : le 11 avril 2027.
        rcSendOn('2027-04-10');
        expect(rcLastLetter()->edition->asksReconfirmation())->toBeFalse();
        rcSendOn('2027-04-11');
        expect(rcLastLetter()->edition->asksReconfirmation())->toBeTrue();
    });

    it('ne met jamais en pause ni n’efface pendant une pause volontaire', function (): void {
        $subscriber = rcReader(extra: ['paused_until' => Carbon::parse('2027-06-01')]);
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);

        rcRun('2027-02-22 05:00');
        rcRun('2027-05-31 05:00');

        expect($subscriber->refresh()->reconfirmation_paused_at)->toBeNull()
            ->and(rcPauseMails())->toBe(0);
    });

    it('laisse au retour d’une pause volontaire 30 jours de bandeau avant toute pause', function (): void {
        $subscriber = rcReader();
        rcSendOn('2027-01-23'); // question posée
        rcAt('2027-02-01 12:00');
        // Pause de 3 mois choisie dans le centre de préférences : un clic déclaré.
        $this->post('/preferences/'.$subscriber->preferences_key.'/pause', ['duration' => '3m'])->assertRedirect();
        $subscriber->refresh();
        expect($subscriber->last_reconfirmed_at?->toDateString())->toBe('2027-02-01')
            ->and($subscriber->reconfirmation_asked_at)->toBeNull();

        rcRun('2027-02-22 05:00');
        rcSendOn('2027-04-15'); // en pause : rien ne part
        expect($subscriber->refresh()->reconfirmation_paused_at)->toBeNull();

        rcSendOn('2027-05-02'); // pause finie le 1er mai à 12 h ; 60 jours passés depuis le 1er février
        expect(rcLastLetter()->edition->asksReconfirmation())->toBeTrue()
            ->and($subscriber->refresh()->reconfirmation_asked_at?->toDateString())->toBe('2027-05-02');

        rcRun('2027-05-31 05:00');
        expect($subscriber->refresh()->reconfirmation_paused_at)->toBeNull();
        rcRun('2027-06-01 05:00');
        expect($subscriber->refresh()->reconfirmation_paused_at)->not->toBeNull();
    });
});

describe('la reprise depuis le dernier message', function (): void {
    beforeEach(function (): void {
        $this->subscriber = rcReader();
        $this->subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        rcRun('2027-02-22 05:00');
        $this->url = app(ReconfirmLinks::class)->for($this->subscriber->refresh());
        rcAt('2027-03-01 12:00');
    });

    it('propose de reprendre, avec la date d’effacement, sans rien faire à la visite', function (): void {
        $this->get($this->url)->assertOk()->assertSee('Reprendre mes lettres')->assertSee('22 août 2027');

        expect($this->subscriber->refresh()->reconfirmation_paused_at)->not->toBeNull();
    });

    it('reprend et reconfirme par le bouton : les lettres repartent, plus d’effacement prévu', function (): void {
        $this->post($this->url)->assertOk()->assertSee('Vos lettres reprennent');

        $this->subscriber->refresh();
        expect($this->subscriber->reconfirmation_paused_at)->toBeNull()
            ->and($this->subscriber->reconfirmation_asked_at)->toBeNull()
            ->and($this->subscriber->last_reconfirmed_at?->toDateString())->toBe('2027-03-01')
            ->and(rcStat('reconfirmed'))->toBe(1);

        rcSendOn('2027-03-02');
        expect(rcLastLetter())->not->toBeNull()
            ->and(rcLastLetter()->edition->asksReconfirmation())->toBeFalse();

        rcRun('2027-08-22 05:00');
        expect(Subscriber::query()->whereKey($this->subscriber->id)->exists())->toBeTrue();
    });

    it('reprend aussi depuis le centre de préférences, qui dit la pause et la date d’effacement', function (): void {
        $base = '/preferences/'.$this->subscriber->preferences_key;
        $this->get($base)->assertOk()->assertSee('Vous lisez toujours ?')->assertSee('22 août 2027')->assertSee('Reprendre mes lettres');

        $this->post($base.'/reprendre')->assertRedirect();

        $this->subscriber->refresh();
        expect($this->subscriber->reconfirmation_paused_at)->toBeNull()
            ->and($this->subscriber->last_reconfirmed_at?->toDateString())->toBe('2027-03-01');
        $this->get($base)->assertOk()->assertDontSee('22 août 2027');
    });
});

describe('le centre de préférences', function (): void {
    it('compte un enregistrement de réglages comme une réponse', function (): void {
        $subscriber = rcReader();
        $subscriber->update(['reconfirmation_asked_at' => Carbon::parse('2027-01-23 06:00')]);
        rcAt('2027-02-01 12:00');

        app(Preferences::class)->setMediaChoice($subscriber, Media::sole()->id, SubscriberMediaMode::Priority);

        $subscriber->refresh();
        expect($subscriber->reconfirmation_asked_at)->toBeNull()
            ->and($subscriber->last_reconfirmed_at?->toDateString())->toBe('2027-02-01');
    });

    it('ne reconfirme pas une inscription en attente', function (): void {
        $subscriber = rcReader(extra: ['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);

        app(Preferences::class)->resume($subscriber);

        expect($subscriber->refresh()->last_reconfirmed_at)->toBeNull();
    });
});

describe('les pages publiques et l’administration', function (): void {
    it('le registre vie privée affiche les délais de la configuration', function (): void {
        config(['lacrue.reconfirm.banner_after_days' => 45, 'lacrue.reconfirm.pause_after_days' => 21, 'lacrue.reconfirm.erase_after_months' => 4]);

        $this->get('/confidentialite')
            ->assertOk()
            ->assertSee('45 jours après la dernière confirmation')
            ->assertSee('21 jours')
            ->assertSee('effacée 4 mois après le début de cette pause')
            ->assertDontSee('{reconfirm.');
    });

    it('« La règle » donne les délais lus dans la configuration', function (): void {
        config(['lacrue.reconfirm.banner_after_days' => 45, 'lacrue.reconfirm.pause_after_days' => 21, 'lacrue.reconfirm.erase_after_months' => 4]);

        $this->get('/la-regle')
            ->assertOk()
            ->assertSee('45 jours après votre dernière confirmation')
            ->assertSee('Sans réponse 21 jours')
            ->assertSee('nous effaçons votre adresse 4 mois plus tard');
    });

    it('l’administration affiche les compteurs du jour, sans rien d’individuel, et garde les rebonds', function (): void {
        DB::table('signup_stats')->insert(['day' => '2026-11-24', 'reconfirmed' => 3, 'reconfirm_paused' => 2, 'reconfirm_erased' => 1]);
        rcReader('pause@exemple.fr')->update(['reconfirmation_paused_at' => Carbon::now()]);

        $this->actingAs(adminUser())->get('/admin/inscriptions')
            ->assertOk()
            ->assertSeeInOrder(['Reconfirmation', 'Réponses “Je lis toujours”', 'Mises en pause', 'Adresses effacées', 'Rebonds et plaintes'])
            ->assertSee('en pause faute de réponse')
            ->assertDontSee('pause@exemple.fr');
    });
});
