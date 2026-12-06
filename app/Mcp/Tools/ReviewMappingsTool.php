<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\MappingReview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('review-mappings')]
#[Description('Valide (avec un thème), écarte, ou met hors sélection des correspondances entre une catégorie d’un média et un thème (voir classification-gaps et media-mappings), puis reclasse les articles concernés. exclude (hors sélection) : la catégorie ne range rien et aucun article qui la porte n’entre dans une lettre (appels aux dons, annonces du média, contenus de marque). Sans apply=true, essai seulement.')]
final class ReviewMappingsTool extends AdminTool
{
    public function handle(Request $request, MappingReview $review, Dictionary $dictionary): Response
    {
        $data = $request->validate([
            'decisions' => ['required', 'array', 'min:1', 'max:50'],
            'decisions.*.mapping_id' => ['required', 'integer'],
            'decisions.*.action' => ['required', 'in:validate,ignore,exclude'],
            'decisions.*.theme' => ['nullable', 'required_if:decisions.*.action,validate', 'in:'.implode(',', array_keys($dictionary->themeLabels()))],
        ]);
        $decisions = [];
        foreach ($data['decisions'] as $decision) {
            $decisions[(int) $decision['mapping_id']] = ['action' => $decision['action'], 'theme' => $decision['theme'] ?? null];
        }

        return $this->write($request, fn (): array => $review->apply($decisions), fn (array $r): array => $r);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'decisions' => $schema->array()->max(50)->items($schema->object([
                'mapping_id' => $schema->integer()->required(),
                'action' => $schema->string()->enum(['validate', 'ignore', 'exclude'])->description('validate : range dans le thème ; ignore : ne compte pas ; exclude : hors sélection, ses articles n’entrent jamais dans une lettre.')->required(),
                'theme' => $schema->string()->description('Thème, pour validate.'),
            ]))->required(),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
