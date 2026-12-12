<?php

declare(strict_types=1);

use App\Domain\Admin\TrustedBrowsers;
use App\Models\TrustedBrowser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Cookie;

uses(RefreshDatabase::class);

const TRUST_PASSWORD = 'mot-de-passe-de-test';

/** Connexion complète avec le second facteur, case cochée ; rend la valeur du cookie posé. */
function trustThisBrowser(User $user): string
{
    test()->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD])->assertRedirect('/admin/two-factor-challenge');
    $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
    $response = test()->post('/admin/two-factor-challenge', ['code' => $code, 'trust_browser' => '1'])->assertRedirect('/admin');
    $cookie = $response->getCookie(TrustedBrowsers::COOKIE);
    expect($cookie)->toBeInstanceOf(Cookie::class);
    test()->post('/admin/logout');
    test()->assertGuest();

    return (string) $cookie?->getValue();
}

/** Nouvelle connexion depuis un navigateur qui présente ce cookie. */
function loginWithCookie(User $user, ?string $cookie, string $password = TRUST_PASSWORD): TestResponse
{
    $request = test();
    if ($cookie !== null) {
        $request = $request->withCookie(TrustedBrowsers::COOKIE, $cookie);
    }

    return $request->post('/admin/login', ['email' => $user->email, 'password' => $password]);
}

describe('la case « Faire confiance à ce navigateur »', function (): void {
    it('est proposée sous le code, avec la durée réglée', function (): void {
        $user = adminUser();
        $this->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD]);

        $this->get('/admin/two-factor-challenge')->assertOk()
            ->assertSee('name="trust_browser"', false)
            ->assertSee('Faire confiance à ce navigateur pendant 30 jours');
    });

    it('n’existe pas quand la durée vaut 0', function (): void {
        config(['lacrue.admin_trusted_browsers.days' => 0]);
        $user = adminUser();
        $this->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD]);

        $this->get('/admin/two-factor-challenge')->assertOk()->assertDontSee('trust_browser');
    });

    it('pose un cookie sûr, limité à /admin, et ne garde que l’empreinte du jeton', function (): void {
        $user = adminUser();
        $this->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD]);
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

        $response = $this->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0')
            ->post('/admin/two-factor-challenge', ['code' => $code, 'trust_browser' => '1']);

        $raw = $response->getCookie(TrustedBrowsers::COOKIE, decrypt: false);
        expect($raw)->not->toBeNull()
            ->and($raw->isHttpOnly())->toBeTrue()
            ->and($raw->isSecure())->toBeTrue()
            ->and($raw->getSameSite())->toBe(Cookie::SAMESITE_STRICT)
            ->and($raw->getPath())->toBe('/admin')
            ->and($raw->getExpiresTime())->toBeGreaterThan(now()->addDays(29)->getTimestamp())
            ->and($raw->getExpiresTime())->toBeLessThanOrEqual(now()->addDays(30)->getTimestamp() + 5);

        $value = (string) $response->getCookie(TrustedBrowsers::COOKIE)?->getValue();
        [$id, $secret] = explode('|', $value);
        $browser = TrustedBrowser::sole();
        expect($browser->id)->toBe((int) $id)
            ->and($browser->user_id)->toBe($user->id)
            ->and($browser->token_hash)->toBe(hash('sha256', $secret))
            ->and($browser->token_hash)->not->toContain($secret)
            ->and($browser->label)->toBe('Firefox · Linux')
            ->and(strlen($secret))->toBe(43);
    });

    it('ne pose rien si la case n’est pas cochée', function (): void {
        $user = adminUser();
        $this->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD]);
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

        $this->post('/admin/two-factor-challenge', ['code' => $code])->assertRedirect('/admin')->assertCookieMissing(TrustedBrowsers::COOKIE);
        expect(TrustedBrowser::count())->toBe(0);
    });

    it('ne pose rien après un mauvais code', function (): void {
        $user = adminUser();
        $this->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD]);

        $this->post('/admin/two-factor-challenge', ['code' => '000000', 'trust_browser' => '1'])->assertCookieMissing(TrustedBrowsers::COOKIE);
        expect(TrustedBrowser::count())->toBe(0);
        $this->assertGuest();
    });
});

describe('à la connexion suivante', function (): void {
    it('demande le second facteur sans cookie', function (): void {
        $user = adminUser();
        trustThisBrowser($user);

        loginWithCookie($user, null)->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
    });

    it('saute le second facteur avec un cookie valable de ce compte', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);

        loginWithCookie($user, $cookie)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->get('/admin/flux')->assertOk();
        expect(TrustedBrowser::sole()->last_used_at)->not->toBeNull();
    });

    it('demande toujours le mot de passe', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);

        loginWithCookie($user, $cookie, 'faux')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/admin/login', ['email' => $user->email])->assertSessionHasErrors('password');
        $this->assertGuest();
    });

    it('garde la limite d’essais de connexion', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);
        foreach (range(1, 5) as $i) {
            loginWithCookie($user, $cookie, 'faux');
        }

        loginWithCookie($user, $cookie)->assertStatus(429);
        $this->assertGuest();
    });

    it('refuse un cookie expiré', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);

        $this->travel(31)->days();
        loginWithCookie($user, $cookie)->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
    });

    it('refuse un cookie falsifié', function (string $forged): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);
        [$id] = explode('|', $cookie);
        $forged = str_replace('{id}', $id, $forged);

        loginWithCookie($user, $forged)->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
    })->with([
        'autre secret' => '{id}|'.str_repeat('A', 43),
        'secret tronqué' => '{id}|abc',
        'numéro seul' => '{id}',
        'n’importe quoi' => 'n-importe-quoi',
        'vide' => '',
    ]);

    it('refuse un cookie non chiffré par l’instance', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);

        $this->withUnencryptedCookie(TrustedBrowsers::COOKIE, $cookie)
            ->post('/admin/login', ['email' => $user->email, 'password' => TRUST_PASSWORD])
            ->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
    });

    it('refuse le cookie d’un autre compte', function (): void {
        $alice = adminUser();
        $bob = adminUser();
        $cookie = trustThisBrowser($alice);

        loginWithCookie($bob, $cookie)->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
    });

    it('ignore le cookie quand la durée vaut 0', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);
        config(['lacrue.admin_trusted_browsers.days' => 0]);

        loginWithCookie($user, $cookie)->assertRedirect('/admin/two-factor-challenge');
    });
});

describe('les révocations', function (): void {
    it('liste les navigateurs dans « Sécurité » et en oublie un', function (): void {
        $user = adminUser();
        $cookie = trustThisBrowser($user);
        $browser = TrustedBrowser::sole();

        loginWithCookie($user, $cookie)->assertRedirect('/admin');
        $this->withCookie(TrustedBrowsers::COOKIE, $cookie)->get('/admin/securite')->assertOk()
            ->assertSee('Navigateurs de confiance')
            ->assertSee('(ce navigateur)');

        $this->withCookie(TrustedBrowsers::COOKIE, $cookie)->post("/admin/securite/navigateurs/{$browser->id}")
            ->assertRedirect('/admin/securite')
            ->assertCookieExpired(TrustedBrowsers::COOKIE);
        expect(TrustedBrowser::count())->toBe(0);

        $this->post('/admin/logout');
        loginWithCookie($user, $cookie)->assertRedirect('/admin/two-factor-challenge');
    });

    it('n’oublie pas le navigateur d’un autre compte', function (): void {
        $alice = adminUser();
        trustThisBrowser($alice);
        $browser = TrustedBrowser::sole();

        $this->actingAs(adminUser())->post("/admin/securite/navigateurs/{$browser->id}")->assertNotFound();
        expect(TrustedBrowser::count())->toBe(1);
    });

    it('oublie tous les navigateurs du compte, pas ceux des autres', function (): void {
        $user = adminUser();
        $other = adminUser();
        $cookie = trustThisBrowser($user);
        // Un code TOTP ne sert qu'une fois : le second navigateur et celui de l'autre compte passent par le service.
        app(TrustedBrowsers::class)->trust($user, null);
        app(TrustedBrowsers::class)->trust($other, null);

        $this->actingAs($user)->post('/admin/securite/navigateurs')->assertRedirect('/admin/securite')->assertCookieExpired(TrustedBrowsers::COOKIE);
        expect($user->trustedBrowsers()->count())->toBe(0)->and($other->trustedBrowsers()->count())->toBe(1);

        $this->post('/admin/logout');
        loginWithCookie($user, $cookie)->assertRedirect('/admin/two-factor-challenge');
    });

    it('oublie les navigateurs quand le mot de passe change', function (): void {
        $user = adminUser();
        trustThisBrowser($user);

        $this->actingAs($user)->put('/admin/user/password', ['current_password' => TRUST_PASSWORD, 'password' => 'un-nouveau-mot-de-passe-long', 'password_confirmation' => 'un-nouveau-mot-de-passe-long'])->assertSessionHasNoErrors();
        expect(TrustedBrowser::count())->toBe(0);
    });

    it('oublie les navigateurs quand le second facteur est désactivé', function (): void {
        $user = adminUser();
        trustThisBrowser($user);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete('/admin/user/two-factor-authentication');
        expect(TrustedBrowser::count())->toBe(0);
    });

    it('oublie les navigateurs à chaque réinitialisation par la commande', function (string $option): void {
        $user = adminUser();
        trustThisBrowser($user);

        $this->artisan('lacrue:admin-user', array_filter(['email' => $user->email, $option => $option === '' ? null : true]))->assertSuccessful();
        expect(TrustedBrowser::count())->toBe(0);
    })->with(['mot de passe' => '', 'second facteur' => '--reset-2fa', 'suppression' => '--delete']);

    it('garde au plus dix navigateurs par compte', function (): void {
        $user = adminUser();
        foreach (range(1, TrustedBrowsers::MAX_PER_USER + 2) as $i) {
            app(TrustedBrowsers::class)->trust($user, null);
        }

        expect($user->trustedBrowsers()->count())->toBe(TrustedBrowsers::MAX_PER_USER);
    });
});

it('donne un libellé grossier du navigateur, sans version', function (?string $ua, string $label): void {
    expect(TrustedBrowsers::label($ua))->toBe($label);
})->with([
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15', 'Safari · macOS'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36 Edg/140.0', 'Edge · Windows'],
    ['Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36', 'Chrome · Android'],
    [null, 'Navigateur'],
]);
