<?php

declare(strict_types=1);

use App\Enums\AuditStatus;
use App\Enums\PaywallStatus;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const SMALL_CSV = __DIR__.'/../Fixtures/medias-petit.csv';

it('importe les 182 médias du relevé avec leur flux et leur état d’audit', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')])->assertSuccessful();

    expect(Media::count())->toBe(182)
        ->and(Feed::count())->toBe(182)
        ->and(Feed::where('is_active', false)->count())->toBe(5)
        ->and(Feed::where('is_active', false)->where('audit_status', AuditStatus::Broken)->count())->toBe(5)
        ->and(Feed::where('audit_status', AuditStatus::Dormant)->where('is_active', true)->count())->toBe(19);
});

it('ne crée aucun doublon quand on relance l’import', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')])->assertSuccessful();
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')])->assertSuccessful();

    expect(Media::count())->toBe(182)
        ->and(Feed::count())->toBe(182)
        ->and(DB::table('media_themes')->count())->toBe(Media::has('themes')->count());
});

it('remplit média, flux, région et thème par défaut', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV])->assertSuccessful();

    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $feed = $alpha->feeds()->sole();

    expect($alpha->region)->toBe('auvergne-rhone-alpes')
        ->and($alpha->country)->toBe('FR')
        ->and($alpha->organizations->pluck('name')->all())->toBe(['Mutu'])
        ->and($alpha->has_newsletter)->toBeTrue()
        ->and($alpha->themes()->pluck('theme')->all())->toBe(['ecologie-et-climat'])
        ->and($feed->interval_minutes)->toBe(15)
        ->and($feed->next_fetch_at)->toBeNull()
        ->and(Media::where('slug', 'beta')->firstOrFail()->themes()->count())->toBe(0);
});

it('ne touche pas aux réglages faits à la main en relançant l’import', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV]);

    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    $alpha->themes()->delete();
    $alpha->themes()->create(['theme' => 'luttes-et-mouvements', 'rank' => 1]);
    $alpha->update(['paywall_status' => PaywallStatus::Paid]);
    $alpha->feeds()->sole()->update(['interval_minutes' => 60, 'consecutive_errors' => 2]);

    $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV])->assertSuccessful();

    $alpha->refresh();
    $feed = $alpha->feeds()->sole();
    expect($alpha->themes()->pluck('theme')->all())->toBe(['luttes-et-mouvements'])
        ->and($alpha->paywall_status)->toBe(PaywallStatus::Paid)
        ->and($feed->interval_minutes)->toBe(60)
        ->and($feed->consecutive_errors)->toBe(2);
});

it('ne change pas les flux d’un média déjà en base, mais signale le désaccord (ADR 014)', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV]);
    $moved = tempnam(sys_get_temp_dir(), 'medias');
    file_put_contents($moved, str_replace(['https://alpha.example/feed', ',Alpha,'], ['https://alpha.example/nouveau-flux', ',Alpha renommé,'], (string) file_get_contents(SMALL_CSV)));

    $this->artisan('lacrue:import-medias', ['csv' => $moved])
        ->expectsOutputToContain('alpha : le fichier indique le flux « https://alpha.example/nouveau-flux », absent de la base')
        ->expectsOutputToContain('alpha : nom en base « Alpha », gardé ; le fichier indique « Alpha renommé »')
        ->assertSuccessful();

    $alpha = Media::where('slug', 'alpha')->firstOrFail();
    expect($alpha->feeds()->pluck('url')->all())->toBe(['https://alpha.example/feed'])->and($alpha->name)->toBe('Alpha');
    unlink($moved);
});

it('échoue proprement sur un fichier absent', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => '/nulle/part.csv'])->assertFailed();
});

describe('ce qui se règle dans l’administration (ADR 013)', function (): void {
    it('garde la région, l’infolettre et le statut payant réglés à la main, et signale le désaccord', function (): void {
        $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV]);
        Media::where('slug', 'alpha')->update(['region' => 'bretagne', 'newsletter_url' => 'https://alpha.example/corrigee', 'paywall_status' => PaywallStatus::Paid]);
        $file = tempnam(sys_get_temp_dir(), 'medias');
        file_put_contents($file, str_replace('Écologie et climat,,', 'Écologie et climat,gratuit,', (string) file_get_contents(SMALL_CSV)));

        $this->artisan('lacrue:import-medias', ['csv' => $file])
            ->expectsOutputToContain('alpha : région en base « bretagne », gardé ; le fichier indique « auvergne-rhone-alpes »')
            ->assertSuccessful();

        $alpha = Media::where('slug', 'alpha')->firstOrFail();
        expect($alpha->region)->toBe('bretagne')
            ->and($alpha->newsletter_url)->toBe('https://alpha.example/corrigee')
            ->and($alpha->paywall_status)->toBe(PaywallStatus::Paid);
        unlink($file);
    });

    it('remplit un champ vide depuis le fichier', function (): void {
        $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV]);
        Media::where('slug', 'alpha')->update(['region' => null]);

        $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV])->assertSuccessful();

        expect(Media::where('slug', 'alpha')->firstOrFail()->region)->toBe('auvergne-rhone-alpes');
    });
});

it('n’enregistre rien en essai (--dry-run), mais dit ce qui changerait', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => SMALL_CSV, '--dry-run' => true])
        ->expectsOutputToContain('Essai, rien n’est enregistré. 3 médias lus : 3 créés')
        ->assertSuccessful();

    expect(Media::count())->toBe(0)->and(Feed::count())->toBe(0);
});
