<?php

declare(strict_types=1);

use App\Domain\Images\ImageCopier;
use App\Domain\Images\ImageInspector;
use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageUrls;
use App\Domain\Network\HostResolver;
use App\Enums\FollowStatus;
use App\Models\Article;
use App\Models\ImageCopy;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\FakeHostResolver;

require_once __DIR__.'/../../Unit/Images/fixtures.php';

uses(RefreshDatabase::class);

function cacheMedia(string $slug, array $attributes = []): Media
{
    $media = Media::create(['slug' => $slug, 'name' => ucfirst($slug), 'website_url' => "https://{$slug}.example/"] + $attributes);
    $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);

    return $media;
}

function cacheArticle(Media $media, ?string $imageUrl, string $seen = '-1 hour'): Article
{
    return Article::create([
        'media_id' => $media->id, 'feed_id' => $media->feeds()->first()->id, 'guid' => uniqid('', true),
        'url' => "https://{$media->slug}.example/".uniqid(), 'title' => 'Un titre', 'image_url' => $imageUrl,
        'first_seen_at' => now()->modify($seen),
    ]);
}

function copyOf(string $url): ?ImageCopy
{
    return ImageCopy::find(ImageUrls::hash($url));
}

it('copie les images des articles récents et les logos, puis les sert depuis l’instance', function (): void {
    $basta = cacheMedia('basta', ['logo_url' => 'https://basta.example/logo.png']);
    cacheArticle($basta, 'https://basta.example/img/greve.jpg');
    Http::fake([
        'https://basta.example/img/greve.jpg' => Http::response(imageFixture('photo-exif-gps.jpg'), 200, ['Content-Type' => 'image/jpeg']),
        'https://basta.example/logo.png' => Http::response(imageFixture('transparent-texte.png'), 200, ['Content-Type' => 'image/png']),
    ]);

    $this->artisan('lacrue:cache-images')->expectsOutputToContain('2 copiées')->assertSuccessful();

    $photo = copyOf('https://basta.example/img/greve.jpg');
    expect($photo?->isCopied())->toBeTrue()
        ->and($photo->bytes())->not->toContain('CameraMaker')->not->toContain('commentaire secret')
        ->and((new ImageInspector)->inspect($photo->bytes())->type)->toBe($photo->type())
        ->and($photo->size)->toBe(strlen($photo->bytes()))
        ->and($photo->width)->toBe(extension_loaded('gd') ? 1040 : 1600)
        ->and(ImageCopy::find(ImageUrls::hash('https://basta.example/logo.png', ImagePurpose::Logo))?->isCopied())->toBeTrue();
});

it('ne retélécharge pas une image déjà copiée (idempotent)', function (): void {
    cacheArticle(cacheMedia('basta'), 'https://basta.example/img/greve.jpg');
    Http::fake(['*' => Http::response(imageFixture('petite-exif.jpg'))]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();
    $first = copyOf('https://basta.example/img/greve.jpg')->content;
    $this->artisan('lacrue:cache-images')->expectsOutputToContain('0 images à copier')->assertSuccessful();
    app(ImageCopier::class)->copy('https://basta.example/img/greve.jpg');

    Http::assertSentCount(1);
    expect(copyOf('https://basta.example/img/greve.jpg')->content)->toBe($first)->and(ImageCopy::count())->toBe(1);
});

it('copie une seule fois une image partagée par plusieurs articles', function (): void {
    $basta = cacheMedia('basta');
    cacheArticle($basta, 'https://basta.example/img/une.jpg');
    cacheArticle($basta, 'https://basta.example/img/une.jpg');
    Http::fake(['*' => Http::response(imageFixture('petite-exif.jpg'))]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();

    Http::assertSentCount(1);
});

it('laisse les vieux articles, les médias écartés et les liens internes', function (): void {
    cacheArticle(cacheMedia('vieux'), 'https://vieux.example/img.jpg', '-20 days');
    cacheArticle(cacheMedia('ecarte', ['follow_status' => FollowStatus::Excluded, 'excluded_reason' => 'Doublon.']), 'https://ecarte.example/img.jpg');
    cacheArticle(cacheMedia('local'), 'http://127.0.0.1:8000/wp-content/img.jpg');
    cacheArticle(cacheMedia('sans'), null);
    Http::fake(['*' => Http::response(imageFixture('petite-exif.jpg'))]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();

    Http::assertNothingSent();
    expect(ImageCopy::count())->toBe(0);
});

it('note un refus (SVG, faux JPEG, IP interne) sans rien copier', function (): void {
    app()->instance(HostResolver::class, new FakeHostResolver(['interne.example' => ['10.1.2.3']]));
    $media = cacheMedia('basta');
    cacheArticle($media, 'https://basta.example/logo.svg');
    cacheArticle($media, 'https://basta.example/faux.jpg');
    cacheArticle($media, 'https://interne.example/img.jpg');
    Http::fake([
        'https://basta.example/logo.svg' => Http::response('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 200, ['Content-Type' => 'image/jpeg']),
        'https://basta.example/faux.jpg' => Http::response("\xFF\xD8\xFF\xE0<html>pas une image</html>", 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $this->artisan('lacrue:cache-images')->expectsOutputToContain('3 en échec')->assertSuccessful();

    expect(copyOf('https://basta.example/logo.svg')->failure)->toContain('SVG')
        ->and(copyOf('https://basta.example/faux.jpg')->failure)->toContain('pas une image')
        ->and(copyOf('https://interne.example/img.jpg')->failure)->toContain('Adresse refusée')
        ->and(ImageCopy::whereNotNull('content')->count())->toBe(0);
    Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'interne.example'));
});

it('retente un échec après le délai, et pas au-delà du nombre d’essais', function (): void {
    cacheArticle(cacheMedia('basta'), 'https://basta.example/img.jpg');
    Http::fake(['*' => Http::response('Non', 503)]);

    $this->artisan('lacrue:cache-images');
    $this->artisan('lacrue:cache-images'); // trop tôt : pas de nouvel essai
    Http::assertSentCount(1);

    $this->travel(7)->hours();
    $this->artisan('lacrue:cache-images');
    $this->travel(7)->hours();
    $this->artisan('lacrue:cache-images');
    $this->travel(7)->hours();
    $this->artisan('lacrue:cache-images'); // trois essais faits : on n'insiste plus

    Http::assertSentCount(3);
    expect(copyOf('https://basta.example/img.jpg')->attempts)->toBe(3)
        ->and(copyOf('https://basta.example/img.jpg')->failure)->toContain('503');
});

it('ne laisse pas un média qui ne répond pas bloquer les autres', function (): void {
    $lent = cacheMedia('lent');
    foreach (range(1, 4) as $i) {
        cacheArticle($lent, "https://lent.example/img{$i}.jpg", "-{$i} minutes");
    }
    cacheArticle(cacheMedia('basta'), 'https://basta.example/img.jpg', '-10 minutes');
    Http::fake([
        'https://lent.example/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        'https://basta.example/*' => Http::response(imageFixture('petite-exif.jpg')),
    ]);

    $this->artisan('lacrue:cache-images')->expectsOutputToContain('1 copiées, 1 en échec, 3 laissées')->assertSuccessful();

    expect(copyOf('https://basta.example/img.jpg')?->isCopied())->toBeTrue();
    // Un seul essai chez le média lent (noté en échec) : ses autres images attendent la passe suivante.
    expect(ImageCopy::where('source_url', 'like', 'https://lent.example/%')->count())->toBe(1)
        ->and(ImageCopy::where('source_url', 'like', 'https://lent.example/%')->first()->failure)->toContain('injoignable');
});

it('copie au plus le nombre d’images prévu par passe, les plus récentes d’abord', function (): void {
    $media = cacheMedia('basta');
    cacheArticle($media, 'https://basta.example/ancienne.jpg', '-2 days');
    cacheArticle($media, 'https://basta.example/recente.jpg', '-1 minute');
    Http::fake(['*' => Http::response(imageFixture('petite-exif.jpg'))]);

    $this->artisan('lacrue:cache-images', ['--limit' => 1])->assertSuccessful();

    expect(copyOf('https://basta.example/recente.jpg'))->not->toBeNull()->and(copyOf('https://basta.example/ancienne.jpg'))->toBeNull();
});

it('copie un WebP en JPEG avec GD, et le refuse sans GD', function (): void {
    cacheArticle(cacheMedia('basta'), 'https://basta.example/img.webp');
    Http::fake(['*' => Http::response(imageFixture('image.webp'), 200, ['Content-Type' => 'image/webp'])]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();

    $copy = copyOf('https://basta.example/img.webp');
    if (extension_loaded('gd')) {
        expect($copy->isCopied())->toBeTrue()->and($copy->mime_type)->toBe('image/jpeg');
    } else {
        expect($copy->isCopied())->toBeFalse()->and($copy->failure)->toContain('GD');
    }
});

it('ne garde pas un GIF animé tel quel', function (): void {
    cacheArticle(cacheMedia('basta'), 'https://basta.example/anime.gif');
    Http::fake(['*' => Http::response(imageFixture('anime.gif'), 200, ['Content-Type' => 'image/gif'])]);

    $this->artisan('lacrue:cache-images')->assertSuccessful();

    $copy = copyOf('https://basta.example/anime.gif');
    expect($copy->mime_type === null || $copy->mime_type === 'image/jpeg')->toBeTrue()
        ->and($copy->isCopied() ? ImageInspector::gifFrames($copy->bytes()) : 0)->toBe(0);
});
