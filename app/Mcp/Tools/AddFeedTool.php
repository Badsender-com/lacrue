<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Feeds\ExcludedPaths;
use App\Domain\Feeds\FeedEditor;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Models\Feed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('add-feed')]
#[Description('Ajoute un flux à un média : un flux de podcast, de vidéo, ou le flux principal s’il n’en a pas. excluded_paths : débuts de chemin d’adresse à ne pas collecter (par exemple ["/en/"]). genre : « enquete » pour un flux de rubrique « Enquêtes », dont les articles seront reconnus comme enquêtes, même déjà connus par le flux principal. outside_media_region=true pour une rubrique « Ailleurs » d’un média local (articles sur d’autres régions) : ses articles ne reçoivent pas la région du média, même déjà connus par le flux principal. outside_letters=true (hors lettres) pour un flux de podcast ou de vidéo qui reprend sur une plateforme (YouTube, Ausha…) les articles du site : montré sur la fiche, il ne crée aucun article ; un épisode dont la page est déjà un article du média est de toute façon fusionné avec lui (fichier son, format podcast), sans réglage. Testez-le d’abord avec test-feed. Sans apply=true, essai seulement.')]
final class AddFeedTool extends AdminTool
{
    public function handle(Request $request, FeedEditor $editor): Response
    {
        $data = $request->validate([
            'media' => ['required'],
            'url' => ['required', 'string', 'max:2048'],
            'format' => ['nullable', 'in:article,podcast,video,magazine'],
            'excluded_paths' => ['nullable', 'array', 'max:'.ExcludedPaths::MAX_PATHS],
            'excluded_paths.*' => ['string', 'max:'.ExcludedPaths::MAX_LENGTH],
            'genre' => ['nullable', 'in:'.implode(',', array_keys(Feed::GENRES))],
            'paywalled' => ['nullable', 'in:yes,no'],
            'theme' => ['nullable', 'string', 'max:60'],
            'outside_media_region' => ['nullable', 'boolean'],
            'outside_letters' => ['nullable', 'boolean'],
            'max_size_mb' => ['nullable', 'integer', 'min:1', 'max:'.Feed::MAX_SIZE_MB_CEILING],
        ]);
        $media = $this->findMedia($request);
        if ($media === null) {
            return Response::error('Média introuvable. Cherchez-le avec search-media.');
        }

        return $this->write(
            $request,
            fn (): Feed => $editor->add($media, $data['url'], ContentFormat::tryFrom((string) ($data['format'] ?? '')), excludedPaths: array_values($data['excluded_paths'] ?? []), genre: $data['genre'] ?? null, outsideMediaRegion: (bool) ($data['outside_media_region'] ?? false), outsideLetters: (bool) ($data['outside_letters'] ?? false), maxSizeMb: isset($data['max_size_mb']) ? (int) $data['max_size_mb'] : null, paywalled: Paywalled::tryFrom((string) ($data['paywalled'] ?? '')), theme: $data['theme'] ?? null),
            fn (Feed $f): array => ['feed_id' => $f->id, 'media_status_after' => $media->follow_status?->value, 'excluded_paths' => $f->excluded_paths ?? [], 'genre' => $f->default_genre, 'paywalled' => $f->default_paywalled?->value, 'theme' => $f->default_theme, 'outside_media_region' => (bool) $f->outside_media_region, 'outside_letters' => (bool) $f->outside_letters, 'platform_links' => (bool) $f->platform_links, 'max_size_mb' => $f->max_size_mb],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'media' => $schema->string()->description('Identifiant ou slug.')->required(),
            'url' => $schema->string()->description('Adresse du flux.')->required(),
            'format' => $schema->string()->enum(['article', 'podcast', 'video', 'magazine'])->description('Format par défaut des articles du flux ; vide : d’après les fichiers joints.'),
            'excluded_paths' => $schema->array()->max(ExcludedPaths::MAX_PATHS)->items($schema->string())->description('Débuts de chemin d’adresse à ne pas collecter, chacun commençant par « / » (« /en/ ») ; pas d’expression régulière.'),
            'genre' => $schema->string()->enum(array_keys(Feed::GENRES))->description('Genre que déclare un flux de rubrique (« enquete » pour le flux « Enquêtes » du média) : ses articles, nouveaux ou déjà connus par le flux principal, sont reconnus comme enquêtes.'),
            'theme' => $schema->string()->description('Thème des articles de ce flux que ni catégorie ni mot ne rangent, à la place du thème principal du média (flux d’une série au sujet stable, ADR 043) ; identifiant de reference-data.'),
            'paywalled' => $schema->string()->enum(['yes', 'no'])->description('Statut payant des articles de ce flux quand l’élément lui-même ne dit rien (média mixte, ADR 042) : yes pour le flux des articles réservés, no pour un flux de brèves ou de podcasts libres.'),
            'outside_media_region' => $schema->boolean()->description('Rubrique « Ailleurs » d’un média local : ses articles, nouveaux ou déjà connus par le flux principal, ne reçoivent pas la région du média (seulement les régions qu’ils citent).')->default(false),
            'outside_letters' => $schema->boolean()->description('Hors lettres : flux qui reprend sur une plateforme les articles du site (doublon). Montré sur la fiche, il ne crée aucun article.')->default(false),
            'max_size_mb' => $schema->integer()->min(1)->max(Feed::MAX_SIZE_MB_CEILING)->description('Taille maximale accordée à ce flux, en Mo, quand il dépasse la limite commune (10 Mo) ; vide : la limite commune.'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
