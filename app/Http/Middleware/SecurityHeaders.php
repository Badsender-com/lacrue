<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité de toutes les pages (site public et administration). Politique de
 * contenu stricte : rien d'extérieur, scripts en ligne autorisés par un nonce propre à chaque
 * réponse (`$cspNonce` dans les vues) ; styles en ligne permis (attributs style des gabarits).
 * Une page qui fixe déjà un en-tête (référent du centre de préférences) garde le sien.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        View::share('cspNonce', $nonce);

        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                'form-action '.$this->formAction($request),
                "frame-ancestors 'none'",
            ]),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        // L'écran d'autorisation de Passport ne pose que frame-ancestors : notre politique, plus stricte, la remplace.
        if ($request->routeIs('passport.authorizations.authorize')) {
            $response->headers->remove('Content-Security-Policy');
        }
        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    /**
     * Écran d'autorisation OAuth du serveur MCP : « Autoriser » renvoie (par redirection) vers le client,
     * et les navigateurs appliquent form-action à cette redirection. On n'y permet que les adresses de
     * retour acceptées à l'enregistrement des clients (config/mcp.php), et seulement sur cette page.
     */
    private function formAction(Request $request): string
    {
        if (! $request->routeIs('passport.authorizations.authorize')) {
            return "'self'";
        }
        $sources = ["'self'"];
        foreach ((array) config('mcp.redirect_domains') as $domain) {
            $parts = parse_url((string) $domain);
            if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || preg_match('/^[a-z0-9.-]+$/i', $parts['host']) !== 1) {
                continue;
            }
            $local = in_array($parts['host'], ['localhost', '127.0.0.1'], true);
            $sources[] = $parts['scheme'].'://'.$parts['host'].($local ? ':*' : '');
        }

        return implode(' ', array_unique($sources));
    }
}
