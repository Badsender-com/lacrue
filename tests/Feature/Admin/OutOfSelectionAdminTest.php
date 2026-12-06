<?php

declare(strict_types=1);

use App\Domain\Classification\Normalizer;
use App\Enums\MappingStatus;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(adminUser());
    $this->media = Media::create(['slug' => 'vert', 'name' => 'Vert', 'website_url' => 'https://vert.example/', 'follow_status' => 'included']);
    $this->feed = $this->media->feeds()->create(['url' => 'https://vert.example/feed/']);
    $this->mapping = CategoryMapping::create([
        'media_id' => $this->media->id, 'value' => 'Vert vous parle', 'normalized_value' => (new Normalizer)->normalize('Vert vous parle'),
        'theme' => 'medias-et-numerique', 'status' => MappingStatus::Validated, 'articles_count' => 4,
    ]);
});

describe('Correspondances', function (): void {
    it('retrouve une correspondance déjà validée et la met hors sélection', function (): void {
        $article = Article::create(['media_id' => $this->media->id, 'feed_id' => $this->feed->id, 'guid' => 'a', 'url' => 'https://vert.example/a', 'title' => 'Un titre neutre', 'first_seen_at' => now()]);
        $article->categories()->create(['value' => 'Vert vous parle', 'normalized_value' => 'vert vous parle']);

        $this->get('/admin/correspondances')->assertOk()->assertDontSee('Vert vous parle');
        $this->get('/admin/correspondances?statut=validees')->assertOk()->assertSee('Vert vous parle')->assertSee('Hors sélection');

        $this->post('/admin/correspondances', ['decisions' => [$this->mapping->id => ['action' => 'exclude', 'theme' => '']]])
            ->assertRedirect()->assertSessionHas('status', '0 validées, 0 écartées, 1 hors sélection ; 1 articles reclassés.');

        expect($this->mapping->refresh()->status)->toBe(MappingStatus::Excluded)
            ->and($article->refresh()->in_excluded_category)->toBeTrue();
        $this->get('/admin/correspondances?statut=hors-selection')->assertOk()->assertSee('Vert vous parle');
    });

    it('refuse une action inconnue', function (): void {
        $this->post('/admin/correspondances', ['decisions' => [$this->mapping->id => ['action' => 'supprimer']]])->assertSessionHasErrors();

        expect($this->mapping->refresh()->status)->toBe(MappingStatus::Validated);
    });

    it('montre la catégorie hors sélection sur la fiche publique du média', function (): void {
        $this->mapping->update(['status' => MappingStatus::Excluded, 'theme' => null]);

        $this->get('/medias/vert')->assertOk()->assertSee('Vert vous parle')->assertSee('Hors sélection');
    });
});

describe('Flux', function (): void {
    it('enregistre les chemins exclus d’un flux, et les vide', function (): void {
        $this->post("/admin/flux/{$this->feed->id}", ['url' => $this->feed->url, 'is_active' => '1', 'excluded_paths' => '/en/, /ES/'])
            ->assertRedirect()->assertSessionHasNoErrors();
        expect($this->feed->refresh()->excluded_paths)->toBe(['/en/', '/es/']);

        $this->get('/admin/suivi?statut=tous')->assertOk()->assertSee('value="/en/, /es/"', false);

        $this->post("/admin/flux/{$this->feed->id}", ['url' => $this->feed->url, 'is_active' => '1', 'excluded_paths' => ''])->assertSessionHasNoErrors();
        expect($this->feed->refresh()->excluded_paths)->toBeNull();
    });

    it('refuse une saisie qui n’est pas un début de chemin, sans rien enregistrer', function (): void {
        $this->post("/admin/flux/{$this->feed->id}", ['url' => $this->feed->url, 'excluded_paths' => '.*(en|es).*'])
            ->assertSessionHasErrors('excluded_paths');

        expect($this->feed->refresh()->excluded_paths)->toBeNull();
    });
});

describe('La règle', function (): void {
    it('dit les exclusions faites pour tous, avec les chiffres et la liste tirés du code', function (): void {
        CategoryMapping::create(['media_id' => $this->media->id, 'value' => 'Annonces', 'normalized_value' => 'annonces', 'theme' => null, 'status' => MappingStatus::Excluded, 'articles_count' => 1]);

        $this->get('/la-regle')->assertOk()
            ->assertSee('Nous ne gardons que les articles en français.')
            ->assertSee('Les contenus sponsorisés et les appels aux dons publiés dans les flux n’entrent pas dans la lettre')
            ->assertSee('“publireportage”')
            ->assertSee('1 catégorie à ce jour')
            ->assertSee('“/en/”');
    });

    it('suit la configuration des langues', function (): void {
        config(['lacrue.selection.languages' => ['fr', 'en']]);

        $this->get('/la-regle')->assertOk()->assertSee('Nous ne gardons que les articles en français ou en anglais.');
    });
});
