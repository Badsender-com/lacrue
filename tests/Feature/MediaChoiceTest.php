<?php

declare(strict_types=1);

use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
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
    // Données de départ datées d'avant les envois testés, quelle que soit la date réelle du jour.
    Carbon::setTestNow('2026-11-01 12:00:00');
    $this->media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $this->key = str_repeat('ab', 32);
    $this->subscriber = Subscriber::create(['email' => 'camille@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => $this->key, 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
    $this->subscriber->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);
});

afterEach(fn () => Carbon::setTestNow());

it('ne change rien à la simple visite du lien, et montre le choix en cours', function (): void {
    $this->subscriber->mediaChoices()->create(['media_id' => $this->media->id, 'mode' => SubscriberMediaMode::Priority]);

    $response = $this->get("/preferences/{$this->key}/media/{$this->media->id}")->assertOk()
        ->assertSee('Basta! dans vos lettres')
        ->assertSee('value="priority" checked', false)
        ->assertSee('<form method="post"', false)
        ->assertHeader('Cache-Control');

    expect($response->headers->getCookies())->toBe([])
        ->and($this->subscriber->mediaChoices()->sole()->mode)->toBe(SubscriberMediaMode::Priority);
});

it('enregistre le choix au bouton, sans toucher aux autres réglages ni à leur date', function (string $choice, ?SubscriberMediaMode $mode): void {
    $other = Media::create(['slug' => 'autre', 'name' => 'Autre', 'website_url' => 'https://autre.example/', 'follow_status' => 'included']);
    $this->subscriber->mediaChoices()->create(['media_id' => $other->id, 'mode' => SubscriberMediaMode::Excluded]);
    $updatedAt = $this->subscriber->preferences->updated_at;
    Carbon::setTestNow(now()->addHour());

    $this->post("/preferences/{$this->key}/media/{$this->media->id}", ['choice' => $choice])->assertOk()->assertSee('Choix enregistré');

    expect($this->subscriber->mediaChoices()->where('media_id', $this->media->id)->first()?->mode)->toBe($mode)
        ->and($this->subscriber->mediaChoices()->where('media_id', $other->id)->sole()->mode)->toBe(SubscriberMediaMode::Excluded)
        ->and($this->subscriber->preferences()->sole()->updated_at->equalTo($updatedAt))->toBeTrue();
})->with([
    'plus' => ['priority', SubscriberMediaMode::Priority],
    'moins' => ['excluded', SubscriberMediaMode::Excluded],
    'normal' => ['included', null],
]);

it('refuse une clé inconnue et un média écarté', function (): void {
    $hidden = Media::create(['slug' => 'ecarte', 'name' => 'Écarté', 'website_url' => 'https://pr.example/', 'follow_status' => 'excluded', 'excluded_reason' => 'Boutique.']);

    $this->get('/preferences/'.str_repeat('cd', 32)."/media/{$this->media->id}")->assertNotFound();
    $this->get("/preferences/{$this->key}/media/{$hidden->id}")->assertNotFound();
    $this->post("/preferences/{$this->key}/media/{$hidden->id}", ['choice' => 'priority'])->assertNotFound();

    expect($this->subscriber->mediaChoices()->count())->toBe(0);
});

it('met le lien personnel à côté de chaque média de la lettre, en HTML et en texte, jamais dans le lien de l’article', function (): void {
    Mail::fake();
    Carbon::setTestNow('2026-11-23 06:00:00');
    $feed = $this->media->feeds()->create(['url' => 'https://basta.example/feed']);
    $article = Article::create(['media_id' => $this->media->id, 'feed_id' => $feed->id, 'guid' => 'a', 'url' => 'https://basta.example/a', 'title' => 'Les urgences ferment la nuit', 'published_at' => '2026-11-23 05:00:00', 'first_seen_at' => '2026-11-23 05:10:00']);
    $article->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);

    $this->artisan('lacrue:send-due')->assertSuccessful();

    $mail = Mail::sent(EditionMail::class)->first();
    $html = EditionMail::renderHtml($mail->edition);
    $text = view('mail.edition-text', ['view' => $mail->edition])->render();
    $link = "/preferences/{$this->key}/media/{$this->media->id}";
    expect($html)->toContain($link)->toContain('Plus ou moins de ce média')
        ->and($text)->toContain('Plus ou moins de ce média : ')->toContain($link)
        ->and($mail->edition->sections[0]->items[0]->url)->not->toContain($this->key);
});

it('ne change rien sans choix explicite (envoi vide ou préchargement)', function (): void {
    $this->subscriber->mediaChoices()->create(['media_id' => $this->media->id, 'mode' => SubscriberMediaMode::Excluded]);

    $this->post("/preferences/{$this->key}/media/{$this->media->id}", [])->assertStatus(422);
    $this->post("/preferences/{$this->key}/media/{$this->media->id}", ['choice' => 'n-importe-quoi'])->assertStatus(422);

    expect($this->subscriber->mediaChoices()->sole()->mode)->toBe(SubscriberMediaMode::Excluded);
});

it('reste accessible pour un média passé « à suivre » dont les articles sont encore dans les lettres', function (): void {
    $this->media->update(['follow_status' => 'to_follow']);

    $this->get("/preferences/{$this->key}/media/{$this->media->id}")->assertOk();
    $this->post("/preferences/{$this->key}/media/{$this->media->id}", ['choice' => 'excluded'])->assertOk();

    expect($this->subscriber->mediaChoices()->sole()->mode)->toBe(SubscriberMediaMode::Excluded);
});

it('supporte un double envoi sans erreur', function (): void {
    $this->post("/preferences/{$this->key}/media/{$this->media->id}", ['choice' => 'priority'])->assertOk();
    $this->post("/preferences/{$this->key}/media/{$this->media->id}", ['choice' => 'excluded'])->assertOk();

    expect($this->subscriber->mediaChoices()->sole()->mode)->toBe(SubscriberMediaMode::Excluded);
});
