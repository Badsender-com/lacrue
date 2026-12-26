<?php

declare(strict_types=1);

use App\Domain\Feeds\Diagnostic\QualityScore;
use App\Domain\Feeds\FeedEditor;
use App\Domain\Media\FollowUp;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Enums\PaywallStatus;
use App\Models\Article;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias-sans-flux.csv')]);
    // alpha : flux sain, lu hier ; beta : en sommeil, jamais lu ; gamma : cassé à l'audit
    Media::where('slug', 'alpha')->firstOrFail()->feeds()->update(['last_fetched_at' => now(), 'last_published_at' => now()->subDay()]);
    app(FollowUp::class)->refresh();
});

it('liste les médias par ordre alphabétique, avec leurs étiquettes', function (): void {
    $this->get('/medias')
        ->assertOk()
        ->assertSeeInOrder(['Chercher un média', 'Thèmes', 'National ou local', 'Alpha', 'Écologie et climat', 'Local : Auvergne-Rhône-Alpes', 'Beta', 'Belgique'])
        ->assertSee('Sans les médias réservés aux abonnés')
        ->assertDontSee('à suivre');
});

it('ne liste que les médias repris, sans filtre pour les autres (ADR 051)', function (): void {
    $this->get('/medias')->assertOk()->assertSee('Alpha')->assertDontSee('Climax')->assertDontSee('Gamma')
        ->assertDontSee('“Pas encore repris”')->assertDontSee('name="not_yet"', false);
    $this->get('/medias?not_yet=1')->assertOk()->assertDontSee('Climax');

    // Sa fiche reste lisible par son adresse, pour son diagnostic, mais n'est pas indexée.
    $this->get('/medias/climax')->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    $this->get('/medias/alpha')->assertOk()->assertDontSee('noindex', false);
});

it('filtre par zone dans tous les pays, rangées par pays (ADR 051)', function (): void {
    Media::where('slug', 'beta')->update(['follow_status' => FollowStatus::Included, 'country' => 'BE', 'region' => null, 'subdivisions' => ['BE-BRU']]);

    $page = $this->get('/medias')->assertOk()
        ->assertSeeInOrder(['<optgroup label="Belgique">', 'value="BE-BRU"', '<optgroup label="France">', 'value="auvergne-rhone-alpes"'], false)
        ->assertSee('Local : Bruxelles-Capitale')
        ->getContent();
    expect(hiddenNames($page))->not->toContain('Beta');

    expect(hiddenNames($this->get('/medias?region=BE-BRU')->getContent()))->toContain('Alpha')->not->toContain('Beta')
        ->and(hiddenNames($this->get('/medias?scope=national')->getContent()))->toContain('Beta')
        ->and(hiddenNames($this->get('/medias?scope=local')->getContent()))->not->toContain('Beta');
});

it('filtre côté serveur par nom, thème et portée', function (): void {
    expect(hiddenNames($this->get('/medias?q=alp')->getContent()))->not->toContain('Alpha');
    expect(hiddenNames($this->get('/medias?q=ALPHÀ')->getContent()))->not->toContain('Alpha');
    expect(hiddenNames($this->get('/medias?scope=national')->getContent()))->toContain('Alpha');
    expect(hiddenNames($this->get('/medias?region=auvergne-rhone-alpes')->getContent()))->not->toContain('Alpha');
    $this->get('/medias?q=zzz')->assertOk()->assertSee('Aucun média ne correspond');
});

it('déduit les formats d’un média de ses articles récents et les filtre', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $feed = $alpha->feeds()->firstOrFail();
    foreach (range(1, 4) as $i) {
        Article::create(['media_id' => $alpha->id, 'feed_id' => $feed->id, 'guid' => "a{$i}", 'url' => "https://alpha.example/{$i}", 'title' => "Article {$i}", 'first_seen_at' => now()->subDays($i), 'format' => $i === 1 ? ContentFormat::Podcast : ContentFormat::Article]);
    }

    $this->get('/medias')->assertOk()->assertSee('data-formats="article podcast"', false)->assertSee('Podcast');
    expect(hiddenNames($this->get('/medias?format[]=podcast')->getContent()))->not->toContain('Alpha');
});

it('donne les liens pour suivre chaque média et filtre RSS et Mastodon', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $alpha->update(['newsletter_url' => 'https://alpha.example/lettre', 'mastodon_url' => 'https://piaille.fr/@alpha']);
    $alpha->feeds()->create(['url' => 'https://alpha.example/podcast.xml', 'default_format' => ContentFormat::Podcast, 'is_active' => true, 'interval_minutes' => 60]);
    Media::where('slug', 'gamma')->update(['mastodon_url' => 'javascript:alert(1)']);

    $page = $this->get('/medias')->assertOk()
        ->assertSee('<a class="lc-lien" href="https://alpha.example/">Site</a>', false)
        ->assertSee('https://alpha.example/lettre')
        ->assertSee('Flux RSS')
        ->assertSee('https://alpha.example/podcast.xml')
        ->assertSee('Flux du podcast')
        ->assertSee('https://piaille.fr/@alpha')
        ->assertDontSee('javascript:alert', false)
        ->getContent();
    expect(substr_count($page, 'Flux du podcast'))->toBe(1);

    expect(hiddenNames($this->get('/medias?mastodon=1')->getContent()))->not->toContain('Alpha');
    expect(hiddenNames($this->get('/medias?rss=1')->getContent()))->not->toContain('Alpha');
});

it('ignore les valeurs de filtre inconnues ou mal formées', function (): void {
    $this->get('/medias?theme[]=<script>&format=x&scope[]=1&region=nulle-part&q[]=a')->assertOk()->assertDontSee('<script>&', false);
});

it('ne dépose aucun cookie et ne charge aucune ressource extérieure', function (string $uri): void {
    $response = $this->get($uri)->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and($response->getContent())->not->toContain('fonts.googleapis')
        ->and($response->getContent())->not->toMatch('/<script[^>]+src=/');
})->with(['/', '/medias', '/medias/alpha', '/medias/climax', '/retour']);

it('montre la fiche d’un média repris, son infolettre et son diagnostic', function (): void {
    Media::where('slug', 'alpha')->update(['newsletter_url' => 'https://alpha.example/lettre']);

    $this->get('/medias/alpha')
        ->assertOk()
        ->assertSee('Repris')
        ->assertSee('S’abonner à l’infolettre d’Alpha')
        ->assertSee('https://alpha.example/lettre')
        ->assertSee('Écologie et climat')
        ->assertSee('Vous faites partie d’Alpha ?')
        ->assertSee('Ce que la lettre apporte à Alpha, mois par mois')
        ->assertSee('mailto:contact@lacrue.media', false);
});

it('dit sur sa fiche si les articles sont réservés aux abonnés', function (?PaywallStatus $status, ?string $sentence): void {
    Media::where('slug', 'alpha')->update(['paywall_status' => $status]);

    $response = $this->get('/medias/alpha')->assertOk();
    $sentence === null
        ? $response->assertDontSee('Accès libre à tous les articles')->assertDontSee('Certains articles sont réservés')->assertDontSee('Tous les articles sont réservés')
        : $response->assertSeeInOrder(['Accès', $sentence]);
})->with([
    'libre' => [PaywallStatus::Free, 'Accès libre à tous les articles'],
    'mixte' => [PaywallStatus::Mixed, 'Certains articles sont réservés aux abonnés'],
    'abonnés' => [PaywallStatus::Paid, 'Tous les articles sont réservés aux abonnés'],
    'non renseigné' => [null, null],
]);

it('explique sur sa fiche pourquoi un média sans flux n’est pas repris, avec un conseil', function (): void {
    $this->get('/medias/climax')
        ->assertOk()
        ->assertSee('Pas encore repris')
        ->assertSee('Ce qui bloque')
        ->assertSee('L’activer, l’indiquer dans l’en-tête des pages du site')
        ->assertSee('https://climaxfanzine.fr/newsletter');
});

it('explique sur sa fiche la panne d’un flux cassé', function (): void {
    Media::where('slug', 'gamma')->firstOrFail()->feeds()->update(['consecutive_errors' => 1, 'last_http_status' => 200]);
    Media::where('slug', 'gamma')->firstOrFail()->feeds()->first()->fetches()->create(['fetched_at' => now(), 'http_status' => 200, 'error' => 'Réponse HTML, pas un flux']);

    $this->get('/medias/gamma')->assertOk()->assertSee('renvoie une page web, et non un flux RSS');
});

it('ne publie ni la fiche ni le nom d’un média écarté (ADR 041)', function (): void {
    Media::where('slug', 'chabe')->update(['follow_status' => FollowStatus::Excluded, 'excluded_reason' => 'Boutique en ligne, pas un média d’information.']);

    $this->get('/medias/chabe')->assertNotFound()->assertDontSee('Boutique en ligne');
    $this->get('/medias')->assertDontSee('Chabe!');
    $this->get('/sitemap.xml')->assertDontSee('/medias/chabe');
});

it('ne publie jamais la note de l’équipe ni la date de contact', function (): void {
    Media::where('slug', 'climax')->update(['team_note' => 'Note interne confidentielle', 'last_contacted_at' => '2026-11-20']);

    $this->get('/medias/climax')->assertDontSee('Note interne confidentielle')->assertDontSee('20/11/2026');
});

it('renvoie 404 pour un média inconnu', function (): void {
    $this->get('/medias/inconnu')->assertNotFound();
});

describe('export pour la campagne', function (): void {
    beforeEach(function (): void {});

    it('exporte tous les médias en CSV lisible par un tableur', function (): void {
        Media::where('slug', 'climax')->update(['team_note' => '=HYPERLINK("x")', 'last_contacted_at' => '2026-11-20']);

        $response = $this->actingAs(adminUser())->get('/admin/suivi/export.csv');
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $rows = array_map(fn (string $line): array => str_getcsv($line, ';', '"', ''), array_filter(explode("\n", ltrim($csv, "\u{FEFF}"))));
        $climax = collect($rows)->first(fn (array $r): bool => $r[0] === 'Climax');

        expect(str_starts_with($csv, "\u{FEFF}"))->toBeTrue()
            ->and(count($rows))->toBe(23) // en-tête + 3 + 19
            ->and($climax[2])->toBe('À suivre')
            ->and($climax[4])->toBe('0') // score : pas de flux
            ->and($climax[7])->toEndWith('/medias/climax')
            ->and($climax[9])->toBe('20/11/2026')
            ->and($climax[10])->toBe("'=HYPERLINK(\"x\")");
    });

    it('est réservé à l’administration', function (): void {
        $this->get('/admin/suivi/export.csv')->assertRedirect('/admin/login');
    });
});

it('montre les flux podcast et vidéo d’un média, même sans flux d’articles', function (): void {
    $gamma = Media::where('slug', 'gamma')->firstOrFail();
    $gamma->update(['follow_status' => FollowStatus::Included]);
    $gamma->feeds()->create(['url' => 'https://gamma.example/podcast.xml', 'default_format' => ContentFormat::Podcast, 'is_active' => true, 'interval_minutes' => 60]);
    $gamma->feeds()->create(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCx', 'default_format' => ContentFormat::Video, 'is_active' => true, 'interval_minutes' => 60]);

    $this->get('/medias')->assertOk()
        ->assertSee('<a class="lc-lien" href="https://gamma.example/podcast.xml">Flux du podcast</a>', false)
        ->assertSee('Flux vidéo');
    expect(hiddenNames($this->get('/medias?rss=1')->getContent()))->not->toContain('Gamma');

    $this->get('/medias/gamma')->assertOk()
        ->assertSeeInOrder(['Podcast', 'https://gamma.example/podcast.xml', 'Copier', 'Vidéo · YouTube', 'Copier'])
        ->assertSee('data-copy="https://gamma.example/podcast.xml"', false);
});

it('ne propose pas un flux désactivé à suivre, et le signale à part dans le diagnostic', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $alpha->feeds()->create(['url' => 'https://alpha.example/ancien.xml', 'is_active' => false, 'interval_minutes' => 60]);

    $page = $this->get('/medias/alpha')->assertOk()
        ->assertDontSee('data-copy="https://alpha.example/ancien.xml"', false)
        ->assertSee('Alpha a 2 flux')
        ->assertSee('Ce flux est désactivé : nous ne le lisons plus. Il n’entre pas dans le score.')
        ->getContent();
    expect(substr_count($page, 'href="https://alpha.example/ancien.xml"'))->toBe(0);
});

describe('fiche en deux parties (T33)', function (): void {
    it('présente le média puis diagnostique son flux, avec un score', function (): void {
        Media::where('slug', 'alpha')->update(['description' => 'Média indépendant des vallées alpines.', 'mastodon_url' => 'https://piaille.fr/@alpha', 'newsletter_url' => 'https://alpha.example/lettre']);

        $this->get('/medias/alpha')
            ->assertOk()
            ->assertSeeInOrder(['Alpha', 'Média indépendant des vallées alpines.', 'Sur cette page', 'Alpha en bref', 'Le média', 'Site', 'Pays', 'Thème', 'Ces 30 derniers jours', 'Suivre Alpha', 'Infolettre', 'Réseaux sociaux', 'Mastodon', 'Flux RSS', 'Diagnostic du flux RSS d’Alpha', '/100', 'Comment ce score est calculé'])
            ->assertSee('@alpha@piaille.fr')
            ->assertSee('https://alpha.example/feed');
    });

    it('écrit « Pas de compte connu » quand le média n’a aucun réseau social', function (): void {
        Media::where('slug', 'alpha')->update(['mastodon_url' => null, 'social_links' => null]);

        $this->get('/medias/alpha')->assertOk()->assertSeeInOrder(['Réseaux sociaux', 'Pas de compte connu', 'Flux RSS']);
    });

    it('donne les pages pour soutenir le média, seulement quand elles sont connues', function (): void {
        $this->get('/medias/alpha')->assertOk()->assertDontSee('Faire un don')->assertDontSee('Soutenir Alpha');

        Media::where('slug', 'alpha')->update(['donation_url' => 'https://alpha.example/don', 'subscription_url' => 'https://alpha.example/abonnement']);

        $page = $this->get('/medias/alpha')->assertOk()
            ->assertSeeInOrder(['Suivre Alpha', 'Flux RSS', 'Soutenir Alpha', 'Faire un don à Alpha', 'S’abonner (numérique ou papier)', 'Diagnostic du flux RSS'])
            ->getContent();
        expect($page)->toContain('href="https://alpha.example/don" rel="noopener"')->toContain('href="https://alpha.example/abonnement" rel="noopener"');
    });

    it('liste tous les réseaux sociaux du média, Mastodon d’abord, en simples liens', function (): void {
        Media::where('slug', 'alpha')->firstOrFail()->update([
            'mastodon_url' => 'https://piaille.fr/@alpha',
            'social_links' => ['https://www.youtube.com/@alpha', 'https://bsky.app/profile/alpha.bsky.social'],
        ]);

        $page = $this->get('/medias/alpha')->assertOk()
            ->assertSeeInOrder(['Réseaux sociaux', 'Mastodon', '@alpha@piaille.fr', 'Bluesky', 'bsky.app/profile/alpha.bsky.social', 'YouTube', 'youtube.com/@alpha', 'Flux RSS'])
            ->getContent();
        expect($page)->toContain('href="https://www.youtube.com/@alpha" rel="noopener"')
            ->not->toContain('<iframe')->not->toContain('<script src="https://');
    });

    it('décrit le média en données structurées, avec ses comptes publics', function (): void {
        Media::where('slug', 'alpha')->update(['description' => 'Média des vallées.', 'mastodon_url' => 'https://piaille.fr/@alpha', 'social_links' => ['https://bsky.app/profile/alpha.bsky.social']]);

        $page = (string) $this->get('/medias/alpha')->assertOk()->getContent();
        expect(preg_match('#<script type="application/ld\+json"[^>]*>(.+?)</script>#s', $page, $m))->toBe(1);
        $data = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        expect($data['@type'])->toBe('ProfilePage')
            ->and($data['mainEntity']['@type'])->toBe('NewsMediaOrganization')
            ->and($data['mainEntity']['name'])->toBe('Alpha')
            ->and($data['mainEntity']['description'])->toBe('Média des vallées.')
            ->and($data['mainEntity']['sameAs'])->toBe(['https://piaille.fr/@alpha', 'https://bsky.app/profile/alpha.bsky.social']);
    });

    it('donne 0 et « pas encore repris » à un média sans flux', function (): void {
        $this->get('/medias/climax')->assertOk()->assertSee('0<small>/100</small>', false)->assertSee('Pas de flux connu')->assertSee('Pas encore repris');
    });

    it('publie la grille du score', function (): void {
        $response = $this->get('/medias/alpha')->assertOk();

        foreach (QualityScore::WEIGHTS as $points) {
            $response->assertSee("{$points} points");
        }
        $response->assertSee('limite le score à 39');
    });
});

/** Noms des médias de la liste que la page masque (attribut hidden sur leur ligne). */
function hiddenNames(string $html): array
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
    $names = [];
    foreach ((new DOMXPath($dom))->query('//li[@data-name][@hidden]//a[contains(@class, "name")]') as $link) {
        $names[] = trim($link->textContent);
    }

    return $names;
}

it('montre un flux hors lettres sur la fiche, sans le juger dans le diagnostic', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    app(FeedEditor::class)->add($alpha, 'https://alpha.example/emissions.xml', outsideLetters: true);

    $this->get('/medias/alpha')->assertOk()
        ->assertSeeInOrder(['Flux RSS', 'Podcast', 'https://alpha.example/emissions.xml', 'Diagnostic du flux RSS'])
        // Compté avec les autres, et dit à part (Marsactu : « 3 flux » pour 4 listés).
        ->assertSee('Alpha a 2 flux, dont 1 hors des lettres : il reprend sur une plateforme ce que publie le site, et n’est pas noté.', false)
        ->assertDontSee('meilleur flux');
    $this->get('/medias')->assertOk()->assertSee('Flux du podcast');
});

it('dit sur la fiche qu’un flux n’a rien publié depuis six mois', function (): void {
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $old = app(FeedEditor::class)->add($alpha, 'https://alpha.example/ancien-podcast.xml', outsideLetters: true);
    $old->forceFill(['last_published_at' => now()->subMonths(7)->startOfMonth()->addDays(9)])->save();
    $recent = app(FeedEditor::class)->add($alpha, 'https://alpha.example/podcast.xml', outsideLetters: true);
    $recent->forceFill(['last_published_at' => now()->subMonths(5)])->save();
    $month = now()->subMonths(7)->locale('fr')->isoFormat('MMMM YYYY');

    $this->get('/medias/alpha')->assertOk()
        ->assertSeeInOrder(['https://alpha.example/ancien-podcast.xml', "Inactif, rien de nouveau depuis {$month}", 'https://alpha.example/podcast.xml'])
        ->assertSee('Inactif, rien de nouveau', false);
    expect(substr_count($this->get('/medias/alpha')->getContent(), 'Inactif, rien de nouveau'))->toBe(1);
});
