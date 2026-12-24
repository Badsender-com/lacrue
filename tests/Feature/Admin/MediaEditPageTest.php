<?php

declare(strict_types=1);

use App\Enums\PaywallStatus;
use App\Models\AdminChange;
use App\Models\Media;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();
    $this->media = Media::create(['slug' => 'le-ravi', 'name' => 'Le Ravi', 'website_url' => 'https://leravi.example/', 'country' => 'FR', 'has_newsletter' => false]);
});

/** @return array<string, mixed> le formulaire tel que la page l'envoie, avec les valeurs actuelles */
function sheetForm(array $changes = []): array
{
    return [
        'name' => 'Le Ravi', 'website_url' => 'https://leravi.example/', 'description' => '', 'country' => 'FR', 'region' => '',
        'subdivisions' => '', 'themes' => ['', ''], 'logo_url' => '', 'favicon_url' => '', 'mastodon_url' => '',
        'social_links' => '', 'newsletter_url' => '', 'paywall_status' => '', 'donation_url' => '', 'subscription_url' => '',
        ...$changes,
    ];
}

describe('l’accès', function (): void {
    it('est réservé à l’équipe connectée', function (): void {
        $this->get("/admin/medias/{$this->media->id}/modifier")->assertRedirect('/admin/login');
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['name' => 'Piraté']))->assertRedirect('/admin/login');

        expect($this->media->refresh()->name)->toBe('Le Ravi');
    });

    it('exige le second facteur', function (): void {
        $this->actingAs(adminUser(twoFactor: false));

        $this->get("/admin/medias/{$this->media->id}/modifier")->assertRedirect('/admin/securite');
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['name' => 'Piraté']))->assertRedirect('/admin/securite');
        expect($this->media->refresh()->name)->toBe('Le Ravi');
    });
});

describe('la page', function (): void {
    beforeEach(fn () => $this->actingAs(adminUser()));

    it('montre la fiche avec de vrais libellés, et un lien depuis le suivi et la liste des médias', function (): void {
        $this->media->update(['social_links' => ['https://bsky.app/profile/leravi.example'], 'subdivisions' => ['FR-13']]);

        $this->get("/admin/medias/{$this->media->id}/modifier")->assertOk()
            ->assertSee('Fiche de Le Ravi')
            ->assertSee('<label for="name">Nom</label>', false)
            ->assertSee('<label for="paywall_status">Statut payant</label>', false)
            ->assertSee('https://bsky.app/profile/leravi.example')
            ->assertSee('value="FR-13"', false);

        $this->get('/admin/suivi?statut=tous')->assertSee("/admin/medias/{$this->media->id}/modifier", false);
        $this->get('/admin/medias')->assertSee("/admin/medias/{$this->media->id}/modifier", false);
    });

    it('enregistre l’identité, les organisations, les réseaux, l’infolettre, le soutien et le statut payant', function (): void {
        Organization::create(['slug' => 'coop-medias', 'name' => 'Coop-médias']);
        Organization::create(['slug' => 'spiil', 'name' => 'Spiil']);
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm([
            'name' => 'Le Ravi (Marseille)',
            'description' => '  Mensuel satirique de la région.  ',
            'country' => 'FR',
            'region' => 'provence-alpes-cote-d-azur',
            'subdivisions' => 'fr-13, FR-84',
            'organizations' => ['coop-medias', 'spiil'],
            'themes' => ['politique-et-institutions', 'social-et-travail'],
            'logo_url' => 'https://leravi.example/logo.png',
            'favicon_url' => 'https://leravi.example/apple-touch-icon.png',
            'mastodon_url' => 'https://mastodon.social/@leravi',
            'social_links' => "https://bsky.app/profile/leravi.example\n\nhttps://www.youtube.com/@leravi",
            'newsletter_url' => 'https://leravi.example/lettre',
            'paywall_status' => 'mixed',
            'donation_url' => 'https://leravi.example/don',
            'subscription_url' => 'https://leravi.example/abonnement',
        ]))->assertRedirect("/admin/medias/{$this->media->id}/modifier")->assertSessionHasNoErrors()->assertSessionHas('status');

        $media = $this->media->refresh()->load(['themes' => fn ($q) => $q->orderBy('rank')]);
        expect($media->name)->toBe('Le Ravi (Marseille)')
            ->and($media->description)->toBe('Mensuel satirique de la région.')
            ->and($media->region)->toBe('provence-alpes-cote-d-azur')
            ->and($media->subdivisions)->toBe(['FR-13', 'FR-84'])
            ->and($media->organizations->pluck('name')->all())->toBe(['Coop-médias', 'Spiil'])
            ->and($media->themes->pluck('theme')->all())->toBe(['politique-et-institutions', 'social-et-travail'])
            ->and($media->logo_url)->toBe('https://leravi.example/logo.png')
            ->and($media->social_links)->toHaveCount(2)
            ->and($media->has_newsletter)->toBeTrue()
            ->and($media->paywall_status)->toBe(PaywallStatus::Mixed)
            ->and($media->donation_url)->toBe('https://leravi.example/don')
            ->and($media->subscription_url)->toBe('https://leravi.example/abonnement');
    });

    it('efface un champ laissé vide et retire le statut payant', function (): void {
        $this->media->update(['donation_url' => 'https://leravi.example/don', 'paywall_status' => PaywallStatus::Paid, 'has_newsletter' => true]);
        $this->media->organizations()->attach(Organization::create(['slug' => 'spiil', 'name' => 'Spiil']));

        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm())->assertSessionHasNoErrors();

        $media = $this->media->refresh();
        expect($media->donation_url)->toBeNull()
            ->and($media->organizations)->toBeEmpty()
            ->and($media->paywall_status)->toBeNull()
            ->and($media->has_newsletter)->toBeFalse();
    });

    it('note la modification au journal, avec l’avant et l’après', function (): void {
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['name' => 'Le Ravi (Marseille)', 'paywall_status' => 'paid']));

        $update = AdminChange::where('action', 'media.update')->sole();
        expect($update->subject_id)->toBe($this->media->id)
            ->and($update->before)->toBe(['name' => 'Le Ravi'])
            ->and($update->after)->toBe(['name' => 'Le Ravi (Marseille)'])
            ->and(AdminChange::where('action', 'media.settings')->sole()->after['paywall_status'])->toBe('paid');
    });

    it('n’écrit rien au journal quand rien ne change', function (): void {
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm())->assertSessionHasNoErrors();

        expect(AdminChange::count())->toBe(0);
    });

    it('refuse une saisie invalide, champ par champ, sans rien enregistrer', function (): void {
        $this->from("/admin/medias/{$this->media->id}/modifier")
            ->post("/admin/medias/{$this->media->id}/modifier", sheetForm([
                'name' => '',
                'website_url' => 'pas une adresse',
                'mastodon_url' => 'http://mastodon.social/@leravi',
                'social_links' => "https://bsky.app/profile/leravi.example\nftp://exemple",
                'subdivisions' => 'FR-13, XX-99',
                'country' => 'ZZ',
            ]))
            ->assertRedirect("/admin/medias/{$this->media->id}/modifier")
            ->assertSessionHasErrors(['name', 'website_url', 'mastodon_url', 'social_links.1', 'subdivisions.1', 'country']);

        expect($this->media->refresh()->name)->toBe('Le Ravi')->and(AdminChange::count())->toBe(0);
    });

    it('relie chaque message d’erreur à son champ et garde la saisie', function (): void {
        $this->from("/admin/medias/{$this->media->id}/modifier")
            ->followingRedirects()
            ->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['mastodon_url' => 'http://mastodon.social/@leravi', 'description' => 'Nouvelle présentation']))
            ->assertOk()
            ->assertSee('La fiche n’a pas été enregistrée')
            ->assertSee('<a href="#mastodon_url">', false)
            ->assertSee('aria-describedby="mastodon_url-hint mastodon_url-error"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('<p class="error-text" id="mastodon_url-error">Le compte Mastodon doit être une adresse https://…</p>', false)
            ->assertSee('Nouvelle présentation');
    });

    it('refuse un thème inconnu ou deux fois le même, sans toucher à la fiche', function (): void {
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['name' => 'Autre nom', 'themes' => ['social-et-travail', 'social-et-travail']]))
            ->assertSessionHasErrors('themes.1');
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['themes' => ['inconnu', '']]))
            ->assertSessionHasErrors('themes.0');
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['paywall_status' => 'parfois', 'region' => 'atlantide']))
            ->assertSessionHasErrors(['paywall_status', 'region']);

        expect($this->media->refresh()->name)->toBe('Le Ravi')->and($this->media->themes()->count())->toBe(0);
    });

    it('refuse le site d’un autre média', function (): void {
        Media::create(['slug' => 'marsactu', 'name' => 'Marsactu', 'website_url' => 'https://marsactu.example/', 'country' => 'FR', 'has_newsletter' => false]);

        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm(['website_url' => 'https://marsactu.example/']))
            ->assertSessionHasErrors('website_url');
        $this->post("/admin/medias/{$this->media->id}/modifier", sheetForm())->assertSessionHasNoErrors();
    });
});
