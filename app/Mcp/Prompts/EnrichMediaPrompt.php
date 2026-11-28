<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('enrichir-un-media')]
#[Description('Compléter la fiche d’un média : thèmes, région, statut payant, infolettre, Mastodon, description, flux de podcast ou de vidéo.')]
final class EnrichMediaPrompt extends Prompt
{
    /** @return array<int, Argument> */
    public function arguments(): array
    {
        return [new Argument(name: 'media', description: 'Nom, slug ou identifiant du média. Vide : les médias à qui il manque le plus.', required: false)];
    }

    public function handle(Request $request): Response
    {
        $media = trim((string) $request->get('media', ''));
        $target = $media === '' ? 'Cherchez d’abord, avec search-media et missing=theme, puis region, paywall, newsletter, les médias repris à qui il manque le plus de réglages, et proposez-en cinq.' : "Le média : « {$media} ». Retrouvez-le avec search-media puis get-media.";

        return Response::text(<<<TXT
{$target}

Pour chaque média :
1. Lisez sa fiche (get-media) et ses derniers titres.
2. Visitez son site pour vérifier : est-il local (quelle région, d'après reference-data) ? Payant, en partie, ou libre ? A-t-il une infolettre (adresse de la page d'inscription), un compte Mastodon, un flux de podcast ou de vidéo distinct ?
3. Proposez une description de 300 caractères au plus, neutre et factuelle.
4. Préparez les changements avec set-media-settings, update-media et add-feed (test-feed d'abord), sans apply.
5. Montrez le tout à la personne dans un tableau « avant / après », avec la source de chaque information. N'enregistrez (apply=true) que ce qu'elle confirme.
TXT);
    }
}
