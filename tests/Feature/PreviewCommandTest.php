<?php

declare(strict_types=1);

use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Edition;
use App\Models\Media;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function previewMedia(string $slug, string $name): Media
{
    $media = Media::create(['slug' => $slug, 'name' => $name, 'website_url' => "https://{$slug}.example/", 'follow_status' => 'included', 'country' => 'FR']);
    $media->feeds()->create(['url' => "https://{$slug}.example/feed"]);

    return $media;
}

function previewArticle(Media $media, string $title, string $theme): Article
{
    $article = Article::create([
        'media_id' => $media->id, 'feed_id' => $media->feeds()->first()->id, 'guid' => uniqid(),
        'url' => "https://{$media->slug}.example/".Str::slug($title), 'title' => $title,
        'excerpt' => 'Un extrait court.', 'published_at' => '2026-11-20 16:00:00', 'first_seen_at' => '2026-11-20 17:00:00',
    ]);
    $article->themes()->create(['theme' => $theme, 'source' => ThemeSource::MediaDefault, 'weight' => 1]);

    return $article;
}

function writeProfiles(array $profiles): string
{
    $path = test()->dir.'-profils.json';
    file_put_contents($path, json_encode($profiles, JSON_UNESCAPED_UNICODE));

    return $path;
}

function previewProfile(string $name, array $overrides = []): array
{
    return $overrides + [
        'nom' => $name, 'rythme' => 'quotidien', 'heures' => ['07:00'], 'themes' => ['sante', 'ecologie-et-climat'],
        'pays' => ['FR'], 'regions' => [], 'formats' => [], 'seulement_enquetes' => false, 'exclure_payants' => false,
        'volume_max' => 20, 'medias_prioritaires' => [], 'medias_exclus' => [],
    ];
}

beforeEach(function (): void {
    $this->dir = sys_get_temp_dir().'/lacrue-previews-'.uniqid();
    $this->basta = previewMedia('basta', 'Basta!');
    $this->reporterre = previewMedia('reporterre', 'Reporterre');
    previewArticle($this->basta, 'Les urgences ferment la nuit', 'sante');
    previewArticle($this->reporterre, 'La sécheresse gagne le Sud', 'ecologie-et-climat');
    previewArticle($this->basta, 'Pesticides : un rapport enterré', 'ecologie-et-climat');
});

afterEach(function (): void {
    File::deleteDirectory($this->dir);
    File::delete($this->dir.'-profils.json');
});

it('compose la lettre d’un profil sans l’envoyer, et écrit le HTML et le texte', function (): void {
    Mail::fake();
    $path = writeProfiles([previewProfile('Deux thèmes')]);

    $this->artisan('lacrue:preview', ['cible' => $path, '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])
        ->expectsOutputToContain('Deux thèmes')
        ->expectsOutputToContain(': 3 articles')
        ->assertSuccessful();

    $files = File::files($this->dir);
    $html = collect($files)->first(fn ($f) => $f->getExtension() === 'html');
    $text = collect($files)->first(fn ($f) => $f->getExtension() === 'txt');

    expect($files)->toHaveCount(2)
        ->and($html->getFilename())->toBe('deux-themes-2026-11-21-0700.html')
        ->and($html->getContents())->toContain('<html')->toContain('Basta!')->toContain('Reporterre')
        ->and($text->getContents())->toContain('Lire sur');
    Mail::assertNothingSent();
});

it('affiche le nombre d’articles par rubrique et par média', function (): void {
    $path = writeProfiles([previewProfile('Deux thèmes')]);

    $this->artisan('lacrue:preview', ['cible' => $path, '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])
        ->expectsTable(['Rubrique', 'Articles'], [['Santé', 1], ['Écologie et climat', 2]])
        ->expectsTable(['Média', 'Articles'], [['Basta!', 2], ['Reporterre', 1]])
        ->assertSuccessful();
});

it('ne laisse aucune trace en base : ni édition, ni rotation des médias, ni articles déjà parus', function (): void {
    $path = writeProfiles([previewProfile('Deux thèmes')]);
    $tables = ['editions', 'edition_items', 'media_exposures', 'article_exposures', 'links'];
    $before = collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();

    $this->artisan('lacrue:preview', ['cible' => $path, '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])->assertSuccessful();

    expect(collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all())->toBe($before);
});

it('compose chaque profil d’un fichier, ou seulement celui demandé', function (): void {
    $path = writeProfiles([previewProfile('Santé seule', ['themes' => ['sante']]), previewProfile('Écologie seule', ['themes' => ['ecologie-et-climat']])]);

    $this->artisan('lacrue:preview', ['cible' => $path, '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])->assertSuccessful();
    expect(File::files($this->dir))->toHaveCount(4);

    File::deleteDirectory($this->dir);
    $this->artisan('lacrue:preview', ['cible' => $path, '--profil' => 'Écologie seule', '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])
        ->expectsOutputToContain(': 2 articles')
        ->assertSuccessful();
    expect(File::files($this->dir))->toHaveCount(2);
});

it('compose la lettre d’un abonné d’après ses préférences, sans son adresse dans le nom du fichier', function (): void {
    $subscriber = Subscriber::create(['email' => 'lectrice@example.org', 'status' => SubscriberStatus::Active, 'subscribed_at' => '2026-11-01', 'preferences_key' => str_repeat('a', 32)]);
    $subscriber->preferences()->create([
        'frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['ecologie-et-climat'], 'countries' => [],
        'regions' => [], 'formats' => [], 'investigations_only' => false, 'exclude_paywalled' => false, 'max_items' => 20,
    ]);
    $subscriber->mediaChoices()->create(['media_id' => $this->basta->id, 'mode' => SubscriberMediaMode::Excluded]);

    $this->artisan('lacrue:preview', ['cible' => 'lectrice@example.org', '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])
        ->expectsOutputToContain(': 1 article')
        ->assertSuccessful();

    $names = collect(File::files($this->dir))->map->getFilename()->sort()->values()->all();
    expect($names)->toBe(["abonne-{$subscriber->id}-2026-11-21-0700.html", "abonne-{$subscriber->id}-2026-11-21-0700.txt"]);
});

it('refuse une adresse inconnue ou un fichier introuvable', function (): void {
    $this->artisan('lacrue:preview', ['cible' => 'personne@example.org', '--dossier' => $this->dir])
        ->expectsOutputToContain('Aucun abonné')
        ->assertFailed();
    $this->artisan('lacrue:preview', ['cible' => 'absent.json', '--dossier' => $this->dir])
        ->expectsOutputToContain('Fichier introuvable')
        ->assertFailed();
});

it('dit qu’une lettre serait vide et n’écrit rien', function (): void {
    $path = writeProfiles([previewProfile('Rien', ['themes' => ['sante'], 'medias_exclus' => ['basta']])]);

    $this->artisan('lacrue:preview', ['cible' => $path, '--date' => '2026-11-21 07:00', '--dossier' => $this->dir])
        ->expectsOutputToContain('aucun article')
        ->assertSuccessful();

    expect(File::isDirectory($this->dir) ? File::files($this->dir) : [])->toBe([]);
});

it('prend l’heure de Paris par défaut pour la date de l’édition', function (): void {
    CarbonImmutable::setTestNow('2026-11-21 06:00:00'); // UTC, soit 7 h à Paris
    $path = writeProfiles([previewProfile('Deux thèmes')]);

    $this->artisan('lacrue:preview', ['cible' => $path, '--dossier' => $this->dir])->assertSuccessful();

    expect(File::exists($this->dir.'/deux-themes-2026-11-21-0700.html'))->toBeTrue();
    CarbonImmutable::setTestNow();
});

it('envoie une lettre de test sur demande, marquée « [Test] », sans rien enregistrer', function (): void {
    Mail::fake();
    $path = writeProfiles([previewProfile('Deux thèmes')]);

    $this->artisan('lacrue:preview', ['cible' => $path, '--date' => '2026-11-21 07:00', '--dossier' => $this->dir, '--envoyer' => 'equipe@exemple.fr'])
        ->expectsOutputToContain('Lettre de test envoyée')
        ->assertSuccessful();

    Mail::assertSent(EditionMail::class, fn ($m): bool => $m->hasTo('equipe@exemple.fr')
        && str_starts_with($m->edition->subject, '[Test] ')
        && str_contains(EditionMail::renderHtml($m->edition), 'mailto:?subject='));
    expect(Edition::count())->toBe(0);
});

it('refuse une adresse d’envoi invalide', function (): void {
    $this->artisan('lacrue:preview', ['cible' => writeProfiles([previewProfile('X')]), '--envoyer' => 'pas-une-adresse'])
        ->expectsOutputToContain('Adresse d’envoi invalide')
        ->assertFailed();
});
