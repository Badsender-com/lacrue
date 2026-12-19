<?php

declare(strict_types=1);

use App\Http\Controllers\Site\PrivacyController;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rend la source docs/vie-privee.md : responsable, registre, cookies, droits, historique', function (): void {
    $response = $this->get('/confidentialite');

    $response->assertOk()
        ->assertSeeInOrder(['Mentions légales et vie privée', 'Responsable du traitement', 'Registre des traitements', 'Envoi de la lettre aux personnes inscrites', 'Mesure des clics', 'Cookies', 'Vos droits', 'Historique des modifications'])
        ->assertSee('<table class="lc-table">', false);
    expect($response->headers->getCookies())->toBe([]);
});

it('prend les durées et les limites dans la configuration', function (): void {
    config(['lacrue.signup.pending_days' => 9, 'lacrue.signup.per_minute' => 4, 'lacrue.signup.per_day' => 12]);

    $this->get('/confidentialite')
        ->assertSee("effacée 9 jours après l'inscription", false)
        ->assertSee('4 envois par minute, 12 par jour')
        ->assertDontSee('{signup.pending_days}')
        ->assertDontSee('{send.failed_retention_hours}')
        ->assertSee('effacé au bout de 168 heures');
});

it('écarte le HTML brut de la source', function (): void {
    $this->get('/confidentialite')->assertDontSee('<script', false);
});

it('est liée depuis le pied de chaque page, le formulaire d’inscription et les lettres', function (): void {
    $this->get('/medias')->assertSee('href="'.route('privacy').'"', false);
    $this->get('/')->assertSee('Vos données et la vie privée')->assertSee('href="'.route('privacy').'"', false);
    expect(file_get_contents(resource_path('views/mail/edition.blade.php')))->toContain('/confidentialite')
        ->and(file_get_contents(resource_path('views/mail/edition-text.blade.php')))->toContain('/confidentialite');
});

it('ne laisse aucun point à compléter ou à confirmer (T34)', function (): void {
    $this->get('/confidentialite')->assertOk()->assertDontSee('À compléter')->assertDontSee('À confirmer');
});

it('remplace tous les marqueurs de configuration, y compris l’adresse de contact', function (): void {
    config(['lacrue.contact_email' => 'vie-privee@exemple.fr', 'lacrue.feedback.retention_days' => 123]);

    $html = $this->get('/confidentialite')->assertOk()->getContent();

    preg_match_all('/\{([a-z_]+(?:\.[a-z_]+)*)\}/', (string) $html, $left);
    $unresolved = array_filter($left[1], fn (string $key): bool => config('lacrue.'.$key) !== null);

    // Seul reste un texte entre accolades qui n'est pas une clé de configuration (« /r/{code} »).
    expect($html)->toContain('vie-privee@exemple.fr')->toContain('123 jours')
        ->and($unresolved)->toBe([]);
});

it('ne remplace jamais un marqueur hors de la liste blanche, même s’il vise une clé existante', function (): void {
    expect(preg_match(PrivacyController::MARKERS, '{unsubscribe_mail.imap.password}'))->toBe(0)
        ->and(preg_match(PrivacyController::MARKERS, '{feedback.retention_days}'))->toBe(1)
        ->and(preg_match(PrivacyController::MARKERS, '{contact_email}'))->toBe(1);
});
