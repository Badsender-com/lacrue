<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Feeds\ExcludedPaths;
use App\Domain\Feeds\FeedEditor;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Models\Article;
use App\Models\Feed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('update-feed')]
#[Description('Change l’adresse d’un flux (il a déménagé), son format par défaut, le genre que déclare un flux de rubrique (genre : « enquete » pour le flux « Enquêtes » du média), le statut payant de ses articles (paywalled : yes, no ou none, pour un média mixte), le thème des articles qu’aucun mot ne range (theme, flux d’une série), la langue de ses articles quand le flux ne la dit pas ou la dit mal (language : code sur deux lettres, « br » pour un podcast en breton ; none pour reprendre celle du flux ; les articles déjà collectés sans langue la prennent aussi), la rubrique « Ailleurs » d’un média local (outside_media_region : ses articles ne reçoivent pas la région du média), hors lettres (outside_letters : flux qui reprend sur une plateforme les articles du site, montré sur la fiche sans créer d’article), la taille maximale accordée à un flux trop lourd pour la limite commune (max_size_mb, 20 au plus ; 0 : la limite commune), les débuts de chemin d’adresse à ne pas collecter (excluded_paths, par exemple ["/en/"] pour des traductions publiées dans le même flux ; [] pour tout reprendre), ou le désactive / réactive. Le format par défaut vaut pour les articles collectés ensuite ; reformat_existing=true le donne aussi aux articles déjà collectés du flux ; sans lui, l’essai compte ceux qui garderont un autre format (collected_articles_keeping_another_format). Les chemins exclus valent pour les articles collectés ensuite ; l’essai dit combien d’articles déjà collectés y répondent. Désactiver un flux : l’essai compte les articles des 60 derniers jours venus de ce flux seul (articles_only_from_this_feed) ; s’il en reste, des séries ou des rubriques seraient perdues. Un flux ne se supprime pas. Sans apply=true, essai seulement.')]
final class UpdateFeedTool extends AdminTool
{
    public function handle(Request $request, FeedEditor $editor): Response
    {
        $data = $request->validate([
            'feed_id' => ['required', 'integer'],
            'url' => ['nullable', 'string', 'max:2048'],
            'format' => ['nullable', 'in:article,podcast,video,magazine,none'],
            'is_active' => ['nullable', 'boolean'],
            'reformat_existing' => ['nullable', 'boolean'],
            'excluded_paths' => ['nullable', 'array', 'max:'.ExcludedPaths::MAX_PATHS],
            'excluded_paths.*' => ['string', 'max:'.ExcludedPaths::MAX_LENGTH],
            'genre' => ['nullable', 'in:none,'.implode(',', array_keys(Feed::GENRES))],
            'paywalled' => ['nullable', 'in:yes,no,none'],
            'theme' => ['nullable', 'string', 'max:60'],
            'language' => ['nullable', 'string', 'max:8'],
            'outside_media_region' => ['nullable', 'boolean'],
            'outside_letters' => ['nullable', 'boolean'],
            'max_size_mb' => ['nullable', 'integer', 'min:0', 'max:'.Feed::MAX_SIZE_MB_CEILING],
        ]);
        $feed = Feed::find($data['feed_id']);
        if ($feed === null) {
            return Response::error('Flux introuvable. Voir get-media ou feed-health.');
        }
        $changes = [];
        if (isset($data['url'])) {
            $changes['url'] = $data['url'];
        }
        if (isset($data['format'])) {
            $changes['default_format'] = ContentFormat::tryFrom($data['format']);
        }
        if (isset($data['is_active'])) {
            $changes['is_active'] = (bool) $data['is_active'];
        }
        if (isset($data['genre'])) {
            $changes['default_genre'] = $data['genre'];
        }
        if (isset($data['theme'])) {
            $changes['default_theme'] = $data['theme'];
        }
        if (isset($data['language'])) {
            $changes['default_language'] = $data['language'] === 'none' ? null : $data['language'];
        }
        if (isset($data['paywalled'])) {
            $changes['default_paywalled'] = Paywalled::tryFrom($data['paywalled']);
        }
        if (isset($data['outside_letters'])) {
            $changes['outside_letters'] = (bool) $data['outside_letters'];
        }
        if (isset($data['outside_media_region'])) {
            $changes['outside_media_region'] = (bool) $data['outside_media_region'];
        }
        if (isset($data['max_size_mb'])) {
            $changes['max_size_mb'] = (int) $data['max_size_mb'];
        }
        if (array_key_exists('excluded_paths', $data)) {
            $changes['excluded_paths'] = array_values($data['excluded_paths'] ?? []);
        }
        $reformat = ($data['reformat_existing'] ?? false) === true;
        if ($changes === [] && ! $reformat) {
            return Response::error('Rien à changer : url, format, genre, paywalled, theme, language, outside_media_region, outside_letters, max_size_mb, is_active, excluded_paths ou reformat_existing.');
        }
        $target = array_key_exists('default_format', $changes) ? $changes['default_format'] : $feed->default_format;
        if ($reformat && $target === null) {
            return Response::error('reformat_existing demande un format (article, podcast, video ou magazine), donné ici ou déjà réglé sur le flux.');
        }

        // Le format par défaut ne touche pas les articles déjà collectés : l'essai dit combien le gardent
        // différent, pour qu'on pense à reformat_existing (relevé de la revue des médias).
        $keepingOtherFormat = array_key_exists('default_format', $changes) && $target !== null && ! $reformat
            ? Article::where('feed_id', $feed->id)->where('format', '!=', $target->value)->count()
            : null;

        // Désactiver un flux principal peut faire perdre des séries sans rien signaler (Spectre, 1er décembre) :
        // l'essai compte ce que ce flux a seul apporté ces 60 derniers jours.
        $onlyHere = ($changes['is_active'] ?? null) === false && $feed->is_active
            ? Article::where('feed_id', $feed->id)->where('first_seen_at', '>=', now()->subDays(60))->count()
            : null;

        return $this->write(
            $request,
            function () use ($editor, $feed, $changes, $reformat, $target): array {
                $updated = $changes === [] ? $feed : $editor->update($feed, $changes);
                $reformatted = $reformat ? $editor->reformatArticles($updated, $target) : 0;

                return ['feed' => $updated, 'reformatted' => $reformatted, 'matching' => $editor->alreadyCollectedMatching($updated)];
            },
            fn (array $result): array => [
                'articles_reformatted' => $result['reformatted'],
                'collected_articles_keeping_another_format' => $keepingOtherFormat,
                'excluded_paths' => $result['feed']->excluded_paths ?? [],
                'genre' => $result['feed']->default_genre,
                'paywalled' => $result['feed']->default_paywalled?->value,
                'theme' => $result['feed']->default_theme,
                'language' => $result['feed']->default_language,
                'outside_media_region' => (bool) $result['feed']->outside_media_region,
                'outside_letters' => (bool) $result['feed']->outside_letters,
                'max_size_mb' => $result['feed']->max_size_mb,
                'already_collected_matching_excluded_paths' => $result['matching'],
                'articles_only_from_this_feed' => $onlyHere,
            ],
        );
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'feed_id' => $schema->integer()->required(),
            'url' => $schema->string(),
            'format' => $schema->string()->enum(['article', 'podcast', 'video', 'magazine', 'none'])->description('none : d’après les fichiers joints.'),
            'is_active' => $schema->boolean(),
            'reformat_existing' => $schema->boolean()->description('Donne aussi le format aux articles déjà collectés de ce flux.')->default(false),
            'excluded_paths' => $schema->array()->max(ExcludedPaths::MAX_PATHS)->items($schema->string())->description('Débuts de chemin d’adresse à ne pas collecter, chacun commençant par « / » (« /en/ ») ; pas d’expression régulière. Remplace la liste ; [] : tout reprendre.'),
            'genre' => $schema->string()->enum(['none', ...array_keys(Feed::GENRES)])->description('Genre que déclare un flux de rubrique (« enquete » pour le flux « Enquêtes » du média) ; none : aucun. Vaut pour les articles qui arrivent ou réapparaissent ensuite dans ce flux.'),
            'theme' => $schema->string()->description('Thème des articles de ce flux que ni catégorie ni mot ne rangent, à la place du thème principal du média (flux d’une série au sujet stable, ADR 043) ; identifiant de reference-data, none : aucun. Les articles du flux sont reclassés.'),
            'language' => $schema->string()->description('Langue des articles du flux, code sur deux lettres (« br », « en ») ; none : celle que déclare le flux.'),
            'paywalled' => $schema->string()->enum(['yes', 'no', 'none'])->description('Statut payant des articles de ce flux quand l’élément lui-même ne dit rien (média mixte, ADR 042) : yes pour le flux des articles réservés, no pour un flux de brèves ou de podcasts libres ; none : aucun. Vaut pour les articles qui arrivent ou réapparaissent ensuite dans ce flux.'),
            'outside_media_region' => $schema->boolean()->description('Rubrique « Ailleurs » d’un média local : ses articles ne reçoivent pas la région du média. Vaut pour les articles qui arrivent ou réapparaissent ensuite dans ce flux.'),
            'outside_letters' => $schema->boolean()->description('Hors lettres : flux qui reprend sur une plateforme les articles du site (doublon), montré sur la fiche sans créer d’article. Les articles déjà collectés par ce flux restent.'),
            'max_size_mb' => $schema->integer()->min(0)->max(Feed::MAX_SIZE_MB_CEILING)->description('Taille maximale accordée à ce flux, en Mo, quand il dépasse la limite commune (10 Mo) ; 0 : la limite commune.'),
            'apply' => $schema->boolean()->default(false),
        ];
    }
}
