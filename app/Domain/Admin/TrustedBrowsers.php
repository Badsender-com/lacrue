<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Models\TrustedBrowser;
use App\Models\User;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Navigateurs de confiance de l'administration (ADR 039). Après un second facteur réussi, la
 * personne peut faire confiance à son navigateur pendant N jours : un cookie porte un jeton
 * aléatoire (« numéro|secret », 256 bits de hasard), la base n'en garde que l'empreinte SHA-256,
 * liée au compte. Le mot de passe reste toujours demandé ; seul le second facteur est sauté.
 */
final class TrustedBrowsers
{
    public const COOKIE = 'lacrue_admin_browser';

    /** Au-delà, les plus anciens navigateurs du compte sont oubliés. */
    public const MAX_PER_USER = 10;

    public function days(): int
    {
        return max(0, (int) config('lacrue.admin_trusted_browsers.days'));
    }

    public function enabled(): bool
    {
        return $this->days() > 0;
    }

    /** Fait confiance à ce navigateur : enregistre l'empreinte et rend le cookie à poser. */
    public function trust(User $user, ?string $userAgent): Cookie
    {
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $browser = TrustedBrowser::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => self::hash($secret),
            'label' => self::label($userAgent),
            'expires_at' => now()->addDays($this->days()),
        ]);

        // Ménage : jetons expirés de tous les comptes, et au plus MAX_PER_USER par compte.
        TrustedBrowser::query()->where('expires_at', '<=', now())->delete();
        $keep = TrustedBrowser::query()->where('user_id', $user->getKey())->latest('id')->limit(self::MAX_PER_USER)->pluck('id');
        TrustedBrowser::query()->where('user_id', $user->getKey())->whereNotIn('id', $keep)->delete();

        return $this->cookie($browser->id.'|'.$secret, $browser->expires_at);
    }

    /** Ce cookie désigne-t-il un navigateur de confiance de ce compte, encore valable ? */
    public function recognizes(User $user, mixed $cookie): bool
    {
        $browser = $this->find($cookie);
        if ($browser === null || $browser->user_id !== $user->getKey()) {
            return false;
        }
        $browser->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    /** Numéro du navigateur de confiance désigné par ce cookie (quel que soit le compte), ou null. */
    public function current(mixed $cookie): ?int
    {
        return $this->find($cookie)?->id;
    }

    /** Oublie un navigateur de ce compte ; rend faux s'il n'existe pas ou appartient à un autre compte. */
    public function revoke(User $user, int $id): bool
    {
        return TrustedBrowser::query()->where('user_id', $user->getKey())->whereKey($id)->delete() > 0;
    }

    /** Oublie tous les navigateurs de ce compte (révocation, mot de passe ou second facteur changé). */
    public function revokeAll(User $user): int
    {
        return TrustedBrowser::query()->where('user_id', $user->getKey())->delete();
    }

    /** Cookie qui efface le jeton dans le navigateur. */
    public function forget(): Cookie
    {
        return $this->cookie('', Carbon::createFromTimestamp(1));
    }

    private function find(mixed $cookie): ?TrustedBrowser
    {
        if (! is_string($cookie) || preg_match('/\A([1-9][0-9]{0,18})\|([A-Za-z0-9_-]{43})\z/', $cookie, $m) !== 1) {
            return null;
        }
        $browser = TrustedBrowser::query()->whereKey((int) $m[1])->where('expires_at', '>', now())->first();

        // Comparaison à temps constant de l'empreinte.
        return $browser !== null && hash_equals($browser->token_hash, self::hash($m[2])) ? $browser : null;
    }

    private function cookie(string $value, \DateTimeInterface $expires): Cookie
    {
        // HttpOnly, Secure, SameSite=Strict, limité à /admin. Laravel le chiffre en plus (EncryptCookies).
        return new Cookie(self::COOKIE, $value, $expires, '/admin', null, true, true, false, Cookie::SAMESITE_STRICT);
    }

    private static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** Libellé grossier, pour reconnaître le navigateur dans la liste : ni version, ni adresse IP. */
    public static function label(?string $userAgent): string
    {
        $ua = (string) $userAgent;
        $browser = match (true) {
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navigateur',
        };
        $system = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $system === null ? $browser : "{$browser} · {$system}";
    }
}
