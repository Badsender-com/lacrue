<?php

declare(strict_types=1);

use App\Domain\Images\ImageUrls;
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
use App\Models\DomainCheck;
use App\Models\ImageCopy;
use App\Models\Media;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function mailMedia(string $slug, string $name, array $attributes = []): Media
{
    $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/"] + $attributes);
    $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);

    return $media;
}

function mailArticle(Media $media, string $title, array $attributes = []): Article
{
    return Article::create($attributes + [
        'media_id' => $media->id, 'feed_id' => $media->feeds()->first()->id, 'guid' => uniqid(),
        'url' => "https://{$media->slug}.example/".Str::slug($title), 'title' => $title,
        'excerpt' => 'Un extrait court du chapô, coupé à la fin d’un mot…', 'first_seen_at' => '2026-11-21 06:00:00',
        'published_at' => '2026-11-20 16:00:00',
    ]);
}

function cardOf(Article $article, bool $image = false): ArticleCard
{
    return new ArticleCard($article->id, $article->media_id, 'FR', [], [], $article->format ?? ContentFormat::Article, Paywalled::No, false, $image, new DateTimeImmutable('2026-11-21 06:00'));
}

function urls(bool $welcome = false): EditionUrls
{
    return new EditionUrls('https://lacrue.media/preferences/cle', 'https://lacrue.media/preferences/cle#pause', 'https://lacrue.media/desinscription/signe',
        'https://lacrue.media/medias', 'https://lacrue.media/la-regle', null,
        $welcome ? 'https://lacrue.media/confirmer/signe' : null, $welcome ? 'https://lacrue.media/je-n-ai-rien-demande/signe' : null);
}

beforeEach(function (): void {
    $this->basta = mailMedia('basta', 'Basta!', ['newsletter_url' => 'https://basta.example/lettre', 'has_newsletter' => true]);
    $this->postillon = mailMedia('postillon', 'Le Postillon');
    $this->mediapart = mailMedia('mediapart', 'Mediapart', ['has_newsletter' => true]);
    $this->lead = mailArticle($this->basta, 'Grève à la papeterie : la direction recule', ['image_url' => 'https://basta.example/img/greve.jpg']);
    $this->local = mailArticle($this->postillon, 'Le téléphérique de Grenoble, dix ans après');
    $this->paid = mailArticle($this->mediapart, 'Enquête sur les marchés publics', ['paywalled' => Paywalled::Yes, 'is_investigation' => true]);
    $this->podcast = mailArticle($this->basta, 'Podcast : la voix des saisonniers', ['format' => ContentFormat::Podcast]);

    $leadCard = cardOf($this->lead, true);
    $this->edition = new ComposedEdition([
        new Section(Section::THEME, 'social-et-travail', [$leadCard, cardOf($this->paid), cardOf($this->podcast)]),
        new Section(Section::REGION, 'auvergne-rhone-alpes', [cardOf($this->local)]),
    ], $leadCard, $this->mediapart->id, 'Trois nouveaux médias rejoignent la liste.');
    $this->settings = new ReaderSettings(Frequency::Daily, ['social-et-travail'], ['FR'], ['auvergne-rhone-alpes'], [], false, false, 20, [$this->basta->id]);
});

function render(bool $welcome = false): array
{
    $view = app(EditionViewFactory::class)->make(test()->edition, test()->settings, urls($welcome), CarbonImmutable::parse('2026-11-21 06:00:00', 'UTC'), ['07:00'], $welcome, 'lecteur@example.org', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-22 06:00:00', 'UTC'));
    $mail = new EditionMail($view);

    return [$view, EditionMail::renderHtml($view), view('mail.edition-text', ['view' => $view])->render(), $mail];
}

it('construit l’objet et le texte d’aperçu', function (): void {
    [$view, $html] = render();

    expect($view->subject)->toContain('Basta!')->toContain('Mediapart')->toContain(' et ')->not->toContain('articles')
        ->and($view->preheader)->toBe('Social et local : 4 articles')
        ->and($html)->toContain('>Le niveau monte : 3 médias à lire à la source</h1>');
});

it('tire les médias de l’objet d’après l’édition, jamais d’après le lecteur', function (): void {
    $make = fn (string $at, string $recipient): string => app(EditionViewFactory::class)
        ->make(test()->edition, test()->settings, urls(false), CarbonImmutable::parse($at, 'UTC'), ['07:00'], false, $recipient)->subject;

    expect($make('2026-11-21 06:00:00', 'a@example.org'))->toBe($make('2026-11-21 06:00:00', 'b@example.org'));
});

it('signale la région d’un média local rangé hors de la rubrique de sa région', function (): void {
    $this->postillon->update(['region' => 'auvergne-rhone-alpes']);
    $strike = mailArticle($this->postillon, 'Grève des agents du téléphérique');
    $leadCard = cardOf($this->lead, true);
    test()->edition = new ComposedEdition([
        new Section(Section::THEME, 'social-et-travail', [$leadCard, cardOf($strike)]),
        new Section(Section::REGION, 'auvergne-rhone-alpes', [cardOf($this->local)]),
    ], $leadCard, null, null);

    [$view, $html, $text] = render();
    [$theme, $region] = $view->sections;

    expect($theme->items[1]->placeLabel)->toBe('Auvergne-Rhône-Alpes')
        ->and($theme->items[0]->placeLabel)->toBeNull()
        ->and($region->items[0]->placeLabel)->toBeNull()
        ->and($html)->toMatch('#Le Postillon · Article · ven\. 20 nov\.(&nbsp;|\x{00A0}) <span class="etiquette" title="Média local, Auvergne-Rhône-Alpes"[^>]*><span aria-hidden="true">Local</span><span style="[^"]*mso-hide:\s*all[^"]*">Média local, Auvergne-Rhône-Alpes</span></span>#u')
        ->and(substr_count($html, '>Média local, Auvergne-Rhône-Alpes<'))->toBe(1)
        ->and($text)->toContain('Le Postillon · Article · ven. 20 nov. · Média local, Auvergne-Rhône-Alpes');
});

it('montre titre, extrait, média, format, date et liens de chaque article, jamais plus', function (): void {
    [, $html] = render();

    expect($html)->toContain('Grève à la papeterie : la direction recule')
        ->toContain('Un extrait court du chapô')
        ->toContain('Basta! · Article · ven. 20 nov.')
        ->toContain('Lire sur Basta!')
        ->toContain('Écouter sur Basta!')
        ->toContain('https://basta.example/greve-a-la-papeterie-la-direction-recule?utm_source=lacrue&amp;utm_medium=email&amp;utm_content=article')
        ->toContain('https://basta.example/lettre?utm_source=lacrue')
        ->toContain('Mediapart · Enquête')
        ->toContain('<span aria-hidden="true">Abonnés</span>')
        ->toContain('>Réservé aux abonnés</span>');
});

it('propose le flux RSS d’un média sans infolettre', function (): void {
    [, $html] = render();

    expect($html)->toContain('Pas d’infolettre : <a href="https://postillon.example/feed"');
});

it('propose le flux des articles, jamais la chaîne vidéo, le podcast ni un flux arrêté (Le Courrier)', function (): void {
    // La chaîne YouTube a été ajoutée avant le flux d'articles : elle ne doit pas passer devant.
    // (Le flux existant devient la chaîne : l'effacer emporterait l'article.)
    $this->postillon->feeds()->update(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123', 'default_format' => ContentFormat::Video->value]);
    $this->postillon->feeds()->create(['url' => 'https://postillon.example/podcast', 'default_format' => ContentFormat::Podcast]);
    $this->postillon->feeds()->create(['url' => 'https://postillon.example/ancien', 'is_active' => false]);
    $this->postillon->feeds()->create(['url' => 'https://postillon.example/articles']);

    [, $html] = render();

    expect($html)->toContain('Pas d’infolettre : <a href="https://postillon.example/articles"')
        ->not->toContain('youtube.com/feeds');
});

it('ne propose aucun flux quand le média n’a qu’une chaîne vidéo', function (): void {
    $this->postillon->feeds()->update(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC123', 'default_format' => ContentFormat::Video->value]);

    [, $html] = render();

    expect($html)->not->toContain('Pas d’infolettre')->not->toContain('youtube.com/feeds');
});

it('ne propose ni l’infolettre ni le flux d’un domaine inscrit sur une liste de spam (T37)', function (): void {
    $this->basta->update(['newsletter_url' => 'https://lettres.basta.example/inscription']);
    DomainCheck::create(['domain' => 'lettres.basta.example', 'listed_on' => ['spamhaus-dbl'], 'seen_at' => now()]);
    DomainCheck::create(['domain' => 'postillon.example', 'listed_on' => ['surbl'], 'seen_at' => now()]);

    [, $html] = render();

    expect($html)->not->toContain('lettres.basta.example')->not->toContain('postillon.example/feed')
        ->not->toContain('Pas d’infolettre : <a href="https://postillon.example');
});

it('a une rubrique locale, le sommaire, les réglages et le lien de personnalisation', function (): void {
    [, $html] = render();

    expect($html)->toContain('Local : Auvergne-Rhône-Alpes')
        ->toContain('href="#rubrique-social-et-travail"')
        ->toContain('Votre lettre : chaque jour à 7 h, en France, avec Basta! en priorité.')
        ->toContain('https://lacrue.media/preferences/cle')
        ->and(app(EditionViewFactory::class)->make(test()->edition, test()->settings, urls(), CarbonImmutable::now(), ['07:00', '18:30'])->settingsLine)
        ->toStartWith('Votre lettre : chaque jour à 7 h et 18 h 30');
});

it('affiche une seule image d’article, la copie de l’image de tête servie par l’instance, et aucun pixel de suivi', function (): void {
    config(['app.url' => 'https://lacrue.media']);
    $jpeg = (string) file_get_contents(base_path('tests/Fixtures/images/petite-exif.jpg'));
    ImageCopy::create(['hash' => ImageUrls::hash('https://basta.example/img/greve.jpg'), 'source_url' => 'https://basta.example/img/greve.jpg',
        'mime_type' => 'image/jpeg', 'width' => 400, 'height' => 225, 'size' => strlen($jpeg), 'content' => base64_encode($jpeg)]);
    [, $html] = render();

    preg_match_all('/<img\b(?![^>]*la-crue-logo)[^>]*>/', $html, $images);
    expect($images[0])->toHaveCount(1)
        ->and($images[0][0])->toContain('src="https://lacrue.media/i/'.ImageUrls::hash('https://basta.example/img/greve.jpg').'.jpg"')
        ->and($images[0][0])->not->toContain('basta.example')
        ->and($images[0][0])->toContain('alt=""');
});

it('n’affiche pas d’image de tête sans copie, jamais l’adresse du média', function (): void {
    [, $html] = render();

    expect($html)->not->toMatch('/<img\b(?![^>]*la-crue-logo)/')->not->toContain('img/greve.jpg');
});

it('met les styles en ligne, garde le point de rupture mobile et reste sur 600 px', function (): void {
    [, $html] = render();

    expect($html)->toContain('width="600"')
        ->toContain('@media only screen and (max-width: 620px)')
        ->toMatch('/class="titre-article"[^>]*style="[^"]*font-size: 20px/')
        ->toMatch('/class="text"[^>]*style="[^"]*font-size: 16px/');
});

it('n’utilise pas de noir pur (le fond blanc du design system est un point ouvert avec l’intégrateur)', function (): void {
    [, $html] = render();

    expect(strtolower($html))->not->toContain('#000000')->not->toContain('#000;');
});

it('a le média à découvrir, le mot de La Crue et un pied complet', function (): void {
    [, $html] = render();

    expect($html)->toContain('Découvrir un média')
        ->toContain('Mediapart</h2>')
        ->toContain('Trois nouveaux médias rejoignent la liste.')
        ->toContain('Modifier mes préférences')
        ->toContain('Faire une pause')
        ->toContain('https://lacrue.media/desinscription/signe')
        ->toContain('à l’adresse lecteur@example.org')
        ->toContain('Pas de publicité, pas de suivi d’ouverture.')
        ->toContain('Cette sélection expire le dimanche 22 novembre 2026.');
});

it('ajoute, dans la lettre de bienvenue, le bloc de confirmation et le lien « je n’ai rien demandé »', function (): void {
    [, $html, $text] = render(welcome: true);
    [, $normal] = render();

    expect($html)->toContain('Confirmer mon inscription')
        ->toContain('https://lacrue.media/confirmer/signe')
        ->toContain('Je n’ai rien demandé : me désinscrire')
        ->toContain('https://lacrue.media/je-n-ai-rien-demande/signe')
        ->and($text)->toContain('Confirmer mon inscription : https://lacrue.media/confirmer/signe')
        ->and($normal)->not->toContain('Confirmer mon inscription');
});

it('fournit une version texte avec tous les liens', function (): void {
    [, , $text] = render();

    expect($text)->toContain('———— SOCIAL ET TRAVAIL')
        ->toContain('Lire sur Basta! : https://basta.example/greve-a-la-papeterie-la-direction-recule?utm_source=lacrue')
        ->toContain('Me désinscrire : https://lacrue.media/desinscription/signe')
        ->toContain('utm_source=lacrue&utm_medium=email') // pas d’entités HTML dans la version texte
        ->not->toContain('&amp;')
        ->not->toContain('<');
});

it('s’envoie avec l’objet et les deux versions', function (): void {
    [$view, , , $mail] = render();

    $mail->assertHasSubject($view->subject);
    $mail->assertSeeInHtml('Grève à la papeterie', false);
    $mail->assertSeeInText('Grève à la papeterie');
});

it('présente le média à découvrir avec sa description quand elle existe', function (): void {
    Media::where('slug', 'mediapart')->update(['description' => 'Journal d’enquête indépendant, financé par ses abonnés.']);

    [, $html, $text] = render();

    expect($html)->toContain('Journal d’enquête indépendant, financé par ses abonnés.')
        ->and($text)->toContain('Journal d’enquête indépendant, financé par ses abonnés.');
});

describe('bandeau « La Crue change vite » (T43)', function (): void {
    it('ouvre la lettre, en HTML comme en texte, avant tout le reste', function (): void {
        [, $html, $text] = render();

        expect($html)->toContain('La Crue change vite.')
            ->toContain('des bugs peuvent apparaître')
            ->toContain('href="mailto:contact@lacrue.media?subject=Un%20probl%C3%A8me%20sur%20La%20Crue"')
            ->and(strpos($html, 'La Crue change vite.'))->toBeLessThan(strpos($html, 'la-crue-logo'))
            ->and($text)->toContain('La Crue change vite. Nous ajoutons souvent de nouvelles fonctions, et des bugs peuvent apparaître. Vous voyez un problème ? Écrivez-nous à contact@lacrue.media.');
    });

    it('s’efface dans la lettre de bienvenue, qui demande déjà une action', function (): void {
        [, $html, $text] = render(true);

        expect($html)->not->toContain('change vite')->and($text)->not->toContain('change vite');
    });

    it('a des styles en ligne : fond latérite, texte nuit', function (): void {
        [, $html] = render();

        expect($html)->toMatch('/class="beta px"[^>]*background-color: #E0703F/')
            ->toMatch('/class="beta-text"[^>]*color: #241B3B/');
    });

    it('ne porte rien qui identifie le lecteur', function (): void {
        [, $html] = render();
        preg_match('/href="(mailto:[^"]+)"/', $html, $m);

        expect($m[1])->not->toContain('lecteur')->not->toContain('cle')->not->toContain('signe');
    });

    it('disparaît quand l’instance le coupe', function (): void {
        config(['lacrue.beta_notice' => false]);
        [, $html, $text] = render(true);

        expect($html)->not->toContain('change vite')->not->toContain('class="beta')
            ->and($text)->not->toContain('change vite');
    });

    it('suit le nom et l’adresse de contact de l’instance', function (): void {
        config(['lacrue.instance_name' => 'Le Ruisseau', 'lacrue.contact_email' => 'bonjour@ruisseau.test']);
        [, $html] = render();

        expect($html)->toContain('Le Ruisseau change vite.')
            ->toContain('mailto:bonjour@ruisseau.test?subject=Un%20probl%C3%A8me%20sur%20Le%20Ruisseau');
    });

    it('ouvre aussi le message de pause, en HTML et en texte', function (): void {
        $mail = new ReconfirmationPauseMail('La Crue', 'https://lacrue.media/je-lis-toujours/1', 'https://lacrue.media/desinscription/x', 'https://lacrue.media/preferences/x', '22 août 2027', 'lectrice@exemple.fr');
        $html = $mail->renderHtml();
        $text = view('mail.reconfirmation-pause-text', $mail->templateData())->render();

        expect($html)->toContain('La Crue change vite.')
            ->and(strpos($html, 'change vite'))->toBeLessThan(strpos($html, 'Vos lettres sont en pause'))
            ->and($text)->toContain('Écrivez-nous à contact@lacrue.media.');

        config(['lacrue.beta_notice' => false]);
        expect($mail->renderHtml())->not->toContain('change vite');
    });
});

it('dit sur quelle plateforme mène le lien quand ce n’est pas le site du média', function (): void {
    $video = mailArticle($this->basta, 'Vidéo : la grève racontée par ses grévistes', ['format' => ContentFormat::Video, 'url' => 'https://www.youtube.com/watch?v=abc']);
    $leadCard = cardOf($this->lead, true);
    test()->edition = new ComposedEdition([new Section(Section::THEME, 'social-et-travail', [$leadCard, cardOf($video)])], $leadCard, null, null);

    [, $html, $text] = render();

    expect($html)->toContain('Regarder sur YouTube')->toContain('Lire sur Basta!')
        ->and($text)->toContain('Basta! · Vidéo')->toContain('Regarder sur YouTube');
});
