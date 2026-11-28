<?php

declare(strict_types=1);

use App\Domain\Admin\AdminOperation;
use App\Domain\Media\MediaEditor;
use App\Domain\Network\HostResolver;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Models\AdminChange;
use App\Models\Feed;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\FakeHostResolver;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
    Http::fake(['*' => Http::response('<rss version="2.0"><channel><title>T</title><item><title>Un épisode</title><link>https://x.example/1</link><guid>1</guid><enclosure url="https://x.example/1.mp3" type="audio/mpeg" length="1"/></item></channel></rss>', 200, ['Content-Type' => 'application/rss+xml'])]);
});

it('ajoute un média à la main, avec son flux, et le note au journal', function (): void {
    $this->actingAs($this->admin)->post('/admin/suivi', ['name' => 'Le Nouveau Média', 'website_url' => 'https://nouveau.example/', 'country' => 'FR', 'feed_url' => 'https://nouveau.example/feed'])
        ->assertRedirect();

    $media = Media::where('slug', 'le-nouveau-media')->firstOrFail();
    expect($media->feeds()->pluck('url')->all())->toBe(['https://nouveau.example/feed'])
        ->and(AdminChange::where('action', 'media.create')->where('user_id', $this->admin->id)->where('source', 'admin')->exists())->toBeTrue()
        ->and(AdminChange::where('action', 'feed.create')->exists())->toBeTrue();
});

it('ajoute un flux de podcast à un média et règle son format', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();

    $this->actingAs($this->admin)->post("/admin/suivi/{$alpha->id}/flux", ['url' => 'https://alpha.example/podcast.xml', 'default_format' => 'podcast'])
        ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'flux ajouté (1 articles lus)'));

    $feed = Feed::where('url', 'https://alpha.example/podcast.xml')->firstOrFail();
    expect($feed->default_format)->toBe(ContentFormat::Podcast)->and($alpha->feeds()->count())->toBe(2);

    $this->actingAs($this->admin)->post("/admin/flux/{$feed->id}", ['url' => $feed->url, 'default_format' => 'video'])->assertRedirect();
    expect($feed->refresh()->default_format)->toBe(ContentFormat::Video)->and($feed->is_active)->toBeFalse();
});

it('refuse un flux qui vise le réseau interne', function (): void {
    app()->instance(HostResolver::class, new FakeHostResolver(['interne.example' => ['10.0.0.2']]));
    $alpha = Media::where('slug', 'alpha')->firstOrFail();

    $this->actingAs($this->admin)->post("/admin/suivi/{$alpha->id}/flux", ['url' => 'http://interne.example/feed'])
        ->assertSessionHasErrors('url');
    $this->actingAs($this->admin)->post("/admin/suivi/{$alpha->id}/flux", ['url' => 'http://169.254.169.254/latest'])
        ->assertSessionHasErrors('url');
    expect($alpha->feeds()->count())->toBe(1);
});

it('journalise les changements du suivi, et le journal ne garde que ce qui change', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();

    $this->actingAs($this->admin)->post("/admin/suivi/{$alpha->id}", ['description' => 'Média alpin.', 'exclude' => '1', 'excluded_reason' => 'Doublon.'])->assertRedirect();

    $update = AdminChange::where('action', 'media.update')->sole();
    expect($update->before)->toBe(['description' => null])->and($update->after)->toBe(['description' => 'Média alpin.'])
        ->and(AdminChange::where('action', 'media.exclude')->sole()->after)->toMatchArray(['follow_status' => 'excluded', 'excluded_reason' => 'Doublon.']);

    $this->actingAs($this->admin)->get('/admin/journal')->assertOk()->assertSee('media.exclude')->assertSee('Doublon.');
});

it('fait un essai à blanc qui dit ce qui changerait sans rien garder', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();

    $result = app(AdminOperation::class)->run(fn () => app(MediaEditor::class)->update($alpha, ['description' => 'Essai']), apply: false);

    expect($result['applied'])->toBeFalse()
        ->and($result['changes'][0]['after'])->toBe(['description' => 'Essai'])
        ->and($alpha->refresh()->description)->toBeNull()
        ->and(AdminChange::count())->toBe(0);
});

it('applique les mêmes règles de saisie partout', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();

    expect(fn () => app(MediaEditor::class)->update($alpha, ['mastodon_url' => 'javascript:alert(1)']))->toThrow(ValidationException::class)
        ->and(fn () => app(MediaEditor::class)->create(['name' => 'X', 'website_url' => 'https://alpha.example/']))->toThrow(ValidationException::class)
        ->and(fn () => app(MediaEditor::class)->exclude($alpha, ' '))->toThrow(ValidationException::class);
});

it('efface le journal au-delà de sa durée de conservation', function (): void {
    AdminChange::create(['source' => 'admin', 'action' => 'media.update', 'created_at' => now()->subDays(400)]);
    AdminChange::create(['source' => 'admin', 'action' => 'media.update', 'created_at' => now()->subDays(10)]);

    $this->artisan('lacrue:purge-admin-changes')->assertSuccessful();

    expect(AdminChange::count())->toBe(1);
});

it('rend un média écarté au diagnostic', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    app(MediaEditor::class)->exclude($alpha, 'Essai');
    app(MediaEditor::class)->reinstate($alpha->refresh());

    expect($alpha->refresh()->follow_status)->not->toBe(FollowStatus::Excluded);
});
