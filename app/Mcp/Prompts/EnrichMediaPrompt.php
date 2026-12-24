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
#[Description('Compléter ou revoir la fiche d’un média : thèmes, région, statut payant, infolettre, dons, abonnement, Mastodon et autres réseaux, logo, favicon, description, flux de podcast ou de vidéo, catégories en attente.')]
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
2. Visitez son site pour vérifier : est-il local (quelle région, d'après reference-data) ? Payant, en partie, ou libre (ouvrez trois articles récents) ? A-t-il une infolettre, une page de dons, une page d'abonnement, un compte Mastodon, d'autres réseaux (Bluesky, Instagram, YouTube, SoundCloud...), un flux de podcast ou de vidéo distinct ? De quelles organisations est-il membre (organizations de reference-data), d'après leur liste de membres ou son propre site ?
3. Logo et favicon : une image JPEG, PNG, WebP ou GIF du site (jamais de SVG), sinon Wikipédia ; favicon : l'apple-touch-icon de préférence.
4. Proposez une description de 300 caractères au plus, neutre et factuelle, si elle manque ou ne va pas.
5. Catégories en attente (media-mappings) : proposez de valider celles qui désignent un sujet, avec le bon thème, et d'écarter les catégories de forme (Entretien, Témoignage) ou trop vagues.
6. Préparez les changements avec update-media, set-media-settings, add-feed (test-feed d'abord), update-feed et review-mappings, sans apply.
7. Montrez le tout à la personne dans un tableau « avant / après », avec la source de chaque information. N'enregistrez (apply=true) que ce qu'elle confirme.
TXT);
    }
}
