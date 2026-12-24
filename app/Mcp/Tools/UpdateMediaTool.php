<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Media\MediaEditor;
use App\Domain\Media\Organizations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update-media')]
#[Description('Modifie l’identité ou les liens d’un média : nom, site, pays, organisations dont il est membre, infolettre, Mastodon, logo (adresse d’une image, copiée, recadrée et entourée d’une marge par l’instance, puis affichée sur la fiche publique), favicon (icône du site, copiée pour la lettre), description publique, note de l’équipe (jamais publiée, ne nommez personne), ce qu’on veut dire au média et sa page de contact (prise de contact, jamais publiées), date du dernier contact, et le suivi interne des revues (jamais publié) : résultat de la vérification d’indépendance et sa date, date de la dernière revue de fiche, zones d’un média local (départements, provinces, cantons). Seuls les champs donnés changent. Sans apply=true, essai seulement.')]
final class UpdateMediaTool extends AdminTool
{
    public function handle(Request $request, MediaEditor $editor): Response
    {
        $request->validate(['media' => ['required']]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }
        if ($request->get('network') !== null) {
            return Response::error(self::NETWORK_REPLACED);
        }
        $changes = array_intersect_key(self::fields($request), array_flip(MediaEditor::FIELDS));
        if ($changes === []) {
            return Response::error('Aucun champ à modifier. Champs possibles : '.implode(', ', MediaEditor::FIELDS).'.');
        }

        return $this->write($request, fn () => $editor->update($media, $changes));
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->description('Identifiant ou slug.')->required(),
            'name' => $schema->string(),
            'website_url' => $schema->string(),
            'country' => $schema->string(),
            'organizations' => $schema->array()->items($schema->string())->max(Organizations::MAX)->nullable()->description('Organisations dont le média est membre (identifiants ou noms de reference-data), d’après leur site ou le sien ; publié sur sa fiche. La liste remplace la précédente : redonnez-la en entier ; vide ou null : aucune. Une organisation absente se crée d’abord avec save-organization.'),
            'has_newsletter' => $schema->boolean(),
            'newsletter_url' => $schema->string()->nullable(),
            'mastodon_url' => $schema->string()->nullable(),
            'donation_url' => $schema->string()->nullable()->description('Page pour faire un don au média.'),
            'subscription_url' => $schema->string()->nullable()->description('Page d’abonnement payant (numérique ou papier).'),
            'social_links' => $schema->array()->items($schema->string())->nullable()->description('Comptes sur les autres réseaux (Bluesky, YouTube, Instagram, Facebook…), adresses https ; la liste remplace la précédente. Le réseau se déduit de l’adresse.'),
            'logo_url' => $schema->string()->nullable()->description('Adresse http(s) d’une image JPEG, PNG, WebP ou GIF ; copiée par l’instance (jamais de SVG).'),
            'favicon_url' => $schema->string()->nullable()->description('Adresse http(s) de l’icône du site en PNG, JPEG, WebP ou GIF (de préférence apple-touch-icon, 180 px), ou un ICO qui contient un PNG (le plus grand est repris) ; jamais de SVG.'),
            'description' => $schema->string()->nullable()->description('300 caractères au plus.'),
            'team_note' => $schema->string()->nullable()->description('Interne ; ne nommez personne.'),
            'outreach_note' => $schema->string()->nullable()->description('Interne, jamais publié. Ce qu’on veut dire au média quand on lui écrira, le plus important d’abord (améliorations de son flux, lien cassé, point d’accroche…) ; texte prêt à reprendre, vouvoiement, ne nommez personne. Remplace le texte précédent.'),
            'contact_url' => $schema->string()->nullable()->description('Interne, jamais publié. Page de contact du média (adresse http(s)) ou adresse email générique qu’il publie lui-même (contact@…) ; jamais l’adresse d’une personne.'),
            'last_contacted_at' => $schema->string()->nullable()->description('AAAA-MM-JJ.'),
            'independence_status' => $schema->string()->enum(['ok', 'watch', 'alert'])->nullable()->description('Interne, jamais publié. Résultat de la vérification d’indépendance : ok (rien à signaler), watch (à surveiller), alert (alerte) ; null : pas encore vérifiée. Seulement après accord de l’équipe ; le détail (propriétaires, financement, sources) va dans team_note.'),
            'independence_checked_at' => $schema->string()->nullable()->description('Interne. Date de la vérification d’indépendance, AAAA-MM-JJ.'),
            'reviewed_at' => $schema->string()->nullable()->description('Interne. Date de la dernière revue de la fiche, AAAA-MM-JJ.'),
            'subdivisions' => $schema->array()->items($schema->string())->nullable()->description('Zones d’un média local, publiées sur sa fiche : codes ISO 3166-2 donnés par reference-data (FR-38 pour l’Isère, BE-WLG, CH-GE, QC-06) ; la liste remplace la précédente, vide ou null pour un média national. Un pays absent de reference-data s’ajoute d’abord à data/lieux.json (demandez à l’équipe).'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
