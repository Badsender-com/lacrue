<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Media\MediaEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('set-media-status')]
#[Description('Écarte un média (il sort des lettres, de la liste publique, et sa fiche n’est plus publiée ; la raison reste interne, dans l’administration et l’export des médias), ou rend la décision au diagnostic (repris, ou pas encore repris). Demandez toujours la raison à la personne. Sans apply=true, essai seulement.')]
#[IsDestructive]
final class SetMediaStatusTool extends AdminTool
{
    public function handle(Request $request, MediaEditor $editor): Response
    {
        $data = $request->validate([
            'media' => ['required'],
            'action' => ['required', 'in:exclude,reinstate'],
            'reason' => ['required_if:action,exclude', 'nullable', 'string', 'max:1000'],
        ]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }

        return $this->write($request, fn () => $data['action'] === 'exclude' ? $editor->exclude($media, (string) $data['reason']) : $editor->reinstate($media));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->required(),
            'action' => $schema->string()->enum(['exclude', 'reinstate'])->required(),
            'reason' => $schema->string()->description('Raison de l’écart, obligatoire pour exclude ; interne (administration, export des médias).'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
