<?php

declare(strict_types=1);

use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageUrls;
use App\Domain\Images\LogoFrame;
use App\Domain\Media\MediaEditor;
use App\Jobs\CopyMediaImage;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\ImageCopy;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../../Unit/Images/fixtures.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'country' => 'FR']);
});

it('affiche sur la fiche publique le logo copié, servi depuis l’instance', function (): void {
    $this->media->update(['logo_url' => 'https://basta.example/logo.png']);
    Http::fake(['https://basta.example/logo.png' => Http::response(imageFixture('transparent-texte.png'), 200, ['Content-Type' => 'image/png'])]);
    $this->artisan('lacrue:cache-images')->assertSuccessful();
    $copy = ImageCopy::findOrFail(ImageUrls::hash('https://basta.example/logo.png', ImagePurpose::Logo));

    $html = (string) $this->get('/medias/basta')->assertOk()->getContent();

    expect($html)->toContain('src="/i/'.$copy->hash.'.'.$copy->type()?->extension().'"')
        ->toContain('alt="" class="fiche-logo"')
        ->not->toContain('basta.example/logo.png');
    $this->get('/i/'.$copy->hash.'.'.$copy->type()?->extension())->assertOk();
});

it('n’affiche pas de logo tant qu’il n’est pas copié, jamais l’adresse du média', function (): void {
    $this->media->update(['logo_url' => 'https://basta.example/logo.png']);

    $html = (string) $this->get('/medias/basta')->assertOk()->getContent();

    expect($html)->not->toContain('basta.example/logo.png')->not->toContain('class="fiche-logo"');
});

it('enregistre le logo depuis l’administration, au journal, et refuse une adresse qui n’est pas web', function (): void {
    $admin = adminUser();

    $this->actingAs($admin)->post("/admin/suivi/{$this->media->id}", ['logo_url' => 'https://basta.example/logo.png'])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png')
        ->and(AdminChange::where('action', 'media.update')->latest('id')->first()?->after['logo_url'] ?? null)->toBe('https://basta.example/logo.png');

    $this->actingAs($admin)->post("/admin/suivi/{$this->media->id}", ['logo_url' => 'javascript:alert(1)'])->assertSessionHasErrors('logo_url');
    $this->actingAs($admin)->post("/admin/suivi/{$this->media->id}", ['logo_url' => 'file:///etc/passwd'])->assertSessionHasErrors('logo_url');
    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png');
});

it('montre le champ du logo dans l’administration', function (): void {
    $this->actingAs(adminUser())->get('/admin/suivi?statut=tous')->assertOk()->assertSee('name="logo_url"', false);
});

it('change le logo par l’outil MCP update-media, et dit où en est la copie', function (): void {
    Queue::fake(); // la copie immédiate attend : get-media dit « en attente »
    $admin = User::factory()->create(['name' => 'Camille Admin', 'two_factor_confirmed_at' => now()]);

    AdminServer::actingAs($admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'basta', 'logo_url' => 'https://basta.example/logo.png', 'apply' => true])->assertOk();
    AdminServer::actingAs($admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'basta', 'logo_url' => 'javascript:alert(1)', 'apply' => true])->assertHasErrors();
    AdminServer::actingAs($admin)->tool(Tools\GetMediaTool::class, ['media' => 'basta'])->assertOk()->assertSee('en attente de copie');

    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png');
});

it('copie le logo recadré, avec une marge, en PNG : jamais collé au bord de sa plaque', function (): void {
    $this->media->update(['logo_url' => 'https://basta.example/logo.png']);
    Http::fake(['https://basta.example/logo.png' => Http::response(logoPng(215, 70, 0, background: [0xFF, 0xFF, 0xFF]), 200, ['Content-Type' => 'image/png'])]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();
    $copy = ImageCopy::findOrFail(ImageUrls::hash('https://basta.example/logo.png', ImagePurpose::Logo));
    $margins = LogoFrame::margins(imagecreatefromstring((string) base64_decode((string) $copy->content)));

    expect($copy->mime_type)->toBe('image/png')->and($margins)->not->toBeNull()
        ->and(min($margins))->toBeGreaterThanOrEqual(LogoFrame::MIN_MARGIN);
});

it('enregistre et copie le favicon, sans l’afficher sur la fiche', function (): void {
    $admin = User::factory()->create(['name' => 'Camille Admin', 'two_factor_confirmed_at' => now()]);

    Http::fake(['https://basta.example/icon.png' => Http::response(logoPng(180, 180, 20), 200, ['Content-Type' => 'image/png'])]);
    AdminServer::actingAs($admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'basta', 'favicon_url' => 'https://basta.example/icon.png', 'apply' => true])->assertOk();
    AdminServer::actingAs($admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'basta', 'favicon_url' => 'javascript:alert(1)', 'apply' => true])->assertHasErrors();

    $copy = ImageCopy::findOrFail(ImageUrls::hash('https://basta.example/icon.png', ImagePurpose::Icon));
    expect($copy->mime_type)->toBe('image/png')->and($copy->width)->toBe(180);
    AdminServer::actingAs($admin)->tool(Tools\GetMediaTool::class, ['media' => 'basta'])->assertOk()->assertSee('copié (180 × 180 px');
    $this->actingAs(adminUser())->get('/admin/suivi?statut=tous')->assertOk()->assertSee('name="favicon_url"', false);
    expect((string) $this->get('/medias/basta')->getContent())->not->toContain($copy->hash);
});

it('copie à part, avec sa marge, un logo qui sert aussi d’image aux articles', function (): void {
    $url = 'https://basta.example/partage.png';
    $this->media->update(['logo_url' => $url]);
    $feed = $this->media->feeds()->create(['url' => 'https://basta.example/feed', 'is_active' => true, 'interval_minutes' => 60]);
    Article::create(['media_id' => $this->media->id, 'feed_id' => $feed->id, 'guid' => 'a1', 'url' => 'https://basta.example/a1', 'title' => 'Un article', 'image_url' => $url, 'published_at' => now(), 'first_seen_at' => now()]);
    Http::fake([$url => Http::response(logoPng(215, 70, 0, background: [0xFF, 0xFF, 0xFF]), 200, ['Content-Type' => 'image/png'])]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();

    $article = ImageCopy::findOrFail(ImageUrls::hash($url));
    $logo = ImageCopy::findOrFail(ImageUrls::hash($url, ImagePurpose::Logo));
    expect($article->mime_type)->toBe('image/jpeg')->and($logo->mime_type)->toBe('image/png')
        ->and(min(LogoFrame::margins(imagecreatefromstring((string) base64_decode((string) $logo->content)))))->toBeGreaterThanOrEqual(8)
        ->and((string) $this->get('/medias/basta')->getContent())->toContain('/i/'.$logo->hash.'.png');
});

it('copie le logo et le favicon dès qu’ils sont enregistrés, sans attendre le passage régulier', function (): void {
    Http::fake([
        'https://basta.example/logo.png' => Http::response(logoPng(215, 70, 0, background: [0xFF, 0xFF, 0xFF]), 200, ['Content-Type' => 'image/png']),
        'https://basta.example/icon.png' => Http::response(logoPng(180, 180, 20), 200, ['Content-Type' => 'image/png']),
    ]);

    app(MediaEditor::class)->update($this->media, ['logo_url' => 'https://basta.example/logo.png', 'favicon_url' => 'https://basta.example/icon.png']);

    expect(ImageCopy::find(ImageUrls::hash('https://basta.example/logo.png', ImagePurpose::Logo))?->isCopied())->toBeTrue()
        ->and(ImageCopy::find(ImageUrls::hash('https://basta.example/icon.png', ImagePurpose::Icon))?->isCopied())->toBeTrue();
});

it('copie le PNG contenu dans un favicon.ico', function (): void {
    Http::fake(['https://basta.example/favicon.ico' => Http::response(icoOf([[16, 16, logoPng(16, 16, 0)], [180, 180, logoPng(180, 180, 20)]]), 200, ['Content-Type' => 'image/x-icon'])]);

    app(MediaEditor::class)->update($this->media, ['favicon_url' => 'https://basta.example/favicon.ico']);

    $copy = ImageCopy::find(ImageUrls::hash('https://basta.example/favicon.ico', ImagePurpose::Icon));
    expect($copy?->isCopied())->toBeTrue()->and($copy->mime_type)->toBe('image/png')->and($copy->width)->toBe(180);
});

it('ne relance pas de copie quand le logo ne change pas', function (): void {
    Queue::fake();
    $this->media->update(['logo_url' => 'https://basta.example/logo.png']);

    app(MediaEditor::class)->update($this->media, ['logo_url' => 'https://basta.example/logo.png', 'description' => 'Autre chose.']);
    Queue::assertNothingPushed();

    app(MediaEditor::class)->update($this->media, ['logo_url' => 'https://basta.example/nouveau.png']);
    Queue::assertPushed(CopyMediaImage::class, fn ($job): bool => $job->sourceUrl === 'https://basta.example/nouveau.png' && $job->purpose === ImagePurpose::Logo);
});

it('note l’échec d’une copie immédiate sans bloquer l’enregistrement', function (): void {
    Http::fake(['https://basta.example/logo.png' => Http::response('absent', 404)]);

    app(MediaEditor::class)->update($this->media, ['logo_url' => 'https://basta.example/logo.png']);

    expect($this->media->fresh()->logo_url)->toBe('https://basta.example/logo.png')
        ->and(ImageCopy::find(ImageUrls::hash('https://basta.example/logo.png', ImagePurpose::Logo))?->failure)->not->toBeNull();
});
