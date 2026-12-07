<?php

declare(strict_types=1);

use App\Models\AdminChange;
use App\Models\Article;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function exposureRow(): array
{
    return ['section' => 'politique-et-institutions', 'frequency' => 'daily', 'edition_at' => now()];
}

beforeEach(function (): void {
    $this->media = Media::create(['slug' => 'blast', 'name' => 'Blast', 'website_url' => 'https://blast.example/']);
    $this->feed = $this->media->feeds()->create(['url' => 'https://blast.example/rss.xml']);
    $this->pair = fn (): array => [
        Article::create(['media_id' => $this->media->id, 'feed_id' => $this->feed->id, 'guid' => 'mesnard', 'url' => 'https://blast.example/cher-robert-mesnard', 'title' => 'Cher Robert Mesnard – Boxing Day #105', 'published_at' => '2026-12-05 16:00:00', 'first_seen_at' => now()->subDays(2)]),
        Article::create(['media_id' => $this->media->id, 'feed_id' => $this->feed->id, 'guid' => 'menard', 'url' => 'https://blast.example/cher-robert-menard', 'title' => 'Cher Robert Ménard – Boxing Day #105', 'published_at' => '2026-12-05 16:00:00', 'first_seen_at' => now()->subDay()]),
    ];
});

it('n’enregistre rien à l’essai', function (): void {
    ($this->pair)();

    $this->artisan('lacrue:merge-corrected-articles', ['--dry-run' => true])->expectsOutputToContain('1 paires fusionnées')->assertSuccessful();

    expect(Article::count())->toBe(2);
});

it('garde l’ancienne ligne avec le titre et l’adresse corrigés, et le note au journal', function (): void {
    [$old] = ($this->pair)();

    $this->artisan('lacrue:merge-corrected-articles')->assertSuccessful();

    $kept = Article::sole();
    expect($kept->id)->toBe($old->id)
        ->and($kept->title)->toBe('Cher Robert Ménard – Boxing Day #105')
        ->and($kept->guid)->toBe('menard')
        ->and(AdminChange::where('action', 'article.merge')->count())->toBe(1);
});

it('garde la nouvelle ligne si elle seule est déjà dans une lettre', function (): void {
    [, $new] = ($this->pair)();
    DB::table('article_exposures')->insert(['article_id' => $new->id] + exposureRow());

    $this->artisan('lacrue:merge-corrected-articles')->assertSuccessful();

    expect(Article::sole()->id)->toBe($new->id);
});

it('laisse la paire quand les deux articles sont déjà dans une lettre', function (): void {
    [$old, $new] = ($this->pair)();
    DB::table('article_exposures')->insert(['article_id' => $old->id] + exposureRow());
    DB::table('article_exposures')->insert(['article_id' => $new->id] + exposureRow());

    $this->artisan('lacrue:merge-corrected-articles')->expectsOutputToContain('1 laissées')->assertSuccessful();

    expect(Article::count())->toBe(2);
});

it('laisse deux articles différents publiés à la même seconde', function (): void {
    [$old] = ($this->pair)();
    Article::create(['media_id' => $this->media->id, 'feed_id' => $this->feed->id, 'guid' => 'autre', 'url' => 'https://blast.example/autre', 'title' => 'Procès pour corruption : un colon au tribunal', 'published_at' => '2026-12-05 16:00:00', 'first_seen_at' => now()]);
    $old->delete();

    $this->artisan('lacrue:merge-corrected-articles')->expectsOutputToContain('0 paires fusionnées')->assertSuccessful();
    expect(Article::count())->toBe(2);
});
