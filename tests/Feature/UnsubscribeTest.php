<?php

declare(strict_types=1);

use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\UnsubscribeLinks;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Données de départ datées d'avant les envois testés, quelle que soit la date réelle du jour.
    Carbon::setTestNow('2026-11-01 12:00:00');
    Mail::fake();
    config(['lacrue.contact_email' => 'contact@lacrue.media', 'lacrue.unsubscribe_mail.address' => 'lacrue-unsub@lacrue.media', 'lacrue.unsubscribe_mail.imap.host' => 'imap.example', 'lacrue.unsubscribe_mail.imap.username' => 'boite', 'lacrue.unsubscribe_mail.imap.password' => 'secret-de-test']);
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $feed = $media->feeds()->create(['url' => 'https://basta.example/feed']);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => 'a', 'url' => 'https://basta.example/a', 'title' => 'Les urgences ferment la nuit', 'published_at' => '2026-11-23 05:00:00', 'first_seen_at' => '2026-11-23 05:10:00']);
    $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);

    $this->subscriber = Subscriber::create(['email' => 'camille@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => str_repeat('ab', 32), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
    $this->subscriber->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);
});

afterEach(fn () => Carbon::setTestNow());

function sendEditionAt(string $utc): EditionMail
{
    Carbon::setTestNow($utc);
    test()->artisan('lacrue:send-due')->assertSuccessful();

    $mail = null;
    Mail::assertSent(EditionMail::class, function (EditionMail $m) use (&$mail): bool {
        $mail = $m;

        return true;
    });

    return $mail;
}

describe('les en-têtes d’une édition', function (): void {
    it('portent la désinscription en un clic, par adresse signée et par email', function (): void {
        $headers = sendEditionAt('2026-11-23 06:00:00')->headers()->text;

        expect($headers['List-Unsubscribe'])->toMatch('#^<https?://[^>]+/desinscription/\d+\?[^>]*signature=[0-9a-f]{64}>, <mailto:lacrue-unsub\+\d+\.[0-9a-f]{16}@lacrue\.media\?subject=[^>]+>$#')
            ->and($headers['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click');
    });

    it('expirent à l’envoi suivant', function (): void {
        $headers = sendEditionAt('2026-11-23 06:00:00')->headers()->text;

        expect($headers['Expires'])->toBe('Tue, 24 Nov 2026 06:00:00 +0000');
    });

    it('portent les en-têtes Sweego, sans rien qui identifie l’abonné', function (): void {
        $headers = sendEditionAt('2026-11-23 06:00:00')->headers()->text;

        expect($headers['x-swg-dis-t-o'])->toBe('yes')
            ->and($headers['x-campaign-type'])->toBe('newsletter')
            ->and($headers['x-campaign-tags'])->toBe('edition')
            ->and($headers['x-campaign-id'])->toBe('edition');
        foreach ($headers as $name => $value) {
            if (str_starts_with(strtolower($name), 'x-')) {
                expect($value)->not->toContain('camille')->not->toContain((string) $this->subscriber->id)->not->toContain(str_repeat('ab', 32));
            }
        }
    });

    it('montrent le lien de désinscription en pied, en HTML et en texte', function (): void {
        $mail = sendEditionAt('2026-11-23 06:00:00');
        $url = app(UnsubscribeLinks::class)->for($this->subscriber->refresh());

        expect(EditionMail::renderHtml($mail->edition))->toContain('Me désinscrire')->toContain(e($url))
            ->and(view('mail.edition-text', ['view' => $mail->edition])->render())->toContain('Me désinscrire : '.$url);
    });
});

it('propose de recommander la lettre par email, sans aucun identifiant de l’abonné', function (): void {
    $mail = sendEditionAt('2026-11-23 06:00:00');
    $html = EditionMail::renderHtml($mail->edition);
    preg_match('#href="(mailto:\?subject=[^"]+)"#', $html, $m);
    $mailto = html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5);

    expect($html)->toMatch('#<a href="mailto:[^"]+" class="btn-bandeau"[^>]*>Partager</a>#')
        ->and(strpos($html, '>Partager</a>'))->toBeLessThan(strpos($html, 'Personnaliser ma lettre'))
        ->and(rawurldecode($mailto))->toContain('Je te recommande La Crue')->toContain('Pour t’inscrire : '.rtrim((string) config('app.url'), '/')."/\r\n\r\n")
        ->and($mailto)->not->toContain('+')->toContain('%0D%0A')
        ->and($mailto)->not->toContain((string) $this->subscriber->preferences_key)->not->toContain('camille')
        ->and(view('mail.edition-text', ['view' => $mail->edition])->render())->toContain('Partager La Crue : '.rtrim((string) config('app.url'), '/').'/');
});

it('donne à la lettre de bienvenue une désinscription en un clic et l’étiquette « bienvenue »', function (): void {
    $this->post('/inscription', [
        'email' => 'nouvelle@exemple.fr', 'frequency' => 'daily', 'time_1' => '07:00', 'themes' => ['sante'],
        'form_token' => app(FormToken::class)->issue(Carbon::now()->subMinute()->toDateTimeImmutable()),
    ]);

    Mail::assertSent(EditionMail::class, function (EditionMail $mail): bool {
        $headers = $mail->headers()->text;

        return str_contains($headers['List-Unsubscribe'], '/inscription/rien-demande/')
            && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click'
            && $headers['x-campaign-tags'] === 'bienvenue'
            && $headers['x-campaign-id'] === 'bienvenue';
    });
});

describe('la désinscription en un clic', function (): void {
    it('fonctionne par POST, sans confirmation ni cookie, comme le font les messageries', function (): void {
        $url = app(UnsubscribeLinks::class)->for($this->subscriber);

        $response = $this->call('POST', $url, ['List-Unsubscribe' => 'One-Click']);

        $response->assertOk()->assertSee('Votre adresse est effacée');
        expect($response->headers->getCookies())->toBe([]);
        expect(Subscriber::count())->toBe(0)
            ->and(DB::table('subscriber_preferences')->count())->toBe(0);
    });

    it('ne fait rien à la simple visite du lien visible : la page propose un bouton', function (): void {
        $this->get(app(UnsubscribeLinks::class)->for($this->subscriber))
            ->assertOk()->assertSee('<form method="post"', false)->assertSee('Me désinscrire');

        expect($this->subscriber->refresh()->status)->toBe(SubscriberStatus::Active);
    });

    it('refuse une adresse modifiée', function (): void {
        $url = app(UnsubscribeLinks::class)->for($this->subscriber);

        $this->post(str_replace('/desinscription/'.$this->subscriber->id, '/desinscription/999', $url))->assertForbidden();
        expect($this->subscriber->refresh()->status)->toBe(SubscriberStatus::Active);
    });

    it('répond calmement à un second clic, et l’ancien lien ne vaut plus après une réinscription', function (): void {
        $url = app(UnsubscribeLinks::class)->for($this->subscriber);
        $this->post($url)->assertOk();

        $this->post($url)->assertStatus(410)->assertSee('déjà désinscrit');

        // Réinscription de la même adresse : nouvel abonné, l'ancien lien ne le désinscrit pas.
        $again = Subscriber::create(['email' => 'camille@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => str_repeat('cd', 32), 'subscribed_at' => now(), 'confirmed_at' => now()]);
        $this->post($url)->assertStatus(410);
        expect($again->refresh()->status)->toBe(SubscriberStatus::Active);
    });

    it('efface tout pour une inscription jamais confirmée', function (): void {
        $this->subscriber->update(['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);

        $this->post(app(UnsubscribeLinks::class)->for($this->subscriber))->assertOk();

        expect(Subscriber::count())->toBe(0);
    });
});
