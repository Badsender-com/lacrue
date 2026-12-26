<?php

declare(strict_types=1);

use App\Domain\Media\DirectoryQuestions;
use App\Domain\Media\FollowUp;
use App\Enums\FollowStatus;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// T44 : référencement de l'annuaire des médias (SEO et GEO).

beforeEach(function (): void {
    config(['app.url' => 'https://lacrue.media']);
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias-sans-flux.csv')]);
    Media::where('slug', 'alpha')->firstOrFail()->feeds()->update(['last_fetched_at' => now(), 'last_published_at' => now()->subDay()]);
    app(FollowUp::class)->refresh();
});

function seoJsonLd(string $html): array
{
    expect(preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $m))->toBe(1);

    return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
}

function seoIncluded(): int
{
    return Media::where('follow_status', FollowStatus::Included)->count();
}

it('a un titre, une description et un h1 sur l’annuaire des médias indépendants', function (): void {
    $n = seoIncluded();

    $this->get('/medias')->assertOk()
        ->assertSee('<title>Annuaire des médias indépendants et alternatifs · La Crue</title>', false)
        ->assertSee('<meta name="description" content="Liste de '.$n.' médias indépendants et alternatifs francophones : presse locale, enquête, écologie, social. Pour chacun, sa fiche, son infolettre et son flux RSS.">', false)
        ->assertSee('<h1>Annuaire des médias indépendants</h1>', false)
        ->assertSee('Les '.$n.' médias indépendants que La Crue lit chaque jour');
});

it('garde une seule adresse canonique, quels que soient les filtres', function (string $query): void {
    $this->get('/medias'.$query)->assertOk()
        ->assertSee('<link rel="canonical" href="https://lacrue.media/medias">', false)
        ->assertSee('<meta property="og:url" content="https://lacrue.media/medias">', false)
        ->assertSee('<meta property="og:title" content="Annuaire des médias indépendants et alternatifs">', false);
})->with(['', '?q=alp', '?theme[]=ecologie-et-climat&not_yet=1', '?region=auvergne-rhone-alpes']);

it('ne prend pas l’adresse canonique dans l’en-tête Host de la requête', function (): void {
    $this->get('http://pirate.example/medias')->assertSee('<link rel="canonical" href="https://lacrue.media/medias">', false);
});

it('affiche les questions fréquentes, avec la définition de Basta citée et liée', function (): void {
    $html = $this->get('/medias')->assertOk()
        ->assertSeeInOrder(['Questions fréquentes', 'Qu’est-ce qu’un média indépendant ?', 'Pourquoi des médias tenus par des bénévoles ?', 'Comment un média entre-t-il dans la liste ?', 'Comment proposer un média ?'])
        ->getContent();

    expect($html)->toContain('<a href="https://portail.basta.media/a-propos#Comment-savoir-qu-un-media-est-independant">Portail des médias indépendants</a>')
        ->toContain('« ne peut avoir d’intérêt économique majeur dans un autre secteur que la presse »')
        ->toContain('« tire l’essentiel de ses revenus de son audience »')
        ->toContain('« garantir l’indépendance de sa rédaction vis-à-vis de pressions extérieures »')
        ->toContain('<a href="mailto:contact@lacrue.media">contact@lacrue.media</a>')
        ->not->toContain('gauche');
});

it('déclare la liste des médias repris et les questions en données structurées', function (): void {
    $data = seoJsonLd($this->get('/medias?q=zzz')->getContent());
    [$page, $faq] = $data['@graph'];

    expect($data['@context'])->toBe('https://schema.org')
        ->and($page['@type'])->toBe('CollectionPage')
        ->and($page['url'])->toBe('https://lacrue.media/medias')
        ->and($page['mainEntity']['numberOfItems'])->toBe(seoIncluded())
        ->and($page['mainEntity']['itemListElement'])->toHaveCount(seoIncluded())
        ->and($page['mainEntity']['itemListElement'][0])->toMatchArray(['@type' => 'ListItem', 'position' => 1, 'url' => 'https://lacrue.media/medias/alpha'])
        ->and($page['mainEntity']['itemListElement'][0]['item'])->toMatchArray(['@type' => 'NewsMediaOrganization', 'name' => 'Alpha'])
        ->and($faq['@type'])->toBe('FAQPage')
        ->and(array_column($faq['mainEntity'], 'name'))->toBe(array_column(DirectoryQuestions::all(), 'question'))
        ->and($faq['mainEntity'][0]['acceptedAnswer']['text'])->toContain('tire l’essentiel de ses revenus de son audience');
    // Les médias pas encore repris restent dans la page, pas dans la liste déclarée.
    expect(collect($page['mainEntity']['itemListElement'])->pluck('item.name'))->not->toContain('Climax');
});

it('échappe un nom de média qui tenterait de fermer la balise des données structurées', function (): void {
    Media::where('slug', 'alpha')->update(['name' => 'Alpha</script><script>alert(1)</script>']);

    $html = $this->get('/medias')->assertOk()->getContent();

    expect($html)->not->toContain('</script><script>alert(1)')
        ->and(seoJsonLd($html)['@graph'][0]['mainEntity']['itemListElement'][0]['item']['name'])->toBe('Alpha</script><script>alert(1)</script>');
});

it('donne une adresse canonique aux autres pages publiques indexables', function (string $path, string $canonical): void {
    $this->get($path)->assertOk()->assertSee('<link rel="canonical" href="'.$canonical.'">', false);
})->with([
    ['/', 'https://lacrue.media/'],
    ['/la-regle', 'https://lacrue.media/la-regle'],
    ['/la-regle/mots', 'https://lacrue.media/la-regle/mots'],
    ['/confidentialite', 'https://lacrue.media/confidentialite'],
    ['/medias/alpha', 'https://lacrue.media/medias/alpha'],
]);

it('n’en donne pas aux pages d’erreur', function (): void {
    $this->get('/medias/inconnu')->assertNotFound()->assertDontSee('rel="canonical"', false);
});

it('publie un plan du site avec les pages publiques et les fiches des médias repris, sans adresse personnelle', function (): void {
    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = simplexml_load_string($response->getContent());
    $locs = [];
    foreach ($xml->url as $url) {
        $locs[] = (string) $url->loc;
    }

    expect($locs)->toContain('https://lacrue.media/', 'https://lacrue.media/medias', 'https://lacrue.media/la-regle', 'https://lacrue.media/la-regle/mots', 'https://lacrue.media/confidentialite', 'https://lacrue.media/medias/alpha')
        ->not->toContain('https://lacrue.media/medias/climax') // pas encore repris : fiche non indexée (ADR 051)
        ->and(count($locs))->toBe(5 + Media::where('follow_status', FollowStatus::Included)->count())
        ->and(implode(' ', $locs))->not->toContain('preferences')->not->toContain('desinscription')->not->toContain('admin');
});

it('sert un robots.txt qui annonce le plan du site et écarte l’administration', function (): void {
    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee("User-agent: *\nDisallow: /admin\nDisallow: /mcp\n\nSitemap: https://lacrue.media/sitemap.xml", false);
    expect(file_exists(public_path('robots.txt')))->toBeFalse();
});

it('ne dépose aucun cookie sur l’annuaire, le plan du site et robots.txt', function (string $path): void {
    expect($this->get($path)->headers->getCookies())->toBe([]);
})->with(['/medias', '/sitemap.xml', '/robots.txt']);
