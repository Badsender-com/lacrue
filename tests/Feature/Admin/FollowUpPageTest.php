<?php

declare(strict_types=1);

use App\Enums\FollowStatus;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(adminUser());
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias-sans-flux.csv')]);
});

it('liste les médias à suivre avec la raison et le conseil du diagnostic', function (): void {
    $this->get('/admin/suivi')
        ->assertOk()
        ->assertSee('À suivre (19)')
        ->assertSee('Climax')
        ->assertSee('Nous n’avons pas trouvé de flux RSS ou Atom pour ce média.')
        ->assertSee('L’activer, l’indiquer dans l’en-tête des pages du site');
});

it('enregistre la note de l’équipe et la date du dernier contact', function (): void {
    $media = Media::where('slug', 'climax')->sole();

    $this->post("/admin/suivi/{$media->id}", ['team_note' => 'Écrit à la rédaction, attend une réponse.', 'last_contacted_at' => '2026-11-20'])
        ->assertRedirect()->assertSessionHas('status');

    $media->refresh();
    expect($media->team_note)->toBe('Écrit à la rédaction, attend une réponse.')
        ->and($media->last_contacted_at?->format('Y-m-d'))->toBe('2026-11-20')
        ->and($media->follow_status)->toBe(FollowStatus::ToFollow);
});

it('écarte un média avec une raison, puis le réintègre', function (): void {
    $media = Media::where('slug', 'chabe')->sole();

    $this->post("/admin/suivi/{$media->id}", ['exclude' => '1', 'excluded_reason' => 'Boutique en ligne, pas un média d’information.']);
    expect($media->refresh()->follow_status)->toBe(FollowStatus::Excluded);
    $this->get('/admin/suivi?statut=excluded')->assertSee('Boutique en ligne');

    $this->post("/admin/suivi/{$media->id}", ['excluded_reason' => '']);
    expect($media->refresh()->follow_status)->toBe(FollowStatus::ToFollow)
        ->and($media->excluded_reason)->toBeNull();
});

it('exige une raison pour écarter et refuse un contact dans le futur', function (): void {
    $media = Media::where('slug', 'chabe')->sole();

    $this->post("/admin/suivi/{$media->id}", ['exclude' => '1', 'excluded_reason' => ''])->assertSessionHasErrors('excluded_reason');
    $this->post("/admin/suivi/{$media->id}", ['last_contacted_at' => now()->addDays(3)->format('Y-m-d')])->assertSessionHasErrors('last_contacted_at');

    expect($media->refresh()->follow_status)->toBe(FollowStatus::ToFollow);
});

it('est protégée par le mot de passe', function (): void {
    $this->app['auth']->forgetGuards();
    $this->get('/admin/suivi')->assertRedirect('/admin/login');
});

it('enregistre la présentation, l’infolettre et le compte Mastodon d’un média', function (): void {
    $media = Media::where('slug', 'climax')->sole();

    $this->post("/admin/suivi/{$media->id}", [
        'description' => '  Fanzine sur le climat, fait à la main.  ',
        'newsletter_url' => 'https://climaxfanzine.fr/newsletter',
        'mastodon_url' => 'https://mastodon.social/@climax',
    ])->assertSessionHasNoErrors();

    $media->refresh();
    expect($media->description)->toBe('Fanzine sur le climat, fait à la main.')
        ->and($media->mastodon_url)->toBe('https://mastodon.social/@climax')
        ->and($media->has_newsletter)->toBeTrue();
    $this->get('/admin/suivi')->assertSee('Score 0/100');
});

it('enregistre les autres réseaux sociaux, une adresse par ligne, sans doublon ni paramètre de partage', function (): void {
    $media = Media::where('slug', 'climax')->sole();

    $this->post("/admin/suivi/{$media->id}", [
        'social_links' => "https://bsky.app/profile/climax.bsky.social\r\n\r\nhttps://www.instagram.com/climax/?igsh=abc\nhttps://www.instagram.com/climax/",
    ])->assertSessionHasNoErrors();

    expect($media->refresh()->social_links)->toBe(['https://bsky.app/profile/climax.bsky.social', 'https://www.instagram.com/climax/']);
    $this->get('/admin/suivi')->assertSee('https://bsky.app/profile/climax.bsky.social');

    $this->post("/admin/suivi/{$media->id}", ['social_links' => 'http://facebook.com/climax'])->assertSessionHasErrors();
    $this->post("/admin/suivi/{$media->id}", ['social_links' => ''])->assertSessionHasNoErrors();
    expect($media->refresh()->social_links)->toBeNull();
});

it('enregistre les pages de don et d’abonnement, et refuse ce qui n’est pas une adresse', function (): void {
    $media = Media::where('slug', 'climax')->sole();

    $this->post("/admin/suivi/{$media->id}", ['donation_url' => 'https://climaxfanzine.fr/don', 'subscription_url' => 'https://climaxfanzine.fr/abonnement'])->assertSessionHasNoErrors();
    expect($media->refresh()->donation_url)->toBe('https://climaxfanzine.fr/don')->and($media->subscription_url)->toBe('https://climaxfanzine.fr/abonnement');

    $this->post("/admin/suivi/{$media->id}", ['donation_url' => 'javascript:alert(1)'])->assertSessionHasErrors(['donation_url']);
});

it('refuse une présentation trop longue ou un compte Mastodon qui n’est pas une adresse', function (): void {
    $media = Media::where('slug', 'climax')->sole();

    $this->post("/admin/suivi/{$media->id}", ['description' => str_repeat('a', 301), 'mastodon_url' => '@climax@mastodon.social'])
        ->assertSessionHasErrors(['description', 'mastodon_url']);
});

it('reprend les comptes Mastodon du relevé à l’import', function (): void {
    $this->artisan('lacrue:import-medias', ['csv' => base_path('data/medias.csv')]);

    expect(Media::where('slug', 'basta')->value('mastodon_url'))->toBe('https://mastodon.social/@bastamedia')
        ->and(Media::whereNotNull('mastodon_url')->count())->toBe(39);
});

it('signale à l’équipe une chaîne YouTube des réseaux qui n’est pas suivie, pas sur la fiche publique', function (): void {
    $media = Media::where('slug', 'climax')->sole();
    $media->update(['social_links' => ['https://www.youtube.com/@climax']]);

    $this->get('/admin/suivi')->assertSee('Chaîne YouTube dans les réseaux, pas suivie comme flux');
    $this->get(route('media.show', $media))->assertDontSee('pas suivie comme flux');

    $media->feeds()->create(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC1', 'is_active' => false]);
    $this->get('/admin/suivi')->assertDontSee('Chaîne YouTube dans les réseaux');
});
