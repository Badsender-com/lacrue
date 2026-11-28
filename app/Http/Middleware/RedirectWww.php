<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** www.<domaine> renvoie vers le domaine principal (APP_URL), en gardant le chemin : une seule adresse. */
final class RedirectWww
{
    public function handle(Request $request, Closure $next): Response
    {
        $main = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($main !== '' && strtolower($request->getHost()) === 'www.'.strtolower($main)) {
            return redirect()->to(rtrim((string) config('app.url'), '/').$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
