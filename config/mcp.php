<?php

declare(strict_types=1);

/*
 * Serveur MCP d'administration (ADR 015). Seuls Claude (claude.ai, Claude Desktop) et un client
 * local (Claude Code, sur http://localhost) peuvent s'enregistrer comme client OAuth.
 */
return [

    // Adresses de retour OAuth permises aux clients qui s'enregistrent (RFC 7591).
    'redirect_domains' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'MCP_REDIRECT_DOMAINS',
        'https://claude.ai,https://claude.com,http://localhost,http://127.0.0.1',
    ))))),

    // Aucun schéma privé (claude://, cursor://…) : pas de client natif hors de ceux ci-dessus.
    'custom_schemes' => [],

    // Émetteur OAuth : l'adresse publique de l'instance.
    'authorization_server' => null,

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],

    // L'instance ne se connecte à aucun serveur MCP extérieur.
    'clients' => [],

];
