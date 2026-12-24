<?php

declare(strict_types=1);

use App\Domain\Mail\EditionUrls;
use App\Domain\Mail\EditionViewFactory;
use App\Domain\Selection\ArticleCard;
use App\Domain\Selection\ComposedEdition;
use App\Domain\Selection\ReaderSettings;
use App\Domain\Selection\Section;
use App\Enums\ContentFormat;
use App\Enums\Frequency;
use App\Enums\Paywalled;
use App\Mail\EditionMail;
use App\Mail\ReconfirmationPauseMail;
use App\Models\Article;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Lettre refondue (T45a), d'après le design system et le cadre des écrits.
 */

uses(RefreshDatabase::class);

function redesignMedia(string $slug, string $name, array $attributes = []): Media
{
    $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/"] + $attributes);
    $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);

    return $media;
}

function redesignArticle(Media $media, string $title, array $attributes = []): Article
{
    return Article::create($attributes + [
        'media_id' => $media->id, 'feed_id' => $media->feeds()->first()->id, 'guid' => uniqid(),
        'url' => "https://{$media->slug}.example/".Str::slug($title), 'title' => $title,
        'excerpt' => 'Un extrait court du chapô, coupé à la fin d’un mot…', 'first_seen_at' => '2026-11-21 06:00:00',
        'published_at' => '2026-11-20 16:00:00',
    ]);
}

function redesignCard(Article $article): ArticleCard
{
    return new ArticleCard($article->id, $article->media_id, 'FR', [], [], $article->format ?? ContentFormat::Article, Paywalled::No, false, false, new DateTimeImmutable('2026-11-21 06:00'));
}

function redesignUrls(bool $welcome = false, bool $reconfirm = false): EditionUrls
{
    return new EditionUrls('https://lacrue.media/preferences/cle', 'https://lacrue.media/preferences/cle#pause', 'https://lacrue.media/desinscription/signe',
        'https://lacrue.media/medias', 'https://lacrue.media/la-regle', null,
        $welcome ? 'https://lacrue.media/confirmer/signe' : null, $welcome ? 'https://lacrue.media/je-n-ai-rien-demande/signe' : null,
        reconfirm: $reconfirm ? 'https://lacrue.media/je-lis-toujours/signe' : null);
}

beforeEach(function (): void {
    config(['app.url' => 'https://lacrue.media']);
    $basta = redesignMedia('basta', 'Basta!', ['newsletter_url' => 'https://basta.example/lettre', 'has_newsletter' => true]);
    $media = redesignMedia('le-media', 'Le Média');
    $postillon = redesignMedia('postillon', 'Le Postillon');
    $paid = redesignArticle($media, 'Enquête sur les marchés publics', ['paywalled' => Paywalled::Yes]);
    $this->edition = new ComposedEdition([
        new Section(Section::THEME, 'social-et-travail', [redesignCard(redesignArticle($basta, 'Grève à la papeterie : la direction recule')), redesignCard($paid)]),
        new Section(Section::REGION, 'auvergne-rhone-alpes', [redesignCard(redesignArticle($postillon, 'Le téléphérique de Grenoble, dix ans après'))]),
    ], null, null, null);
    $this->settings = fn (Frequency $f = Frequency::Daily) => new ReaderSettings($f, ['social-et-travail'], ['FR'], ['auvergne-rhone-alpes'], [], false, false, 20, []);
});

function redesignRender(bool $welcome = false, bool $reconfirm = false, Frequency $frequency = Frequency::Daily, string $style = 'a'): array
{
    $view = app(EditionViewFactory::class)->make(test()->edition, (test()->settings)($frequency), redesignUrls($welcome, $reconfirm),
        CarbonImmutable::parse('2026-11-25 17:30:00', 'UTC'), ['07:00', '18:30'], $welcome, 'lecteur@example.org', CarbonImmutable::parse('2026-11-12'),
        reconfirmBy: $reconfirm ? CarbonImmutable::parse('2026-12-12') : null);

    return [$view, EditionMail::renderHtml($view, $style), view('mail.edition-text', ['view' => $view])->render()];
}

it('écrit l’objet, le préentête, le titre et le décompte d’après le cadre des écrits', function (): void {
    [$view, $html] = redesignRender();

    expect($view->subject)->not->toContain('articles')
        ->and($view->preheader)->toBe('Social et local : 3 articles')
        ->and($html)->toContain('>Le niveau monte : 3 médias à lire à la source</h1>')
        ->toContain('3 articles</strong> · même règle pour tous')
        ->toContain('Bonjour, au sommaire :')
        ->not->toContain('L’info indépendante sort de son lit.');
});

it('dit « Abonnés » (« Réservé aux abonnés » pour les lecteurs d’écran) et « réglage de ce média », sans élision impossible', function (): void {
    [, $html] = redesignRender();

    expect($html)->toContain('<span aria-hidden="true">Abonnés</span>')->toContain('>Réservé aux abonnés</span>')
        ->toContain('Plus ou moins de ce média')
        ->not->toContain('Plus ou moins de Le Média')
        ->not->toContain('Accès payant');
});

it('n’a ni point médian ni statut de suivi', function (): void {
    [, $html, $text] = redesignRender();

    expect($html.$text)->not->toContain('·e')->not->toContain('Vous suivez ce')
        ->and($html)->toContain('parce que vous l’avez demandée : inscription du 12 novembre 2026, à l’adresse lecteur@example.org.');
});

it('a un seul bouton primaire : « Personnaliser » cède la place à la confirmation', function (bool $welcome, bool $reconfirm, string $primary): void {
    [, $html] = redesignRender($welcome, $reconfirm);

    preg_match_all('/class="btn-primaire"[^>]*>([^<]+)</', $html, $buttons);
    expect($buttons[1])->toBe([$primary]);
})->with([
    'lettre courante' => [false, false, 'Personnaliser ma lettre'],
    'première lettre' => [true, false, 'Confirmer mon inscription'],
    'vous lisez toujours' => [false, true, 'Oui, je lis toujours'],
]);

it('donne l’heure après la date seulement pour deux lettres par jour', function (): void {
    [, $twice] = redesignRender(frequency: Frequency::TwiceDaily);
    [, $daily] = redesignRender();

    expect($twice)->toContain('Mercredi 25 novembre 2026 · 18 h 30')
        ->and($daily)->not->toContain('· 18 h 30');
});

it('charge les polices et le logo depuis l’instance, sans identifiant ni service tiers', function (): void {
    [, $html] = redesignRender();

    preg_match_all('/(?:src|url)\(?=?["\']?(https?:\/\/[^"\')\s]+)/', $html, $resources);
    expect($resources[1])->not->toBeEmpty()
        ->each->toStartWith('https://lacrue.media/')
        ->and($html)->toContain("url('https://lacrue.media/fonts/space-grotesk-700.woff2')")
        ->toContain('src="https://lacrue.media/img/la-crue-logo-inverse.png"')
        ->toContain('alt="La Crue"')
        ->not->toContain('fonts.googleapis');
});

it('déclare le mode sombre et le point de rupture mobile, et met les styles en ligne', function (): void {
    [, $html] = redesignRender();

    expect($html)->toContain('<meta name="color-scheme" content="light dark">')
        ->toContain('@media (prefers-color-scheme: dark)')
        ->toContain('@media only screen and (max-width: 620px)')
        ->toMatch('/class="titre-article"[^>]*style="[^"]*font-size: 20px/')
        ->toContain('width="600"');
});

it('montre les rubriques en piste A (trait) par défaut, B (surligné) sur demande', function (): void {
    [, $a] = redesignRender();
    [, $b] = redesignRender(style: 'b');

    expect($a)->toContain('class="trait"')->not->toContain('class="surligne"')
        ->and($b)->toContain('class="surligne"')->not->toContain('class="trait"')
        ->and($a)->toContain('>Local</p>')->toContain('>Auvergne-Rhône-Alpes</h2>');
});

it('fournit une version texte dans le même ordre, rubriques précédées du trait', function (): void {
    [, , $text] = redesignRender();

    expect($text)->toContain('LA CRUE · Mercredi 25 novembre 2026')
        ->toContain('———— SOCIAL ET TRAVAIL · 2 articles')
        ->toContain('Bonjour, au sommaire : Social et travail (2) et Local : Auvergne-Rhône-Alpes (1).')
        ->toContain('Plus ou moins de ce média : https://lacrue.media/preferences/cle/media/');
});

it('rend le titre de l’article cliquable, vers le média', function (): void {
    [, $html] = redesignRender();

    expect($html)->toMatch('/<h3 class="titre-article"[^>]*><a href="https:\/\/basta\.example\/greve-a-la-papeterie-la-direction-recule[^"]*" class="titre-lien"[^>]*>Grève à la papeterie : la direction recule<\/a><\/h3>/');
});

it('cache le bandeau bêta quand la lettre demande une confirmation', function (bool $welcome, bool $reconfirm, bool $beta): void {
    config(['lacrue.beta_notice' => true]);
    [, $html, $text] = redesignRender($welcome, $reconfirm);

    expect(str_contains($html, 'class="beta px"'))->toBe($beta)
        ->and(str_contains($text, 'change vite.'))->toBe($beta);
})->with([
    'lettre courante' => [false, false, true],
    'première lettre' => [true, false, false],
    'vous lisez toujours' => [false, true, false],
]);

it('s’envoie avec ce gabarit', function (): void {
    [$view] = redesignRender();
    $mail = new EditionMail($view);

    $mail->assertSeeInHtml('Bonjour, au sommaire :', false)
        ->assertSeeInText('———— SOCIAL ET TRAVAIL');
});

it('rend le message de pause refondu', function (): void {
    $mail = new ReconfirmationPauseMail('La Crue', 'https://lacrue.media/reprendre/signe', 'https://lacrue.media/desinscription/signe',
        'https://lacrue.media/preferences/cle', '25 février 2027', 'lecteur@example.org');

    expect($mail->renderHtml())->toContain('Vos lettres sont en pause')
        ->toContain('class="btn-primaire"')
        ->toContain('la-crue-logo-inverse.png')
        ->not->toContain('L’info indépendante sort de son lit.');
});

it('dit qui porte l’instance d’après la configuration', function (): void {
    [, $html, $text] = redesignRender();
    expect($html)->toContain('porté par l’équipe de Badsender, des spécialistes de l’email.')
        ->and($text)->toContain('porté par l’équipe de Badsender, des spécialistes de l’email.');

    config(['lacrue.publisher' => 'l’association Exemple', 'lacrue.publisher_description' => '']);
    [, $html, $text] = redesignRender();
    expect($html)->toContain('porté par l’association Exemple. Pas')->not->toContain('Badsender')
        ->and($text)->toContain('porté par l’association Exemple. Pas');
});

it('donne aux boutons une marge qu’Outlook respecte, sans réduire la zone de clic ailleurs (T45a)', function (bool $welcome, bool $reconfirm): void {
    [, $html] = redesignRender($welcome, $reconfirm);

    preg_match_all('#<td class="btn-(primaire|secondaire|bandeau)-cell" style="([^"]*)">\s*<a [^>]*class="btn-\1"[^>]*style="([^"]*)"#', $html, $buttons, PREG_SET_ORDER);
    $expected = ['primaire' => '16px 24px', 'secondaire' => '10px 18px', 'bandeau' => '10px 16px'];

    expect($buttons)->not->toBeEmpty()
        ->and(substr_count($html, 'class="btn-primaire"') + substr_count($html, 'class="btn-secondaire"') + substr_count($html, 'class="btn-bandeau"'))->toBe(count($buttons));
    foreach ($buttons as [, $variant, $cell, $link]) {
        expect($cell)->toContain('mso-padding-alt: '.$expected[$variant])
            ->and($link)->toContain('padding: '.$expected[$variant]);
    }
})->with([
    'lettre courante' => [false, false],
    'première lettre' => [true, false],
    'vous lisez toujours' => [false, true],
]);

it('reste sous le seuil de Gmail (102 Ko)', function (): void {
    [, $html] = redesignRender(true, true);

    expect(strlen($html))->toBeLessThan(102 * 1024);
});

it('nomme la rubrique locale d’une zone d’un autre pays, et signale ce média local ailleurs (ADR 048)', function (): void {
    $stuut = redesignMedia('stuut', 'Stuut', ['country' => 'BE', 'subdivisions' => ['BE-BRU']]);
    $inLocal = redesignCard(redesignArticle($stuut, 'Le marché du Midi déménage'));
    $inTheme = redesignCard(redesignArticle($stuut, 'Grève des crèches bruxelloises'));
    $edition = new ComposedEdition([
        new Section(Section::THEME, 'social-et-travail', [$inTheme]),
        new Section(Section::REGION, 'BE-BRU', [$inLocal]),
    ], null, null, null);
    $settings = new ReaderSettings(Frequency::Daily, ['social-et-travail'], [], ['BE-BRU'], [], false, false, 20, [], [], false, ['BE-BRU' => ['BE-BRU']]);
    $view = app(EditionViewFactory::class)->make($edition, $settings, redesignUrls(), CarbonImmutable::parse('2026-11-25 17:30:00', 'UTC'), ['07:00']);
    $html = EditionMail::renderHtml($view, 'a');

    expect($view->sections[1]->label)->toBe('Local : Bruxelles-Capitale')
        ->and($view->sections[0]->items[0]->placeLabel)->toBe('Bruxelles-Capitale')
        ->and($view->sections[1]->items[0]->placeLabel)->toBeNull()
        ->and($html)->toContain('>Bruxelles-Capitale</h2>');
});
