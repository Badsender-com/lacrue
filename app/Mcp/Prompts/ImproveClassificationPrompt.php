<?php

declare(strict_types=1);

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;

#[Name('ameliorer-le-classement')]
#[Description('Trouver les articles mal rangés ou sans thème, et proposer des racines de mots ou des correspondances de catégories.')]
final class ImproveClassificationPrompt extends Prompt
{
    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
1. Lisez classification-gaps : articles récents sans thème et catégories en attente.
2. Regroupez les articles sans thème par sujet. Pour chaque groupe, proposez une ou deux racines précises (dictionary avec text pour vérifier ce qu'elles reconnaîtraient) dans le bon thème.
3. Essayez chaque changement avec change-dictionary-words sans apply : regardez le nombre d'articles qui changeraient et les exemples. Écartez une racine qui range des articles à tort.
4. Pour les catégories en attente, proposez de valider (avec un thème) ou d'écarter, avec review-mappings sans apply. Une catégorie dont les éléments ne sont pas des articles (appels aux dons, annonces du média, contenus de marque) se met hors sélection (action exclude) : ses articles n'entrent jamais dans une lettre.
5. Présentez le tout à la personne, avec les exemples, et n'enregistrez qu'avec son accord.
TXT);
    }
}
