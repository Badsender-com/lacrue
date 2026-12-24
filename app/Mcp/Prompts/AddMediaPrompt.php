<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('ajouter-un-media')]
#[Description('Ajouter un média indépendant à l’instance, de son site à ses flux et ses thèmes.')]
final class AddMediaPrompt extends Prompt
{
    /** @return array<int, Argument> */
    public function arguments(): array
    {
        return [new Argument(name: 'site', description: 'Adresse du site du média.', required: true)];
    }

    public function handle(Request $request): Response
    {
        $site = trim((string) $request->get('site', ''));

        return Response::text(<<<TXT
Ajoutons le média dont le site est : {$site}

1. Vérifiez qu'il n'existe pas déjà (search-media avec le nom et le domaine).
2. Visitez le site : nom exact, pays, région s'il est local, payant ou non, page d'inscription à l'infolettre, compte Mastodon, organisations dont il se dit membre (parmi reference-data). Cherchez son flux RSS ou Atom (lien dans l'en-tête des pages, /feed, /rss) et un éventuel flux de podcast.
3. Testez chaque flux avec test-feed : il doit être lisible et vivant.
4. Choisissez un ou deux thèmes par défaut parmi reference-data, d'après les derniers titres.
5. Préparez create-media sans apply, montrez le résultat à la personne, et n'enregistrez qu'avec son accord.
6. Dites-lui ensuite le statut du média (repris si son flux est lu, sinon pas encore repris) et le lien de sa fiche publique.
TXT);
    }
}
