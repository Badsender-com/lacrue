<?php

declare(strict_types=1);

use App\Http\Middleware\MarkMcpSource;
use App\Mcp\Servers\AdminServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Middleware\CheckToken;

// Serveur MCP d'administration (ADR 015), pour Claude (claude.ai, Claude Desktop, Claude Code).
// Découverte OAuth et enregistrement des clients (RFC 7591), publics mais limités en débit ;
// l'autorisation elle-même passe par la connexion à l'administration, avec le second facteur.
Route::middleware('throttle:10,1')->group(function (): void {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp/admin', AdminServer::class)
    ->middleware(['auth:api', CheckToken::using('mcp:use'), 'throttle:mcp', MarkMcpSource::class]);
