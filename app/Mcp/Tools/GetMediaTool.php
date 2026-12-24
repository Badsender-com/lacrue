<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Feeds\Diagnostic\DiagnosticPresenter;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Domain\Images\ImagePurpose;
use App\Domain\Images\ImageUrls;
use App\Domain\Media\SocialLinks;
use App\Domain\Media\Subdivisions;
use App\Domain\Media\UnfollowedChannels;
use App\Domain\Reputation\ListedDomains;
use App\Models\Article;
use App\Models\CategoryMapping;
use App\Models\Feed;
use App\Models\ImageCopy;
use App\Models\Organization;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-media')]
#[Description('Fiche complète d’un média : identité, date d’ajout dans l’instance, réglages, organisations dont il est membre, thèmes, région, logo et favicon (état de la copie), flux (adresse, format, état de collecte), diagnostic, suivi interne des revues (indépendance, dernière revue ; jamais publié), catégories par statut et derniers titres collectés. Identifiant numérique ou slug.')]
#[IsReadOnly]
final class GetMediaTool extends AdminTool
{
    public function handle(Request $request, MediaDiagnostic $diagnostic, DiagnosticPresenter $presenter): Response
    {
        $request->validate(['media' => ['required']]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }
        $media->load(['organizations', 'feeds' => fn ($q) => $q->orderBy('id'), 'themes' => fn ($q) => $q->orderBy('rank')]);
        $result = $diagnostic->diagnose($media);
        $reason = $result->mainReason === null ? null : $presenter->criterion($result->mainReason);

        return $this->json([
            'id' => $media->id,
            'slug' => $media->slug,
            'name' => $media->name,
            'website_url' => $media->website_url,
            'public_page' => route('media.show', $media),
            'country' => $media->country,
            'region' => $media->region,
            'subdivisions' => array_map(static fn (string $code): array => ['code' => $code, 'label' => app(Subdivisions::class)->labels([$code])[0]], $media->subdivisions ?? []),
            // Organisations dont le média est membre, publiées sur sa fiche (ADR 050).
            'organizations' => $media->organizations->map(fn (Organization $o): array => ['slug' => $o->slug, 'name' => $o->name, 'website_url' => $o->website_url])->values()->all(),
            'themes' => $media->themes->pluck('theme')->all(),
            'paywall_status' => $media->paywall_status?->value,
            'single_subject' => (bool) $media->single_subject,
            'has_newsletter' => $media->has_newsletter,
            'newsletter_url' => $media->newsletter_url,
            'mastodon_url' => $media->mastodon_url,
            'donation_url' => $media->donation_url,
            'subscription_url' => $media->subscription_url,
            'social_links' => array_map(static fn (string $url): array => ['network' => SocialLinks::label($url), 'url' => $url], SocialLinks::clean($media->social_links ?? [])),
            // Chaînes vidéo ou audio des réseaux qu'aucun flux ne lit (suivi interne, UnfollowedChannels).
            'unfollowed_channels' => UnfollowedChannels::of($media->social_links, $media->feeds->pluck('url')),
            'logo_url' => $media->logo_url,
            'logo_copy' => $this->imageCopy($media->logo_url, ImagePurpose::Logo),
            'favicon_url' => $media->favicon_url,
            'favicon_copy' => $this->imageCopy($media->favicon_url, ImagePurpose::Icon),
            'description' => $media->description,
            'created_at' => $media->created_at?->toAtomString(),
            'status' => $media->follow_status?->value,
            'excluded_reason' => $media->excluded_reason,
            'diagnostic' => $reason === null ? 'aucun problème bloquant' : "{$reason['label']} : {$reason['text']}",
            // Domaines inscrits sur une liste de spam (T37) : leurs liens ne partent plus dans les lettres.
            'listed_domains' => ListedDomains::forMedia($media)->map(static fn ($c): array => ['domain' => $c->domain, 'lists' => $c->listed_on, 'since' => $c->listed_since?->toAtomString()])->all(),
            'team_note' => $media->team_note,
            // Prise de contact, jamais publiée (mêmes noms que les paramètres d'update-media).
            'outreach_note' => $media->outreach_note,
            'contact_url' => $media->contact_url,
            'last_contacted_at' => $media->last_contacted_at?->format('Y-m-d'),
            // Suivi interne des revues, jamais publié (mêmes noms que les paramètres d'update-media).
            'independence_status' => $media->independence_status?->value,
            'independence_label' => $media->independence_status?->label() ?? 'Pas encore vérifiée',
            'independence_checked_at' => $media->independence_checked_at?->format('Y-m-d'),
            'reviewed_at' => $media->reviewed_at?->format('Y-m-d'),
            'feeds' => $media->feeds->map(fn (Feed $f): array => [
                'id' => $f->id,
                'url' => $f->url,
                'default_format' => $f->default_format?->value,
                'default_genre' => $f->default_genre,
                'default_paywalled' => $f->default_paywalled?->value,
                'default_theme' => $f->default_theme,
                'default_language' => $f->default_language,
                'outside_media_region' => (bool) $f->outside_media_region,
                'outside_letters' => (bool) $f->outside_letters,
                'platform_links' => (bool) $f->platform_links,
                'max_size_mb' => $f->max_size_mb,
                'is_active' => (bool) $f->is_active,
                'last_fetched_at' => $f->last_fetched_at?->toAtomString(),
                'last_published_at' => $f->last_published_at?->toAtomString(),
                'consecutive_errors' => $f->consecutive_errors,
                'last_http_status' => $f->last_http_status,
            ])->all(),
            'category_mappings' => [
                'note' => 'Détail et identifiants : media-mappings.',
                ...CategoryMapping::where('media_id', $media->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n)->all(),
            ],
            'recent_titles' => [
                'note' => self::THIRD_PARTY,
                'items' => Article::where('media_id', $media->id)->latest('first_seen_at')->limit(10)
                    ->get(['title', 'url', 'first_seen_at', 'format'])
                    ->map(fn (Article $a): array => ['title' => mb_substr($a->title, 0, 200), 'url' => $a->url, 'format' => $a->format->value, 'seen' => $a->first_seen_at->format('Y-m-d')])->all(),
            ],
        ]);
    }

    /** État de la copie d'un logo ou d'un favicon servie par l'instance (ADR 019). */
    private function imageCopy(?string $url, ImagePurpose $purpose): ?string
    {
        if ($url === null) {
            return null;
        }
        $copy = ImageCopy::query()->select(['hash', 'width', 'height', 'size', 'failure', 'attempts'])->selectRaw('content is not null as copied')->find(ImageUrls::hash($url, $purpose));

        return match (true) {
            $copy === null => 'en attente de copie (lacrue:cache-images, toutes les 5 minutes)',
            (bool) $copy->getAttribute('copied') => "copié ({$copy->width} × {$copy->height} px, ".intdiv((int) $copy->size, 1024).' Ko)',
            default => 'pas de copie : '.$copy->failure.' ('.$copy->attempts.' essai'.($copy->attempts > 1 ? 's' : '').')',
        };
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return ['media' => $schema->string()->description('Identifiant numérique ou slug du média.')->required()];
    }
}
