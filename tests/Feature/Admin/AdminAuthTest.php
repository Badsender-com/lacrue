<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

function currentCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
}

describe('la connexion', function (): void {
    it('envoie un visiteur vers la connexion, en français, sans menu', function (): void {
        $this->get('/admin/flux')->assertRedirect('/admin/login');

        $this->get('/admin/login')->assertOk()
            ->assertSee('<label for="email">Adresse email</label>', false)
            ->assertSee('<label for="password">Mot de passe</label>', false)
            ->assertDontSee('État des flux');
    });

    it('refuse un mauvais mot de passe, en français', function (): void {
        $user = adminUser();

        $this->from('/admin/login')->followingRedirects()->post('/admin/login', ['email' => $user->email, 'password' => 'faux'])
            ->assertSee('Adresse ou mot de passe incorrect.');
        $this->assertGuest();
    });

    it('demande le code du second facteur, puis ouvre l’administration', function (): void {
        $user = adminUser();

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'mot-de-passe-de-test'])->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
        $this->post('/admin/two-factor-challenge', ['code' => '000000'])->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();

        $this->post('/admin/two-factor-challenge', ['code' => currentCode($user)])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->get('/admin/flux')->assertOk()->assertSee('État des flux')->assertSee('Se déconnecter');
    });

    it('accepte un code de secours, une seule fois', function (): void {
        $user = adminUser();
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'mot-de-passe-de-test']);

        $this->post('/admin/two-factor-challenge', ['recovery_code' => 'code-secours-1'])->assertRedirect('/admin');

        expect($user->refresh()->recoveryCodes())->not->toContain('code-secours-1');
    });

    it('limite les essais de connexion', function (): void {
        $user = adminUser();
        foreach (range(1, 5) as $i) {
            $this->post('/admin/login', ['email' => $user->email, 'password' => 'faux']);
        }

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'mot-de-passe-de-test'])->assertStatus(429);
    });

    it('limite aussi les essais sur un compte depuis beaucoup d’adresses IP', function (): void {
        $user = adminUser();
        foreach (range(1, 20) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.{$i}"])->post('/admin/login', ['email' => $user->email, 'password' => 'faux']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post('/admin/login', ['email' => $user->email, 'password' => 'mot-de-passe-de-test'])->assertStatus(429);
    });

    it('déconnecte', function (): void {
        $this->actingAs(adminUser())->post('/admin/logout')->assertRedirect();
        $this->assertGuest();
    });

    it('n’a ni inscription publique ni réinitialisation par email', function (): void {
        $this->get('/admin/register')->assertNotFound();
        $this->get('/admin/forgot-password')->assertNotFound();
    });

    it('n’accepte plus l’ancien mot de passe partagé', function (): void {
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode('admin:secret')])->get('/admin/flux')->assertRedirect('/admin/login');
    });
});

describe('le second facteur obligatoire', function (): void {
    it('ne laisse voir que la page Sécurité tant qu’il n’est pas confirmé', function (): void {
        $user = adminUser(twoFactor: false);

        $this->actingAs($user)->get('/admin/flux')->assertRedirect('/admin/securite');
        $this->actingAs($user)->get('/admin/securite')->assertOk()->assertSee('Activer le second facteur')->assertDontSee('État des flux');
    });

    it('s’active après confirmation du mot de passe, avec le code de l’application, puis montre les codes de secours', function (): void {
        $user = adminUser(twoFactor: false);
        $this->actingAs($user);

        $this->get('/admin/securite');
        $this->post('/admin/user/two-factor-authentication')->assertRedirect('/admin/user/confirm-password');
        $this->post('/admin/user/confirm-password', ['password' => 'mot-de-passe-de-test'])->assertRedirect('/admin/securite');
        $this->post('/admin/user/two-factor-authentication')->assertRedirect();

        $this->get('/admin/securite')->assertSee('<svg', false)->assertSee('Clé');
        $this->post('/admin/user/confirmed-two-factor-authentication', ['code' => '123456'])->assertSessionHasErrorsIn('confirmTwoFactorAuthentication');
        $this->post('/admin/user/confirmed-two-factor-authentication', ['code' => currentCode($user->refresh())])->assertRedirect();

        expect($user->refresh()->two_factor_confirmed_at)->not->toBeNull();
        $this->get('/admin/securite')->assertSee('Codes de secours')->assertDontSee('<svg', false);
        $this->get('/admin/flux')->assertOk();
    });
});

it('change le mot de passe : 12 caractères au moins, l’actuel exigé', function (): void {
    $user = adminUser();
    $this->actingAs($user);

    $this->put('/admin/user/password', ['current_password' => 'faux', 'password' => 'un-nouveau-mot-de-passe-long', 'password_confirmation' => 'un-nouveau-mot-de-passe-long'])->assertSessionHasErrorsIn('updatePassword', 'current_password');
    $this->put('/admin/user/password', ['current_password' => 'mot-de-passe-de-test', 'password' => 'court', 'password_confirmation' => 'court'])->assertSessionHasErrorsIn('updatePassword', 'password');
    $this->put('/admin/user/password', ['current_password' => 'mot-de-passe-de-test', 'password' => 'un-nouveau-mot-de-passe-long', 'password_confirmation' => 'un-nouveau-mot-de-passe-long'])->assertSessionHasNoErrors();

    expect(Hash::check('un-nouveau-mot-de-passe-long', $user->refresh()->password))->toBeTrue();
});

it('ferme les autres sessions du compte quand le mot de passe change', function (): void {
    $user = adminUser();
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'session-volee', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($user);

    $this->put('/admin/user/password', ['current_password' => 'mot-de-passe-de-test', 'password' => 'un-nouveau-mot-de-passe-long', 'password_confirmation' => 'un-nouveau-mot-de-passe-long'])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'session-volee')->exists())->toBeFalse();
});

describe('la commande lacrue:admin-user', function (): void {
    it('crée un compte avec un mot de passe provisoire affiché une fois', function (): void {
        $this->artisan('lacrue:admin-user', ['email' => 'Camille@LaCrue.test', '--name' => 'Camille'])
            ->expectsOutputToContain('Compte créé pour camille@lacrue.test')
            ->expectsOutputToContain('Mot de passe provisoire')
            ->assertSuccessful();

        $user = User::sole();
        expect($user->name)->toBe('Camille')->and($user->two_factor_confirmed_at)->toBeNull();
    });

    it('efface le second facteur ou supprime le compte', function (): void {
        $user = adminUser();

        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'session-ouverte', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->artisan('lacrue:admin-user', ['email' => $user->email, '--reset-2fa' => true])
            ->expectsOutputToContain('Nouveau mot de passe provisoire')
            ->assertSuccessful();
        expect($user->refresh()->two_factor_confirmed_at)->toBeNull()->and($user->two_factor_secret)->toBeNull()
            ->and(Hash::check('mot-de-passe-de-test', $user->password))->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

        $this->artisan('lacrue:admin-user', ['email' => $user->email, '--delete' => true])->assertSuccessful();
        expect(User::count())->toBe(0);
    });
});
