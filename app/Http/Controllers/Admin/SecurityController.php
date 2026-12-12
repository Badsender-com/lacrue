<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\OAuthAccess;
use App\Domain\Admin\TrustedBrowsers;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

/** Sécurité du compte (ADR 010) : second facteur à activer et confirmer, codes de secours, mot de passe, navigateurs de confiance (ADR 039). */
final class SecurityController extends Controller
{
    public function __invoke(Request $request, TrustedBrowsers $browsers): View
    {
        /** @var User $user */
        $user = $request->user();

        // Après la confirmation du mot de passe demandée par « Activer », revenir ici
        // (sans cela, Fortify revient à la page précédente, parfois la page d'accueil publique).
        $request->session()->put('url.intended', route('admin.security'));
        $enabled = $user->two_factor_secret !== null;

        return view('admin.security', [
            'user' => $user,
            'enabled' => $enabled,
            'confirmed' => $user->two_factor_confirmed_at !== null,
            // QR code et clé seulement tant que l'activation n'est pas confirmée.
            'qrCode' => $enabled && $user->two_factor_confirmed_at === null ? $user->twoFactorQrCodeSvg() : null,
            'secret' => $enabled && $user->two_factor_confirmed_at === null ? decrypt((string) $user->two_factor_secret) : null,
            // Codes de secours : affichés une fois, juste après la confirmation ou un renouvellement.
            'recoveryCodes' => in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true) ? $user->recoveryCodes() : null,
            // Serveur MCP (ADR 015) : clients autorisés par ce compte, avec un jeton encore valable.
            'mcpUrl' => url('/mcp/admin'),
            'mcpClients' => Token::query()->with('client')
                ->where('user_id', $user->getKey())->where('revoked', false)
                ->get()
                ->groupBy('client_id')
                ->map(fn ($tokens) => ['client' => $tokens->first()?->client, 'last' => $tokens->max('created_at')])
                ->values(),
            // Navigateurs de confiance (ADR 039) : encore valables, le plus récent d'abord.
            'trustDays' => $browsers->days(),
            'trustedBrowsers' => $user->trustedBrowsers()->where('expires_at', '>', now())->latest('id')->get(),
            'currentBrowser' => $browsers->current($request->cookie(TrustedBrowsers::COOKIE)),
        ]);
    }

    /** Retire l'accès d'un client MCP : ses jetons et leurs jetons de renouvellement sont révoqués. */
    public function revoke(Request $request, string $client, OAuthAccess $access): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $name = (string) (Client::find($client)->name ?? $client);
        $access->revoke($user, $client, label: $name);

        return redirect()->route('admin.security')->with('status', "Accès de {$name} retiré.");
    }

    /** Oublie un navigateur de confiance du compte : le second facteur y sera de nouveau demandé. */
    public function forgetBrowser(Request $request, int $browser, TrustedBrowsers $browsers): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($browsers->revoke($user, $browser), 404);

        $response = redirect()->route('admin.security')->with('status', 'Ce navigateur n’est plus de confiance.');
        if ($browsers->current($request->cookie(TrustedBrowsers::COOKIE)) === null) {
            $response->withCookie($browsers->forget());
        }

        return $response;
    }

    /** Oublie tous les navigateurs de confiance du compte, celui-ci compris. */
    public function forgetAllBrowsers(Request $request, TrustedBrowsers $browsers): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $browsers->revokeAll($user);

        return redirect()->route('admin.security')
            ->with('status', 'Plus aucun navigateur de confiance : le second facteur sera demandé à chaque connexion.')
            ->withCookie($browsers->forget());
    }
}
