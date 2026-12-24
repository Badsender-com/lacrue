<?php

declare(strict_types=1);

use App\Domain\Media\Organizations;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Enums\PaywallStatus;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('exporte les médias de la base et les réimporte à l’identique', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $alpha->update(['region' => 'bretagne', 'subdivisions' => ['FR-29', 'FR-56'], 'paywall_status' => PaywallStatus::Mixed, 'description' => '=HYPERLINK("https://pirate.example")', 'mastodon_url' => 'https://piaille.fr/@alpha', 'social_links' => ['https://bsky.app/profile/alpha.bsky.social', 'https://www.youtube.com/@alpha'], 'donation_url' => 'https://alpha.example/don', 'subscription_url' => 'https://alpha.example/abonnement', 'team_note' => 'Note interne']);
    app(Organizations::class)->attachByName($alpha, ['Mutu', 'Coop-médias']);
    $alpha->themes()->create(['theme' => 'luttes-et-mouvements', 'rank' => 2]);
    $alpha->feeds()->create(['url' => 'https://alpha.example/podcast.xml', 'default_format' => ContentFormat::Podcast, 'is_active' => true, 'interval_minutes' => 60]);
    Media::where('slug', 'beta')->update(['follow_status' => FollowStatus::Excluded, 'excluded_reason' => 'Plus de publication.']);

    $file = tempnam(sys_get_temp_dir(), 'export');
    $this->artisan('lacrue:export-medias', ['path' => $file])->assertSuccessful();
    expect(file_get_contents($file))->not->toContain('Note interne')->toContain("'=HYPERLINK")->toContain('Coop-médias ; Mutu');

    $snapshot = fn (): array => Media::with(['feeds' => fn ($q) => $q->orderBy('id'), 'themes' => fn ($q) => $q->orderBy('rank')])->orderBy('slug')->get()
        ->map(fn (Media $m): array => [
            $m->slug, $m->name, $m->website_url, $m->country, $m->region, $m->subdivisions, $m->organizations->pluck('name')->all(), $m->has_newsletter, $m->newsletter_url, $m->mastodon_url, $m->social_links, $m->donation_url, $m->subscription_url,
            $m->paywall_status?->value, $m->description, $m->follow_status === FollowStatus::Excluded ? $m->excluded_reason : null,
            $m->themes->pluck('theme')->all(), $m->feeds->map(fn ($f) => [$f->url, $f->default_format?->value, $f->audit_status?->value, $f->is_active])->all(),
        ])->all();
    $before = $snapshot();

    DB::table('media')->delete();
    $this->artisan('lacrue:import-medias', ['csv' => $file])->assertSuccessful();

    expect($snapshot())->toBe($before);
    unlink($file);
});
