<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Classification\DictionaryEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('change-dictionary-words')]
#[Description('Ajoute ou retire des racines de mots d’un thème, ou des mots exclus (exclude, unexclude : un mot exclu ne compte pour aucune racine du thème, par exemple « livreur » pour la racine « livre » de culture-et-idees ; même règle de début de mot que les racines), puis reclasse les articles des 30 derniers jours dont le titre, l’extrait ou l’adresse contient un des mots changés, et recalcule les thèmes suggérés des catégories en attente. L’essai (sans apply=true) dit combien d’articles changeraient de thème à cause de ce changement (articles_changed), avec des exemples ; already_out_of_date compte à part les articles classés avec un dictionnaire plus ancien, remis à jour en enregistrant : vérifiez qu’ils ont du sens avant d’enregistrer. Une racine courte (3 lettres ou moins) doit être un mot entier ; préférez des racines précises pour éviter les faux classements. Les changements sont publiés avec leur date (/la-regle/mots).')]
final class ChangeDictionaryWordsTool extends AdminTool
{
    public function handle(Request $request, DictionaryEditor $editor): Response
    {
        $data = $request->validate([
            'theme' => ['required', 'string', 'max:60'],
            'add' => ['nullable', 'array', 'max:30'],
            'add.*' => ['string', 'max:60'],
            'remove' => ['nullable', 'array', 'max:30'],
            'remove.*' => ['string', 'max:60'],
            'exclude' => ['nullable', 'array', 'max:30'],
            'exclude.*' => ['string', 'max:60'],
            'unexclude' => ['nullable', 'array', 'max:30'],
            'unexclude.*' => ['string', 'max:60'],
        ]);
        if (($data['add'] ?? []) === [] && ($data['remove'] ?? []) === [] && ($data['exclude'] ?? []) === [] && ($data['unexclude'] ?? []) === []) {
            return Response::error('Rien à ajouter ni à retirer.');
        }

        return $this->write(
            $request,
            fn (): array => $editor->change(
                $data['theme'],
                array_values($data['add'] ?? []),
                array_values($data['remove'] ?? []),
                array_values($data['exclude'] ?? []),
                array_values($data['unexclude'] ?? []),
            ),
            fn (array $r): array => $r + ['examples_note' => self::THIRD_PARTY],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'theme' => $schema->string()->description('Identifiant du thème (reference-data).')->required(),
            'add' => $schema->array()->items($schema->string())->description('Racines à ajouter (minuscules, sans accents de préférence).'),
            'remove' => $schema->array()->items($schema->string())->description('Racines à retirer.'),
            'exclude' => $schema->array()->items($schema->string())->description('Mots à exclure du thème : un seul mot chacun, qu’une racine du thème reconnaît (« livreur »).'),
            'unexclude' => $schema->array()->items($schema->string())->description('Mots qui ne sont plus exclus.'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
