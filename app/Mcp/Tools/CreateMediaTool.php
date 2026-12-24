<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Media\MediaEditor;
use App\Domain\Media\Organizations;
use App\Models\Media;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('create-media')]
#[Description('Ajoute un média indépendant, avec ses thèmes par défaut (deux au plus), sa région s’il est local, son statut payant, ses liens et ses flux. Testez d’abord chaque flux avec test-feed. Sans apply=true, rien n’est enregistré : montrez le résultat et demandez confirmation.')]
final class CreateMediaTool extends AdminTool
{
    public function handle(Request $request, MediaEditor $editor): Response
    {
        if ($request->get('network') !== null) {
            return Response::error(self::NETWORK_REPLACED);
        }
        $data = self::fields($request);
        unset($data['apply']);

        return $this->write($request, fn (): Media => $editor->create($data), fn (Media $m): array => [
            'id' => $m->id, 'slug' => $m->slug, 'name' => $m->name, 'status' => $m->follow_status?->value,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nom du média.')->required(),
            'website_url' => $schema->string()->description('Site du média (https://…).')->required(),
            'country' => $schema->string()->description('Code pays (voir reference-data).')->default('FR'),
            'region' => $schema->string()->description('Région d’un média local (voir reference-data) ; vide pour un média national.'),
            'themes' => $schema->array()->items($schema->string())->max(2)->description('Thèmes par défaut, le principal d’abord.'),
            'paywall_status' => $schema->string()->enum(['free', 'mixed', 'paid']),
            'newsletter_url' => $schema->string()->description('Page d’inscription à son infolettre.'),
            'mastodon_url' => $schema->string()->description('Compte Mastodon (https://instance/@compte).'),
            'donation_url' => $schema->string()->description('Page pour faire un don au média.'),
            'subscription_url' => $schema->string()->description('Page d’abonnement payant (numérique ou papier).'),
            'social_links' => $schema->array()->items($schema->string())->max(10)->description('Comptes sur les autres réseaux (Bluesky, YouTube, Instagram, Facebook…), adresses https ; le réseau se déduit de l’adresse.'),
            'description' => $schema->string()->description('Présentation publique, 300 caractères au plus, ton neutre.'),
            'organizations' => $schema->array()->items($schema->string())->max(Organizations::MAX)->description('Organisations dont le média est membre (identifiants ou noms de reference-data), d’après leur site ou le sien ; publié sur sa fiche. Une organisation absente se crée d’abord avec save-organization.'),
            'feeds' => $schema->array()->max(5)->items($schema->object([
                'url' => $schema->string()->required(),
                'format' => $schema->string()->enum(['article', 'podcast', 'video', 'magazine']),
            ]))->description('Flux : le principal d’abord, puis par exemple un flux de podcast.'),
            'apply' => $schema->boolean()->description('true pour enregistrer, après confirmation de la personne.')->default(false),
        ];
    }
}
