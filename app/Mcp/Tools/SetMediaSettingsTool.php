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

#[Name('set-media-settings')]
#[Description('Règle les thèmes par défaut (deux au plus, le principal d’abord ; seul le principal range un article qu’aucun mot ne range), le statut payant, la région d’un média et s’il ne traite qu’un sujet (single_subject : son thème principal est toujours gardé), puis reclasse ses articles. Un champ absent ne change pas ; region vide : média national. Sans apply=true, essai seulement.')]
final class SetMediaSettingsTool extends AdminTool
{
    public function handle(Request $request, MediaEditor $editor): Response
    {
        $data = $request->validate([
            'media' => ['required'],
            'themes' => ['nullable', 'array', 'max:2'],
            'themes.*' => ['string'],
            'paywall_status' => ['nullable', 'in:free,mixed,paid,none'],
            'region' => ['nullable', 'string', 'max:60'],
            // « true » ou « false » en texte aussi : un client dont le schéma de l'outil date d'avant ce champ l'envoie ainsi.
            'single_subject' => ['nullable', 'in:true,false,1,0'],
        ]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }
        $all = $request->all();
        $paywall = array_key_exists('paywall_status', $all) ? (($data['paywall_status'] ?? 'none') === 'none' ? null : $data['paywall_status']) : '';
        $region = array_key_exists('region', $all) ? (($data['region'] ?? '') === '' ? null : $data['region']) : '';
        if ($region !== '' && $region !== null && ! array_key_exists($region, (array) config('lacrue.regions'))) {
            return Response::error('Région inconnue. Voir reference-data.');
        }

        return $this->write($request, fn (): array => $editor->settings($media, $data['themes'] ?? null, $paywall, $region, isset($data['single_subject']) ? filter_var($data['single_subject'], FILTER_VALIDATE_BOOLEAN) : null), fn (array $r): array => $r);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->description('Identifiant ou slug.')->required(),
            'themes' => $schema->array()->items($schema->string())->max(2)->description('Identifiants de thèmes (reference-data).'),
            'paywall_status' => $schema->string()->enum(['free', 'mixed', 'paid', 'none'])->description('none : non renseigné.'),
            'region' => $schema->string()->description('Identifiant de région ; chaîne vide pour un média national.'),
            'single_subject' => $schema->boolean()->description('Média sur un seul sujet (santé, féminismes…) : son thème principal est toujours gardé, avec au plus un thème trouvé par les mots (ADR 043).'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
