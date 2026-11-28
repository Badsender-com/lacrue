<?php

declare(strict_types=1);

use App\Domain\Subscriptions\FormToken;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Feedback;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

afterEach(fn () => Carbon::setTestNow());

function feedbackToken(): string
{
    return app(FormToken::class)->issue(Carbon::now()->subMinute()->toDateTimeImmutable());
}

describe('le formulaire de retour', function (): void {
    it('s’affiche sans cookie ni session, avec de vrais libellés', function (): void {
        $response = $this->get('/retour')->assertOk()
            ->assertSee('Votre avis sur la lettre')
            ->assertSee('<label for="misfiled"', false)
            ->assertSee('<label for="comment"', false)
            ->assertSee('anonyme');

        expect($response->headers->getCookies())->toBe([]);
    });

    it('enregistre une réponse anonyme : ni adresse IP, ni email, ni abonné', function (): void {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/retour', [
            'relevance' => 'partly', 'misfiled' => 'Le papier sur la grève est dans “Culture”.', 'comment' => '', 'form_token' => feedbackToken(),
        ])->assertRedirect('/retour/merci');

        $row = (array) DB::table('feedback')->sole();
        expect(Schema::getColumnListing('feedback'))->toEqualCanonicalizing(['id', 'relevance', 'misfiled', 'comment', 'created_at'])
            ->and($row['relevance'])->toBe('partly')
            ->and($row['comment'])->toBeNull()
            ->and(json_encode($row))->not->toContain('203.0.113.7');
    });

    it('demande au moins une réponse et refuse un texte trop long', function (): void {
        $this->post('/retour', ['form_token' => feedbackToken()])->assertStatus(422)->assertSee('Répondez à au moins une question');
        $this->post('/retour', ['comment' => str_repeat('a', 2001), 'form_token' => feedbackToken()])->assertStatus(422)->assertSee("dépasse 2\u{202F}000 caractères");
        $this->post('/retour', ['relevance' => 'peut-être', 'form_token' => feedbackToken()])->assertStatus(422);

        expect(Feedback::count())->toBe(0);
    });

    it('ignore les robots sans rien garder', function (): void {
        $this->post('/retour', ['comment' => 'spam', 'website' => 'x', 'form_token' => feedbackToken()])->assertRedirect('/retour/merci');
        $this->post('/retour', ['comment' => 'spam'])->assertRedirect('/retour/merci');
        $this->post('/retour', ['comment' => 'spam', 'form_token' => app(FormToken::class)->issue(Carbon::now()->toDateTimeImmutable())])->assertRedirect('/retour/merci');

        expect(Feedback::count())->toBe(0);
    });

    it('échappe le texte saisi dans l’administration', function (): void {
        Feedback::create(['comment' => '<script>alert(1)</script>']);

        $this->actingAs(adminUser())->get('/admin/retours')->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    });

    it('est réservée à l’administration, qui peut effacer un retour', function (): void {
        $feedback = Feedback::create(['relevance' => 'yes']);

        $this->get('/admin/retours')->assertRedirect('/admin/login');
        $this->post("/admin/retours/{$feedback->id}/effacer")->assertRedirect('/admin/login');
        expect(Feedback::count())->toBe(1);

        $this->actingAs(adminUser())->post("/admin/retours/{$feedback->id}/effacer")->assertRedirect('/admin/retours');
        expect(Feedback::count())->toBe(0);
    });
});

it('efface les retours plus anciens que la durée de conservation', function (): void {
    Carbon::setTestNow('2026-05-01 10:00:00');
    Feedback::create(['comment' => 'ancien']);
    Carbon::setTestNow('2026-11-22 10:00:00');
    Feedback::create(['comment' => 'récent']);

    $this->artisan('lacrue:purge-feedback')->assertSuccessful();

    expect(Feedback::pluck('comment')->all())->toBe(['récent']);
});

it('n’affiche le lien en pied de lettre que pendant un test, sans rien qui identifie le lecteur', function (bool $enabled): void {
    Mail::fake();
    config(['lacrue.feedback.link_in_letters' => $enabled]);
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $article = Article::create(['media_id' => $media->id, 'feed_id' => $media->feeds()->create(['url' => 'https://basta.example/feed'])->id, 'guid' => 'a', 'url' => 'https://basta.example/a', 'title' => 'Les urgences ferment la nuit', 'published_at' => now()->subHour(), 'first_seen_at' => now()->subHour()]);
    $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);

    $this->post('/inscription', ['email' => 'testeuse@exemple.fr', 'frequency' => 'daily', 'time_1' => '07:00', 'themes' => ['sante'], 'form_token' => feedbackToken()]);

    $mail = Mail::sent(EditionMail::class)->first();
    $html = EditionMail::renderHtml($mail->edition);
    $text = view('mail.edition-text', ['view' => $mail->edition])->render();
    if ($enabled) {
        expect($html)->toMatch('#<a href="https?://[^"]+/retour"[^>]*>Votre avis sur la lettre</a>#')
            ->and($text)->toMatch('#Votre avis sur la lettre : https?://\S+/retour\n#');
    } else {
        expect($html)->not->toContain('/retour')->and($text)->not->toContain('/retour');
    }
})->with(['affiché' => true, 'masqué' => false]);

describe('cas limites du formulaire (revue)', function (): void {
    it('répond 422, pas 500, à un champ envoyé en tableau', function (): void {
        $this->post('/retour', ['relevance' => ['yes'], 'comment' => ['x'], 'form_token' => feedbackToken()])->assertStatus(422);
        $this->post('/retour', ['comment' => 'ok', 'form_token' => ['x']])->assertRedirect('/retour/merci');

        expect(Feedback::count())->toBe(0);
    });

    it('compte un retour à la ligne pour un caractère, comme le navigateur', function (): void {
        $text = str_repeat('a', 1980)."\r\n".str_repeat("b\r\n", 9); // 2009 caractères en CRLF, 1999 une fois normalisés

        $this->post('/retour', ['comment' => $text, 'form_token' => feedbackToken()])->assertRedirect('/retour/merci');

        expect(Feedback::sole()->comment)->not->toContain("\r");
    });

    it('garde un avis corrigé et renvoyé aussitôt après une erreur', function (): void {
        $first = $this->post('/retour', ['form_token' => feedbackToken()])->assertStatus(422);
        preg_match('/name="form_token" value="([^"]+)"/', (string) $first->getContent(), $m);

        $this->post('/retour', ['relevance' => 'yes', 'form_token' => $m[1]])->assertRedirect('/retour/merci');

        expect(Feedback::count())->toBe(1);
    });
});

it('pagine les retours en français et revient sur la même page après un effacement', function (): void {
    foreach (range(1, 51) as $i) {
        Feedback::create(['comment' => "retour {$i}"]);
    }

    $this->actingAs(adminUser())->get('/admin/retours')->assertOk()->assertSee('Page 1 sur 2')->assertSee('Plus anciens')->assertDontSee('Showing');
    $last = Feedback::query()->orderBy('id')->first();
    $this->actingAs(adminUser())->post("/admin/retours/{$last->id}/effacer?page=2")->assertRedirect('/admin/retours?page=2');
});
