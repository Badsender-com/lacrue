<?php

declare(strict_types=1);

use App\Domain\Admin\AdminOperation;
use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryEditor;
use App\Enums\ThemeSource;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools\SetMediaSettingsTool;
use App\Mcp\Tools\SetMediaStatusTool;
use App\Models\AdminChange;
use App\Models\Article;
use App\Models\Media;
use App\Models\ThemeWord;
use App\Models\ThemeWordExclusion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
    $feed = $media->feeds()->create(['url' => 'https://basta.example/feed']);
    $this->article = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => 'a', 'url' => 'https://basta.example/a', 'title' => 'Les semenciers défilent à Rennes', 'first_seen_at' => now()->subDay()]);
});

it('amorce les racines depuis le fichier, et le dictionnaire les lit en base', function (): void {
    $file = json_decode((string) file_get_contents(base_path('data/dictionnaire.json')), true);

    expect(ThemeWord::count())->toBe(array_sum(array_map(fn ($t) => count(array_unique($t['mots'])), $file['themes'])));

    ThemeWord::create(['theme' => 'ecologie-et-climat', 'word' => 'agroforest']);
    app()->forgetInstance(Dictionary::class);
    expect(app(Dictionary::class)->themeWords()['ecologie-et-climat'])->toContain('agroforest');
});

it('essaie un ajout sans rien garder, puis l’applique et reclasse les articles récents', function (): void {
    $editor = app(DictionaryEditor::class);
    $operation = app(AdminOperation::class);

    $try = $operation->run(fn () => $editor->change('ecologie-et-climat', add: ['Semenci']), apply: false);
    expect($try['result']['added'])->toBe(['semenci'])
        ->and($try['result']['articles_changed'])->toBe(1)
        ->and($try['result']['examples'][0]['after'])->toContain('ecologie-et-climat')
        ->and(ThemeWord::where('word', 'semenci')->exists())->toBeFalse()
        ->and($this->article->themes()->where('theme', 'ecologie-et-climat')->exists())->toBeFalse()
        ->and(app(Dictionary::class)->themeWords()['ecologie-et-climat'])->not->toContain('semenci');

    $operation->run(fn () => $editor->change('ecologie-et-climat', add: ['semenci']), apply: true);
    expect($this->article->themes()->where('theme', 'ecologie-et-climat')->where('source', '!=', ThemeSource::MediaDefault->value)->exists())->toBeTrue()
        ->and(AdminChange::where('action', 'dictionary.words')->sole()->subject_label)->toBe('ecologie-et-climat');
});

it('refuse une racine mal formée, déjà dans un autre thème, ou de vider un thème', function (): void {
    $editor = app(DictionaryEditor::class);
    $words = app(Dictionary::class)->themeWords();
    $other = array_key_first(array_diff_key($words, ['ecologie-et-climat' => true]));

    expect(fn () => $editor->change('ecologie-et-climat', add: ['!!']))->toThrow(ValidationException::class)
        ->and(fn () => $editor->change('ecologie-et-climat', add: [$words[$other][0]]))->toThrow(ValidationException::class)
        ->and(fn () => $editor->change('ecologie-et-climat', remove: $words['ecologie-et-climat']))->toThrow(ValidationException::class)
        ->and(fn () => $editor->change('theme-inconnu', add: ['mot']))->toThrow(ValidationException::class);
});

it('publie les mots et l’historique daté, sans le nom de la personne', function (): void {
    $this->actingAs($this->admin)->post('/admin/dictionnaire', ['theme' => 'ecologie-et-climat', 'add' => 'semenci', 'mode' => 'apply'])
        ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, '1 racine(s) ajoutée(s)'));
    auth()->logout();

    $this->get('/la-regle/mots')->assertOk()
        ->assertSee('Écologie et climat')->assertSee('semenci')->assertSee(now((string) config('lacrue.timezone'))->locale('fr')->isoFormat('D MMM YYYY'))
        ->assertDontSee($this->admin->name);
    $this->get('/la-regle')->assertOk()->assertSee('les mots du classement');
});

it('n’enregistre rien quand on essaie depuis l’administration', function (): void {
    $this->actingAs($this->admin)->post('/admin/dictionnaire', ['theme' => 'ecologie-et-climat', 'add' => 'semenci', 'mode' => 'try'])
        ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_starts_with($s, 'Essai'));

    expect(ThemeWord::where('word', 'semenci')->exists())->toBeFalse()->and(AdminChange::count())->toBe(0);
});

it('ne prête pas au changement ce qui vient d’un classement déjà périmé', function (): void {
    // Thème posé par un dictionnaire plus ancien : aucune racine actuelle ne le donne.
    $this->article->themes()->create(['theme' => 'sport-et-grand-air', 'source' => ThemeSource::Keywords->value, 'weight' => 1]);

    $run = app(AdminOperation::class)->run(fn () => app(DictionaryEditor::class)->change('ecologie-et-climat', add: ['semenci']), apply: false);

    expect($run['result']['articles_changed'])->toBe(1)
        ->and($run['result']['examples'][0]['before'])->not->toContain('sport-et-grand-air')
        ->and($run['result']['already_out_of_date'])->toBe(1)
        ->and($run['result']['out_of_date_examples'][0]['before'])->toContain('sport-et-grand-air');
});

it('exclut un mot d’un thème, reclasse, et le publie avec la date (ADR 031)', function (): void {
    $this->article->update(['title' => 'Les livreurs à vélo en grève']);
    $book = Article::create(['media_id' => $this->article->media_id, 'feed_id' => $this->article->feed_id, 'guid' => 'b', 'url' => 'https://basta.example/b', 'title' => 'Un livre sur la Commune', 'first_seen_at' => now()->subDay()]);
    app(ArticleClassifier::class)->classify([$book]); // sans « livreur », il n'est pas relu par le changement
    $editor = app(DictionaryEditor::class);
    $operation = app(AdminOperation::class);

    $try = $operation->run(fn () => $editor->change('culture-et-arts', exclude: ['Livreur']), apply: false);
    expect($try['result']['excluded'])->toBe(['livreur'])
        ->and($try['result']['articles_changed'])->toBe(1)
        ->and($try['result']['examples'][0]['before'])->toContain('culture-et-arts')
        ->and($try['result']['examples'][0]['after'])->not->toContain('culture-et-arts')
        ->and(ThemeWordExclusion::where('word', 'livreur')->count())->toBe(0);

    $this->actingAs($this->admin)->post('/admin/dictionnaire', ['theme' => 'culture-et-arts', 'exclude' => 'livreur', 'mode' => 'apply'])
        ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, '1 mot(s) exclu(s)'));
    expect($this->article->themes()->where('theme', 'culture-et-arts')->exists())->toBeFalse()
        ->and($book->themes()->where('theme', 'culture-et-arts')->exists())->toBeTrue()
        ->and(AdminChange::where('action', 'dictionary.words')->sole()->after['exclusions'])->toBe(['livreur']);

    $this->get('/admin/dictionnaire')->assertOk()->assertSee('name="unexclude[]" value="livreur"', false);
    auth()->logout();
    $this->get('/la-regle/mots')->assertOk()->assertSee('Mots exclus')->assertSee('livreur');

    $editor->change('culture-et-arts', unexclude: ['livreur']);
    expect(ThemeWordExclusion::where('word', 'livreur')->count())->toBe(0)
        ->and($this->article->themes()->where('theme', 'culture-et-arts')->exists())->toBeTrue();
});

it('refuse un mot exclu qu’aucune racine ne reconnaît, une racine, ou plusieurs mots', function (): void {
    $editor = app(DictionaryEditor::class);

    expect(fn () => $editor->change('culture-et-arts', exclude: ['tracteur']))->toThrow(ValidationException::class, 'Aucune racine')
        ->and(fn () => $editor->change('culture-et-arts', exclude: ['livre']))->toThrow(ValidationException::class, 'retirez-la')
        ->and(fn () => $editor->change('culture-et-arts', exclude: ['livreur vélo']))->toThrow(ValidationException::class, 'Un seul mot');
});

it('dit en français ce qui manque', function (): void {
    AdminServer::actingAs($this->admin)->tool(SetMediaStatusTool::class, ['media' => 'basta', 'action' => 'exclude'])
        ->assertHasErrors(['Le champ « raison » est obligatoire quand « action » vaut « écarter ».']);
    AdminServer::actingAs($this->admin)->tool(SetMediaSettingsTool::class, ['media' => 'basta', 'themes' => ['sante', 'economie', 'international']])
        ->assertHasErrors(['Le champ « thèmes » contient au plus 2 éléments.']);
});

it('recalcule le thème suggéré des catégories en attente quand le dictionnaire change', function (): void {
    // Pyrénées Magazine : « transmission » gardait une suggestion que le dictionnaire ne donnait plus.
    $media = Media::where('slug', 'basta')->sole();
    $pending = $media->categoryMappings()->create(['value' => 'Semenciers', 'normalized_value' => 'semenciers', 'theme' => 'feminismes-et-genres', 'status' => 'proposed']);
    $reviewed = $media->categoryMappings()->create(['value' => 'Semences', 'normalized_value' => 'semences', 'theme' => 'culture', 'status' => 'validated']);

    $result = app(DictionaryEditor::class)->change('ecologie-et-climat', add: ['semenci']);

    expect($result['suggestions_changed'])->toBeGreaterThanOrEqual(1)
        ->and($pending->fresh()->theme)->toBe('ecologie-et-climat')
        ->and($reviewed->fresh()->theme)->toBe('culture');
});

it('ne relit que les articles qui contiennent un des mots changés', function (): void {
    $other = Article::create(['media_id' => $this->article->media_id, 'feed_id' => $this->article->feed_id, 'guid' => 'c', 'url' => 'https://basta.example/c', 'title' => 'La réforme des retraites', 'first_seen_at' => now()->subDay()]);

    $result = app(DictionaryEditor::class)->change('ecologie-et-climat', add: ['semenci']);

    expect($result['articles_checked'])->toBe(1)
        ->and($other->themes()->count())->toBe(0); // pas relu
});
