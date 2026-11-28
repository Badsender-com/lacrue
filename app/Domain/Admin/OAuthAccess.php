<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Models\User;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

/**
 * Accès des clients MCP d'un compte (ADR 015) : retrait d'un client, ou de tous après un changement
 * de mot de passe ou de second facteur (un jeton volé ne survit pas à ce changement).
 */
final class OAuthAccess
{
    public function __construct(private readonly AdminJournal $journal) {}

    /** @return int jetons révoqués */
    public function revoke(User $user, ?string $clientId = null, string $reason = 'mcp.revoke', ?string $label = null): int
    {
        $tokens = Token::query()->where('user_id', $user->getKey())->where('revoked', false)
            ->when($clientId !== null, fn ($q) => $q->where('client_id', $clientId))
            ->get();
        foreach ($tokens as $token) {
            $token->revoke();
            RefreshToken::query()->where('access_token_id', $token->getKey())->update(['revoked' => true]);
        }
        if ($tokens->isNotEmpty()) {
            $this->journal->record($reason, 'oauth_client', null, $label ?? ($clientId === null ? 'tous les clients' : $clientId), ['tokens' => $tokens->count()], ['tokens' => 0]);
        }

        return $tokens->count();
    }
}
