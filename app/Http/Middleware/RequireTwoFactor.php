<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Second facteur obligatoire pour l'administration (ADR 010) : un compte qui ne l'a pas encore
 * confirmé ne voit que la page « Sécurité », où il l'active.
 */
final class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->two_factor_confirmed_at === null) {
            return redirect()->route('admin.security');
        }

        return $next($request);
    }
}
