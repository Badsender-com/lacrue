<?php

declare(strict_types=1);

use App\Domain\Classification\Dictionary;
use App\Domain\Selection\DiversityPicker;
use App\Enums\MappingStatus;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    foreach (range(1, 3) as $i) {
        Media::create(['slug' => "m{$i}", 'name' => "Média {$i}", 'website_url' => "https://m{$i}.example/", 'follow_status' => 'included']);
    }
    Media::create(['slug' => 'suivre', 'name' => 'À suivre', 'website_url' => 'https://s.example/', 'follow_status' => 'to_follow']);
    $media = Media::first();
    CategoryMapping::create(['media_id' => $media->id, 'value' => 'climat', 'normalized_value' => 'climat', 'theme' => 'ecologie-et-climat', 'status' => MappingStatus::Validated]);
});

it('explique toute la chaîne, de la collecte à la mesure, sans session ni cookie', function (): void {
    $response = $this->get('/la-regle');

    $response->assertOk()->assertSeeInOrder([
        'Comment les articles sont choisis',
        'D’où viennent les médias', 'Comment les flux sont lus', 'Comment un article est rangé',
        'Comment une lettre est composée', 'Ce que nous ne faisons jamais', 'Ce qui est mesuré',
    ]);
    expect($response->headers->getCookies())->toBe([]);
});

it('affiche les chiffres du code, de la configuration et de la base, pas des chiffres recopiés', function (): void {
    $dictionary = app(Dictionary::class);
    $words = array_sum(array_map('count', $dictionary->themeWords()));

    $this->get('/la-regle')
        ->assertSee('nous reprenons <strong>3 médias</strong>', false)
        ->assertSee('Nous aimerions en reprendre 1 autre', false)
        ->assertSee(count($dictionary->themeLabels()).' thèmes')
        ->assertSee(number_format($words, 0, ',', ' ').' racines de mots', false)
        ->assertSee('1 correspondance de catégorie validée')
        ->assertSee('3 derniers jours')
        ->assertSee('10 derniers jours')
        ->assertSee('24 heures');
});

it('suit un changement de réglage', function (): void {
    config(['lacrue.freshness.window_days.weekly' => 14, 'lacrue.freshness.half_life_hours' => 36]);

    $this->get('/la-regle')->assertSee('14 derniers jours')->assertSee('36 heures')->assertDontSee('10 derniers jours');
});

it('affiche la part tirée au sort lue dans la configuration', function (): void {
    config(['lacrue.selection.random_share_percent' => 40]);

    $this->get('/la-regle')->assertOk()->assertSee('environ 40 % des places (au moins une) restent tirées au sort', false);
});

it('est liée depuis la page des médias', function (): void {
    $this->get('/medias')->assertSee('href="'.route('rule').'"', false);
});

it('affiche les plafonds des médias prioritaires lus dans la configuration', function (): void {
    config(['lacrue.selection.priority_max_per_section' => 3, 'lacrue.selection.priority_letter_share_percent' => 20]);

    $this->get('/la-regle')->assertOk()->assertSee('au plus 3 articles par rubrique et environ 20 % de la lettre', false);

    config(['lacrue.selection.priority_letter_share_percent' => 0]);
    app()->forgetInstance(DiversityPicker::class);
    $this->get('/la-regle')->assertOk()->assertDontSee('% de la lettre', false);
});

it('dit où intervient l’intelligence artificielle : jamais au quotidien, pour préparer les données et écrire le code', function (): void {
    $this->get('/la-regle')->assertOk()
        ->assertSee('id="ia"', false)
        ->assertSee('appel à une IA pour composer une lettre')
        ->assertSee('préparée avec un assistant d’IA et validée par l’équipe')
        ->assertSee('Claude, d’Anthropic')
        ->assertDontSee('relue à la main')
        ->assertDontSee('choisis à la main');
});

it('renvoie au code source et aux listes de départ', function (): void {
    config(['lacrue.source_url' => 'https://github.com/Badsender-com/lacrue']);

    $this->get('/la-regle')->assertOk()
        ->assertSee('Le code et les listes')
        ->assertSee('licence AGPL')
        ->assertSee('href="https://github.com/Badsender-com/lacrue"', false)
        ->assertSee('https://github.com/Badsender-com/lacrue/blob/main/data/dictionnaire.json', false)
        ->assertSee('https://github.com/Badsender-com/lacrue/blob/main/data/lieux.json', false);
});
