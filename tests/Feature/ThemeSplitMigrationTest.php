<?php

declare(strict_types=1);

use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** La migration de l'ADR 046, rejouée sur des données de l'ancien découpage. */
function themeSplit(): object
{
    return require database_path('migrations/2026_12_19_000500_split_culture_and_add_cities_theme.php');
}

function subscriberWithThemes(string $email, array $themes): Subscriber
{
    $subscriber = Subscriber::create(['email' => $email, 'status' => SubscriberStatus::Active, 'preferences_key' => bin2hex(random_bytes(32)), 'subscribed_at' => now()]);
    $subscriber->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => $themes, 'countries' => ['FR'], 'regions' => [], 'formats' => ['article']]);

    return $subscriber;
}

beforeEach(function (): void {
    // Une base neuve est amorcée depuis le fichier, déjà découpé : on revient à l'ancien découpage.
    themeSplit()->down();
    DB::table('theme_words')->where('theme', 'culture-et-idees')->delete();
    DB::table('theme_words')->insert([
        ['theme' => 'culture-et-idees', 'word' => 'cinema', 'created_at' => now(), 'updated_at' => now()],
        ['theme' => 'culture-et-idees', 'word' => 'histoire', 'created_at' => now(), 'updated_at' => now()],
        ['theme' => 'culture-et-idees', 'word' => 'critique', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->media = Media::create(['slug' => 'revue', 'name' => 'Revue', 'website_url' => 'https://revue.example/']);
    $this->media->themes()->create(['theme' => 'culture-et-idees', 'rank' => 1]);
    foreach ([['Histoire', 'histoire', 'validated', 'culture-et-idees'], ['Cinéma', 'cinema', 'validated', 'culture-et-idees'], ['Transports', 'transports', 'rejected', null], ['Vélo', 'velo', 'validated', 'ecologie-et-climat'], ['Société', 'societe', 'rejected', null]] as [$value, $normalized, $status, $theme]) {
        DB::table('category_mappings')->insert(['media_id' => $this->media->id, 'value' => $value, 'normalized_value' => $normalized, 'status' => $status, 'theme' => $theme, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('media_exposures')->insert(['media_id' => $this->media->id, 'theme' => 'culture-et-idees', 'edition_date' => '2026-12-18']);
});

it('remplace Culture et idées par ses deux thèmes chez les abonnés, sans ajouter le nouveau', function (): void {
    $culture = subscriberWithThemes('a@example.org', ['sante', 'culture-et-idees', 'economie']);
    $other = subscriberWithThemes('b@example.org', ['sante']);
    $all = subscriberWithThemes('c@example.org', []);

    themeSplit()->up();

    expect($culture->preferences()->first()->themes)->toBe(['sante', 'culture-et-arts', 'idees-histoire-et-sciences', 'economie'])
        ->and($other->preferences()->first()->themes)->toBe(['sante'])
        ->and($all->preferences()->first()->themes)->toBe([]);
});

it('partage racines, rubriques et rotation, et repropose les rubriques du nouveau thème', function (): void {
    themeSplit()->up();

    $words = DB::table('theme_words')->pluck('theme', 'word');
    $mappings = DB::table('category_mappings')->get()->keyBy('normalized_value');

    expect($words['cinema'])->toBe('culture-et-arts')
        ->and($words['histoire'])->toBe('idees-histoire-et-sciences')
        ->and($words['sociolog'])->toBe('idees-histoire-et-sciences')
        ->and($words['transport'])->toBe('villes-campagnes-et-transports')
        ->and($words->has('critique'))->toBeFalse()
        ->and($this->media->themes()->pluck('theme')->all())->toBe(['culture-et-arts'])
        ->and($mappings['histoire']->theme)->toBe('idees-histoire-et-sciences')
        ->and($mappings['cinema']->theme)->toBe('culture-et-arts')
        ->and([$mappings['transports']->status, $mappings['transports']->theme])->toBe(['proposed', 'villes-campagnes-et-transports'])
        ->and([$mappings['velo']->status, $mappings['velo']->theme])->toBe(['validated', 'villes-campagnes-et-transports'])
        ->and([$mappings['societe']->status, $mappings['societe']->theme])->toBe(['rejected', null])
        ->and(DB::table('media_exposures')->orderBy('theme')->pluck('theme')->all())->toBe(['culture-et-arts', 'idees-histoire-et-sciences']);
});

it('se défait', function (): void {
    $culture = subscriberWithThemes('a@example.org', ['culture-et-idees']);
    themeSplit()->up();
    themeSplit()->down();

    expect($culture->preferences()->first()->themes)->toBe(['culture-et-idees'])
        ->and($this->media->themes()->pluck('theme')->all())->toBe(['culture-et-idees'])
        ->and(DB::table('theme_words')->where('theme', 'culture-et-idees')->count())->toBe(2);
});
