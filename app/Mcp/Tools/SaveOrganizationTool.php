<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Media\Organizations;
use App\Models\Organization;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('save-organization')]
#[Description('Crée une organisation dont des médias sont membres (syndicat, coopérative, réseau…), ou modifie le nom ou le site d’une organisation existante (paramètre organization). Nom et site sont publics. Les médias s’y rattachent avec update-media (organizations). Vérifiez d’abord dans reference-data qu’elle n’existe pas. Sans apply=true, essai seulement.')]
final class SaveOrganizationTool extends AdminTool
{
    public function handle(Request $request, Organizations $organizations): Response
    {
        $request->validate(['organization' => ['nullable', 'string', 'max:255']]);
        $data = array_intersect_key($request->all(), ['name' => true, 'website_url' => true]);
        $value = $request->get('organization');
        $current = is_string($value) && trim($value) !== '' ? $organizations->find($value) : null;
        if ($current === null && is_string($value) && trim($value) !== '') {
            return Response::error('Organisation inconnue. Pour la créer, donnez name sans organization.');
        }
        if ($current !== null && $data === []) {
            return Response::error('Rien à modifier : donnez name ou website_url.');
        }

        return $this->write(
            $request,
            fn (): Organization => $current === null ? $organizations->create($data) : $organizations->update($current, $data),
            fn (Organization $o): array => ['slug' => $o->slug, 'name' => $o->name, 'website_url' => $o->website_url],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'organization' => $schema->string()->description('Identifiant ou nom de l’organisation à modifier ; absent pour en créer une.'),
            'name' => $schema->string()->description('Nom public, 100 caractères au plus.'),
            'website_url' => $schema->string()->nullable()->description('Site de l’organisation (http ou https).'),
            'apply' => $schema->boolean()->description('true pour enregistrer, après confirmation de la personne.')->default(false),
        ];
    }
}
