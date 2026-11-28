<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Admin\AdminJournal;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Token;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serveur MCP : les modifications passent au journal avec la source « mcp » ; un compte sans second
 * facteur confirmé est refusé (le jeton aurait été obtenu avant, ou le second facteur retiré depuis).
 */
final class MarkMcpSource
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->two_factor_confirmed_at === null) {
            return response()->json(['error' => 'Compte sans second facteur confirmé.'], 403);
        }
        // Un jeton obtenu avant la confirmation du second facteur ne sert pas.
        $token = $user->token();
        $id = $token instanceof AccessToken ? $token->oauth_access_token_id : null;
        $created = $id === null ? null : Token::query()->whereKey($id)->value('created_at');
        if ($created !== null && Carbon::parse($created)->lt($user->two_factor_confirmed_at)) {
            return response()->json(['error' => 'Jeton antérieur au second facteur : reconnectez Claude.'], 403);
        }
        Context::add(AdminJournal::SOURCE_CONTEXT, 'mcp');

        return $next($request);
    }
}
