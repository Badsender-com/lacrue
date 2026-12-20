<?php

declare(strict_types=1);

use App\Http\Middleware\RedirectWww;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ValidateSignature;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Derrière le répartiteur de charge (Clever Cloud) : schéma https et IP réelle,
        // indispensables aux URL signées (désinscription) et à la limite par IP. Seuls ces deux
        // en-têtes sont crus : X-Forwarded-Host et X-Forwarded-Prefix, qu'un client peut envoyer,
        // ne changent pas les adresses que l'application écrit.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        // Une seule adresse (www vers le domaine principal) et en-têtes de sécurité partout.
        $middleware->prepend(RedirectWww::class);
        $middleware->append(SecurityHeaders::class);

        // Signature vérifiée avant la recherche de l'abonné : un lien modifié ne dit pas si un numéro existe.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ValidateSignature::class);

        // Administration : un visiteur non connecté est envoyé vers la connexion (Fortify, /admin/login).
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Lien signé modifié ou expiré (lettre de bienvenue, désinscription) : une page claire.
        $exceptions->render(fn (InvalidSignatureException $e) => response()->view('public.link-expired', [], 403));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
