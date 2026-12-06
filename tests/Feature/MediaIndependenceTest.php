<?php

declare(strict_types=1);

use App\Domain\Media\FollowUp;
use App\Domain\Media\MediaCsvExporter;
use App\Domain\Media\MediaEditor;
use App\Enums\IndependenceStatus;
use App\Mcp\Servers\AdminServer;
use App\Mcp\Tools;
use App\Models\AdminChange;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Suivi interne des revues de fiche : indépendance (ok, watch, alert) et dates. Jamais publié.

beforeEach(function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('tests/Fixtures/medias-petit.csv')]);
    Media::where('slug', 'alpha')->firstOrFail()->feeds()->update(['last_fetched_at' => now(), 'last_published_at' => now()->subDay()]);
    app(FollowUp::class)->refresh();
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
});

describe('par le serveur MCP', function (): void {
    it('essaie, puis enregistre l’indépendance et la date de revue, et les note au journal', function (): void {
        $args = ['media' => 'alpha', 'independence_status' => 'watch', 'independence_checked_at' => '2026-10-13', 'reviewed_at' => '2026-10-14'];

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, $args)
            ->assertOk()->assertSee('"applied":false')->assertSee('watch');
        expect(Media::where('slug', 'alpha')->value('independence_status'))->toBeNull();

        AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, $args + ['apply' => true])->assertOk();
        $media = Media::where('slug', 'alpha')->firstOrFail();
        expect($media->independence_status)->toBe(IndependenceStatus::Watch)
            ->and($media->independence_checked_at?->format('Y-m-d'))->toBe('2026-10-13')
            ->and($media->reviewed_at?->format('Y-m-d'))->toBe('2026-10-14');

        $change = AdminChange::where('action', 'media.update')->latest('id')->firstOrFail();
        expect($change->after['independence_status'] ?? null)->toBe('watch')
            ->and($change->after['reviewed_at'] ?? null)->toBe('2026-10-14');

        AdminServer::actingAs($this->admin)->tool(Tools\GetMediaTool::class, ['media' => 'alpha'])
            ->assertOk()->assertSee('"independence_status":"watch"')->assertSee('"independence_checked_at":"2026-10-13"')->assertSee('"reviewed_at":"2026-10-14"');
    });

    it('refuse un résultat inconnu, une date mal écrite ou dans le futur', function (): void {
        foreach ([['independence_status' => 'douteux'], ['reviewed_at' => '14/10/2026'], ['independence_checked_at' => now()->addDay()->format('Y-m-d')]] as $bad) {
            AdminServer::actingAs($this->admin)->tool(Tools\UpdateMediaTool::class, ['media' => 'alpha', 'apply' => true] + $bad)->assertHasErrors();
        }
        expect(Media::where('slug', 'alpha')->value('independence_status'))->toBeNull();
    });

    it('cherche par indépendance et par date de revue', function (): void {
        Media::where('slug', 'alpha')->update(['independence_status' => 'alert', 'reviewed_at' => '2026-11-01']);
        Media::where('slug', 'beta')->update(['independence_status' => 'ok', 'reviewed_at' => '2026-09-01']);

        AdminServer::actingAs($this->admin)->tool(Tools\SearchMediaTool::class, ['independence' => 'alert'])
            ->assertOk()->assertSee('"slug":"alpha"')->assertDontSee('"slug":"beta"');
        AdminServer::actingAs($this->admin)->tool(Tools\SearchMediaTool::class, ['independence' => 'unchecked'])
            ->assertOk()->assertSee('"slug":"gamma"')->assertDontSee('"slug":"alpha"')->assertDontSee('"slug":"beta"');
        AdminServer::actingAs($this->admin)->tool(Tools\SearchMediaTool::class, ['reviewed_before' => '2026-10-01'])
            ->assertOk()->assertSee('"slug":"beta"')->assertSee('"slug":"gamma"')->assertDontSee('"slug":"alpha"');
        AdminServer::actingAs($this->admin)->tool(Tools\SearchMediaTool::class, ['missing' => 'reviewed'])
            ->assertOk()->assertSee('"slug":"gamma"')->assertDontSee('"slug":"beta"');
    });
});

describe('dans l’administration', function (): void {
    it('enregistre le suivi des revues depuis la fiche, et liste les médias en alerte', function (): void {
        $this->actingAs(adminUser());
        $media = Media::where('slug', 'beta')->sole();

        $this->post("/admin/suivi/{$media->id}", ['independence_status' => 'alert', 'independence_checked_at' => '2026-10-13', 'reviewed_at' => '2026-10-13', 'team_note' => 'Racheté par un groupe industriel.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        expect($media->refresh()->independence_status)->toBe(IndependenceStatus::Alert)
            ->and($media->reviewed_at?->format('Y-m-d'))->toBe('2026-10-13');

        $this->get('/admin/suivi?independance=alert')->assertOk()
            ->assertSee('Indépendance : alerte (1)')->assertSee('Beta')->assertDontSee('>Alpha<', false)
            ->assertSee('<label for="independence-'.$media->id.'">', false);
        $this->get('/admin/suivi?independance=watch')->assertOk()->assertSee('Aucun média');
    });

    it('refuse une valeur qui n’est pas dans la liste', function (): void {
        $this->actingAs(adminUser());
        $media = Media::where('slug', 'beta')->sole();

        $this->post("/admin/suivi/{$media->id}", ['independence_status' => '<script>'])->assertSessionHasErrors('independence_status');
        $this->post("/admin/suivi/{$media->id}", ['reviewed_at' => now()->addDays(2)->format('Y-m-d')])->assertSessionHasErrors('reviewed_at');
        expect($media->refresh()->independence_status)->toBeNull();
    });
});

describe('jamais publié', function (): void {
    beforeEach(function (): void {
        Media::where('slug', 'alpha')->update(['independence_status' => 'alert', 'independence_checked_at' => '2026-10-13', 'reviewed_at' => '2026-10-14']);
        Media::where('slug', 'beta')->update(['independence_status' => 'watch', 'independence_checked_at' => '2026-10-13']);
    });

    it('n’apparaît ni sur la fiche publique, ni dans l’annuaire, ni sur « La règle », ni dans le plan du site', function (string $url): void {
        $page = (string) $this->get($url)->assertOk()->getContent();

        foreach (['alerte', 'à surveiller', 'independence', 'indépendance :', '2026-10-13', '13/10/2026', '13 octobre 2026', '2026-10-14', '14/10/2026', '14 octobre 2026'] as $secret) {
            expect(mb_stripos($page, $secret))->toBeFalse("« {$secret} » trouvé sur {$url}");
        }
    })->with(['/medias/alpha', '/medias/beta', '/medias', '/la-regle', '/sitemap.xml']);

    it('n’est pas dans l’export des médias (lacrue:export-medias)', function (): void {
        $path = tempnam(sys_get_temp_dir(), 'medias');
        $this->artisan('lacrue:export-medias', ['path' => $path])->assertSuccessful();
        $csv = (string) file_get_contents($path);
        unlink($path);

        expect(array_intersect(MediaEditor::INTERNAL_FIELDS, MediaCsvExporter::COLUMNS))->toBe([])
            ->and($csv)->toContain('alpha')
            ->not->toContain('alert')->not->toContain('watch')->not->toContain('independ')->not->toContain('review')
            ->not->toContain('2026-10-13')->not->toContain('2026-10-14');
    });
});
