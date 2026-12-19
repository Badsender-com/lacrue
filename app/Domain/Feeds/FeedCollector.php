<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\Normalizer;
use App\Domain\Classification\UrlSections;
use App\Domain\Selection\Freshness;
use App\Enums\ContentFormat;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Feed;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lit un flux, enregistre ses nouveaux articles et planifie la lecture suivante.
 *
 * - Un article déjà connu (même média, même guid) n'est jamais recréé ni modifié.
 * - Un article republié après correction de son titre (nouveau guid, même date de publication, titre
 *   presque identique, ancien guid disparu du flux) met à jour l'article connu au lieu d'en créer un
 *   second (CorrectedArticle).
 * - first_seen_at = moment de la collecte : c'est lui qui sert aux envois, pas la date du flux.
 * - Chaque lecture laisse une ligne dans feed_fetches.
 * - Un article dont l'adresse commence par un chemin exclu du flux n'est pas collecté (ADR 028).
 * - Un flux de rubrique qui déclare un genre (« enquete ») le donne à ses articles, nouveaux ou
 *   déjà connus par un autre flux du média (ADR 029).
 * - Un flux d'écoute (podcast qui double le site, ADR 033) ne crée aucun article : un épisode dont la
 *   page est un article connu du média donne à cet article son fichier son et le format podcast.
 */
final class FeedCollector
{
    /** Au plus ce nombre d'articles récents pour mesurer le rythme d'un flux. */
    private const HISTORY_LIMIT = 5000;

    /** Pages suivantes lues au plus, après la première (ADR 036). */
    public const OLDER_PAGES = 3;

    /** Une première page qui couvre moins de ces heures fait lire la suivante (ADR 036). */
    public const SHORT_FEED_HOURS = 48;

    /** Longueur minimale d'une clé de titre pour fusionner (« Édito », « Teaser » ne suffisent pas). */
    private const TITLE_KEY_MIN = 15;

    public function __construct(
        private readonly FeedFetcher $fetcher,
        private readonly FeedParser $parser,
        private readonly ArticleNormalizer $normalizer,
        private readonly FetchInterval $interval,
        private readonly ArticleClassifier $classifier,
        private readonly FeedObserver $observer,
        private readonly Freshness $freshness,
        private readonly Normalizer $categoryNormalizer = new Normalizer,
        private readonly UrlSections $urlSections = new UrlSections,
        private readonly CorrectedArticle $corrected = new CorrectedArticle,
    ) {}

    /** @param  bool  $force  lecture complète, sans requête conditionnelle (pour observer le flux) */
    public function collect(Feed $feed, bool $force = false): CollectResult
    {
        $now = CarbonImmutable::now();
        $knownValidators = ! $force && ($feed->etag ?? $feed->last_modified) !== null;
        $fetch = $force
            ? $this->fetcher->fetch($feed->url, maxBytes: $feed->maxBytes())
            : $this->fetcher->fetch($feed->url, $feed->etag, $feed->last_modified, $feed->maxBytes());

        if ($fetch->status === FetchStatus::Error) {
            return $this->failed($feed, $now, $fetch->httpStatus, $fetch->durationMs, (string) $fetch->error, $fetch->retryAfterSeconds);
        }

        if ($fetch->status === FetchStatus::NotModified) {
            // Rien de neuf : le rythme se lit dans l'historique, la taille du flux dans la dernière lecture complète.
            $decision = $this->interval->decide(new FetchHistory(
                currentMinutes: $feed->interval_minutes,
                slowerReads: $feed->slower_reads,
                moments: $this->recentMoments($feed, $now),
                feedSize: $this->lastFeedSize($feed),
                notModified: true,
            ), $now);
            $this->succeeded($feed, $now, $fetch, $decision, null);
            $this->log($feed, $now, 304, $fetch->durationMs, 0, 0, null);

            return new CollectResult(FetchStatus::NotModified, nextIntervalMinutes: $decision->minutes, pace: $decision->pace);
        }

        try {
            $parsed = $this->parser->parse((string) $fetch->body);
        } catch (InvalidFeedException $e) {
            return $this->failed($feed, $now, $fetch->httpStatus, $fetch->durationMs, $e->getMessage());
        }
        // Logiciel du flux, tel qu'il le déclare ; un flux muet garde la valeur saisie à la main.
        if ($parsed->generator !== null) {
            $feed->cms = $parsed->generator;
        }

        $articles = $this->normalizeAll($parsed, $feed);
        if ($feed->outside_letters) {
            // Rien n'est créé : la relève suit le rythme des épisodes, sans perte possible à mesurer.
            $hadArticles = true;
            [$newCount, $knownCount, $enrichedCount] = [0, count($articles), $this->listen($feed, $articles)];
        } else {
            $hadArticles = $feed->articles()->exists();
            [$newCount, $knownCount, $enrichedCount] = $this->store($feed, $articles, $now, firstRead: ! $hadArticles);
        }
        // Pages suivantes d'un flux WordPress trop court (ADR 036) : hors relève, qui ne juge que la première page.
        $olderNew = $hadArticles && ! $feed->outside_letters && $newCount > 0 ? $this->olderPages($feed, $articles, $now) : 0;

        // Relève adaptative (T40) : rythme des articles récents du flux (ceux de cette lecture compris),
        // et perte possible quand aucun article lu n'était déjà connu.
        $decision = $this->interval->decide(new FetchHistory(
            currentMinutes: $feed->interval_minutes,
            slowerReads: $feed->slower_reads,
            moments: $feed->outside_letters ? $this->episodeMoments($articles, $now) : $this->recentMoments($feed, $now),
            feedSize: count($articles),
            newCount: $newCount,
            knownCount: $knownCount,
            firstRead: ! $hadArticles,
        ), $now);

        $feed->forceFill([
            'observation' => $this->observer->observe($parsed, $fetch, $now, $knownValidators)->toArray(),
            'observed_at' => $now,
            'platform_links' => $this->linksToPlatform($feed, $articles),
        ]);
        $this->succeeded($feed, $now, $fetch, $decision, $this->lastPublished($articles, $now));
        $this->log($feed, $now, $fetch->httpStatus, $fetch->durationMs, count($articles), $newCount + $olderNew, null);

        return new CollectResult(FetchStatus::Ok, count($articles), $newCount + $olderNew, $decision->minutes, pace: $decision->pace, enrichedCount: $enrichedCount);
    }

    /**
     * Pages suivantes d'un flux WordPress (« ?paged=2 ») quand sa première page couvre moins de
     * SHORT_FEED_HOURS heures (ADR 036) : un média qui publie beaucoup en peu de temps, ou qui met
     * en ligne des articles datés plus tôt, en sort du flux avant notre lecture. Au plus OLDER_PAGES
     * pages, tant que la page lue reste dans la fenêtre ; arrêt à la première erreur ou page répétée.
     *
     * @param  list<NormalizedArticle>  $page  articles de la première page
     * @return int articles nouveaux trouvés dans les pages suivantes
     */
    private function olderPages(Feed $feed, array $page, CarbonImmutable $now): int
    {
        if (strcasecmp((string) $feed->cms, 'wordpress') !== 0) {
            return 0;
        }

        $added = 0;
        for ($n = 2; $n <= 1 + self::OLDER_PAGES; $n++) {
            $dates = array_filter(array_map(static fn (NormalizedArticle $a): ?int => $a->publishedAt?->getTimestamp(), $page));
            if ($dates === [] || min($dates) < $now->subHours(self::SHORT_FEED_HOURS)->getTimestamp()) {
                break;
            }
            $fetch = $this->fetcher->fetch(self::pageUrl($feed->url, $n), maxBytes: $feed->maxBytes());
            if ($fetch->status !== FetchStatus::Ok) {
                break;
            }
            try {
                $next = $this->normalizeAll($this->parser->parse((string) $fetch->body), $feed);
            } catch (InvalidFeedException) {
                break;
            }
            $guids = static fn (array $articles): array => array_map(static fn (NormalizedArticle $a): string => $a->guid, $articles);
            if ($next === [] || $guids($next) === $guids($page)) {
                break; // le site ignore la pagination, ou il n'y a plus rien
            }
            $added += $this->store($feed, $next, $now)[0];
            $page = $next;
        }

        return $added;
    }

    /** Adresse de la page $n d'un flux WordPress. */
    private static function pageUrl(string $url, int $n): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'paged='.$n;
    }

    /**
     * Le flux renvoie-t-il vers une plateforme plutôt que vers le site du média (ADR 035) ? Oui quand
     * la majorité de ses éléments y mènent. Un flux vide garde ce qu'on savait.
     *
     * @param  list<NormalizedArticle>  $articles
     */
    private function linksToPlatform(Feed $feed, array $articles): bool
    {
        if ($articles === []) {
            return (bool) $feed->platform_links;
        }
        $site = $feed->media()->value('website_url');
        $elsewhere = count(array_filter($articles, static fn (NormalizedArticle $a): bool => LinkPlatform::name($a->url, is_string($site) ? $site : null) !== null));

        return $elsewhere * 2 > count($articles);
    }

    /**
     * Articles du flux, sans ceux dont l'adresse commence par un chemin exclu pour ce flux (ADR 028) :
     * ils ne sont pas collectés, et ne comptent pas non plus dans la taille du flux pour la relève.
     *
     * @return list<NormalizedArticle>
     */
    private function normalizeAll(ParsedFeed $parsed, Feed $feed): array
    {
        $excluded = ExcludedPaths::fromStored($feed->excluded_paths);
        $articles = [];
        foreach ($parsed->items as $item) {
            $article = $this->normalizer->normalize($item, $parsed->title, $feed->default_format, $feed->default_language ?? $parsed->language);
            if ($excluded->matches($article->url)) {
                continue;
            }
            $articles[$article->guid] ??= $article; // un guid répété dans le même flux ne compte qu'une fois
        }

        return array_values($articles);
    }

    /**
     * @param  list<NormalizedArticle>  $articles
     * @return array{0: int, 1: int, 2: int} [nouveaux, déjà connus, connus qui ont reçu une catégorie]
     */
    private function store(Feed $feed, array $articles, CarbonImmutable $now, bool $firstRead = false): array
    {
        if ($articles === []) {
            return [0, 0, 0];
        }

        $known = Article::query()
            ->where('media_id', $feed->media_id)
            ->whereIn('guid', array_map(static fn (NormalizedArticle $a): string => $a->guid, $articles))
            ->get()
            ->keyBy('guid');

        $new = array_values(array_filter($articles, static fn (NormalizedArticle $a): bool => ! $known->has($a->guid)));
        // Même page déjà connue sous un autre guid (le podcast d'une émission du site, ADR 035) : fusion.
        [$new, $merged] = $this->mergeSamePages($feed, $new, $known);
        [$new, $corrections] = $firstRead ? [$new, []] : $this->corrections($feed, $new, $articles, $now);
        $created = [];

        // Première lecture d'un flux (ADR 008) : ses archives gardent leur date de publication comme
        // date de collecte, pour ne pas entrer d'un coup dans les envois du jour.
        $dateCounts = array_count_values(array_filter(array_map(
            static fn (NormalizedArticle $a): ?int => $a->publishedAt?->getTimestamp(), $articles,
        ), static fn (?int $t): bool => $t !== null));

        DB::transaction(function () use ($feed, $new, $corrections, $now, $firstRead, $dateCounts, &$created): void {
            foreach ($corrections as [$model, $article]) {
                // Le média a corrigé son article : on garde la ligne (et les lettres qui la citent),
                // avec le titre, l'adresse et le guid corrigés.
                $model->update(array_filter([
                    'guid' => $article->guid,
                    'url' => $article->url,
                    'title' => $article->title,
                    'excerpt' => $article->excerpt,
                    'image_url' => $article->imageUrl,
                ], static fn ($value): bool => $value !== null));
            }

            foreach ($new as $article) {
                $model = Article::create([
                    'media_id' => $feed->media_id,
                    'feed_id' => $feed->id,
                    'guid' => $article->guid,
                    'url' => $article->url,
                    'title' => $article->title,
                    'excerpt' => $article->excerpt,
                    'image_url' => $article->imageUrl,
                    'format' => $article->format,
                    'published_at' => $article->publishedAt,
                    'language' => $article->language,
                    'declared_genre' => $feed->default_genre,
                    'declared_paywalled' => $article->paywalled ?? $feed->default_paywalled,
                    'outside_media_region' => (bool) $feed->outside_media_region,
                    'audio_url' => $article->audioUrl,
                    'author' => $article->author,
                    'first_seen_at' => $firstRead ? $this->freshness->firstReadSeenAt($article->publishedAt, $now->toDateTimeImmutable(), $dateCounts) : $now,
                ]);

                $model->categories()->createMany($this->categoryRows($article->categories, $article->url));
                $created[] = $model;
            }
        });

        $enriched = [...$merged, ...array_values(array_udiff($this->addNewCategories($articles, $known), $merged, static fn (Article $a, Article $b): int => $a->id <=> $b->id))];
        $enriched = [...$enriched, ...$this->declareGenre($feed, $known, $enriched)];
        $enriched = [...$enriched, ...$this->declareOutsideRegion($feed, $known, $enriched)];
        $enriched = [...$enriched, ...array_values(array_udiff($this->fillMissing($feed, $articles, $known), $enriched, static fn (Article $a, Article $b): int => $a->id <=> $b->id))];

        // Classement dans la foulée (T10) : un article collecté est tout de suite rangé, et un article
        // déjà connu qui gagne une catégorie est rangé de nouveau.
        $this->classifier->classify([...$created, ...$enriched, ...array_column($corrections, 0)]);

        return [count($new), count($articles) - count($new), count($enriched)];
    }

    /**
     * Un élément au guid inconnu dont la page est déjà un article du média (même adresse, au protocole,
     * au « www » et à la barre finale près) n'est pas un nouvel article : c'est la même émission vue
     * par un autre flux, souvent le podcast d'une page du site (ADR 035). Il est ajouté aux articles
     * connus (catégories, genre, rubrique « Ailleurs » s'appliquent ensuite), et donne à l'article son
     * fichier son et le format podcast s'il était un simple article (pas pour un flux vidéo, dont certains
     * déclarent leurs MP4 comme du son).
     *
     * @param  list<NormalizedArticle>  $new
     * @param  Collection<string, Article>  $known  complété par les fusions, sous le guid de l'élément
     * @return array{0: list<NormalizedArticle>, 1: list<Article>} [toujours nouveaux, articles changés par la fusion]
     */
    private function mergeSamePages(Feed $feed, array $new, Collection $known): array
    {
        $variants = [];
        foreach ($new as $item) {
            array_push($variants, ...self::pageVariants($item->url));
        }
        $byPage = [];
        foreach (array_chunk(array_values(array_unique($variants)), 500) as $chunk) {
            foreach (Article::query()->where('media_id', $feed->media_id)->whereIn('url', $chunk)->orderBy('id')->get() as $article) {
                $byPage[self::pageKey($article->url)] ??= $article;
            }
        }

        $remaining = [];
        $changed = [];
        foreach ($new as $item) {
            $article = $byPage[self::pageKey($item->url)] ?? null;
            if ($article === null) {
                $remaining[] = $item;

                continue;
            }
            $this->absorb($feed, $item, $article, $known, $changed);
        }

        // Même titre, à un jour près, dans un autre flux du média (ADR 044) : l'épisode d'une
        // plateforme (Acast, Ausha, Spreaker) renvoie vers la plateforme, pas vers la page du site.
        $sameTitle = $this->sameTitleCandidates($feed, $remaining);
        $still = [];
        foreach ($remaining as $item) {
            $key = self::titleKey($item->title);
            $at = $item->publishedAt?->getTimestamp();
            $match = null;
            foreach ($sameTitle as $i => [$candidateKey, $candidateAt, $candidate]) {
                if ($at !== null && $candidateKey === $key && abs($candidateAt - $at) <= 86400) {
                    $match = $candidate;
                    unset($sameTitle[$i]);

                    break;
                }
            }
            if ($match === null) {
                $still[] = $item;

                continue;
            }
            $this->absorb($feed, $item, $match, $known, $changed);
        }

        return [$still, array_values($changed)];
    }

    /**
     * Ajoute un élément du flux à un article connu du média (ADR 035, 044) : son fichier son, le format
     * podcast pour un simple article, et l'adresse du site quand l'article n'avait que celle d'une plateforme.
     *
     * @param  Collection<string, Article>  $known
     * @param  array<int, Article>  $changed
     */
    private function absorb(Feed $feed, NormalizedArticle $item, Article $article, Collection $known, array &$changed): void
    {
        $known->put($item->guid, $article);
        if ($item->audioUrl !== null && $feed->default_format !== ContentFormat::Video) {
            $article->audio_url ??= $item->audioUrl;
            if ($article->format === ContentFormat::Article) {
                $article->format = ContentFormat::Podcast;
            }
        }
        $site = self::host($feed->media?->website_url);
        if ($site !== '' && self::host($article->url) !== $site && self::host($item->url) === $site) {
            $article->url = $item->url;
        }
        if ($article->isDirty()) {
            $article->save();
            $changed[$article->id] = $article;
        }
    }

    /**
     * Articles des autres flux du média publiés autour des éléments, avec la clé de leur titre.
     *
     * @param  list<NormalizedArticle>  $items
     * @return list<array{0: string, 1: int, 2: Article}>
     */
    private function sameTitleCandidates(Feed $feed, array $items): array
    {
        $moments = [];
        foreach ($items as $item) {
            if ($item->publishedAt !== null && mb_strlen(self::titleKey($item->title)) >= self::TITLE_KEY_MIN) {
                $moments[] = $item->publishedAt->getTimestamp();
            }
        }
        if ($moments === []) {
            return [];
        }

        $candidates = [];
        $articles = Article::query()
            ->where('media_id', $feed->media_id)
            ->where('feed_id', '!=', $feed->id)
            ->whereBetween('published_at', [CarbonImmutable::createFromTimestamp(min($moments) - 86400), CarbonImmutable::createFromTimestamp(max($moments) + 86400)])
            ->orderBy('id')
            ->get();
        foreach ($articles as $article) {
            $key = self::titleKey($article->title);
            if ($article->published_at !== null && mb_strlen($key) >= self::TITLE_KEY_MIN) {
                $candidates[] = [$key, $article->published_at->getTimestamp(), $article];
            }
        }

        return $candidates;
    }

    /**
     * Clé d'un titre pour la fusion (ADR 044) : en minuscules, sans numéro d'épisode en tête
     * (« S06E03 - », « #126 – », « Épisode 4 : ») ni ponctuation ni espaces.
     */
    public static function titleKey(string $title): string
    {
        $key = mb_strtolower($title);
        $key = (string) preg_replace('/^\s*(?:s\d{1,2}\s*[-.]?\s*e\d{1,3}|#\d+|épisode\s+\d+|ep\.?\s*\d+)\s*[-–—:|.]?\s*/u', '', $key);

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $key);
    }

    private static function host(?string $url): string
    {
        $host = $url === null ? null : parse_url($url, PHP_URL_HOST);

        return is_string($host) ? (string) preg_replace('/^www\./', '', strtolower($host)) : '';
    }

    /**
     * Flux de rubrique qui déclare un genre (« Enquêtes », ADR 029) : ses articles sont souvent déjà
     * connus par le flux principal, avec le même guid. Ils reçoivent le genre déclaré, puis sont
     * reclassés. Un genre déjà posé n'est jamais retiré.
     *
     * @param  Collection<string, Article>  $known
     * @param  list<Article>  $already  articles déjà à reclasser (pas deux fois)
     * @return list<Article>
     */
    private function declareGenre(Feed $feed, Collection $known, array $already): array
    {
        if ($feed->default_genre === null) {
            return [];
        }
        $skip = array_flip(array_map(static fn (Article $a): int => $a->id, $already));
        $declared = [];
        foreach ($known as $article) {
            if ($article->declared_genre !== null) {
                continue;
            }
            $article->forceFill(['declared_genre' => $feed->default_genre])->save();
            if (! isset($skip[$article->id])) {
                $declared[] = $article;
            }
        }

        return $declared;
    }

    /**
     * Flux d'écoute (ADR 033) : chaque épisode qui a un fichier son et dont la page est un article déjà
     * connu du média (même adresse, au protocole, au « www » et à la barre finale près) donne à cet
     * article son fichier son, et le format podcast s'il était un simple article. Un épisode sans
     * article connu est laissé : il sera repris à une lecture suivante, si la page arrive entre-temps
     * par un autre flux. Renvoie le nombre d'articles changés, reclassés aussitôt.
     *
     * @param  list<NormalizedArticle>  $episodes
     */
    private function listen(Feed $feed, array $episodes): int
    {
        // Une chaîne vidéo (PeerTube, flux vidéo du média) est montrée sur la fiche sans rien donner aux
        // articles : certains flux vidéo déclarent leurs MP4 comme du son (« audio/mpeg »).
        if ($feed->default_format === ContentFormat::Video) {
            return 0;
        }
        $audio = [];
        $variants = [];
        foreach ($episodes as $episode) {
            if ($episode->audioUrl === null) {
                continue;
            }
            $audio[self::pageKey($episode->url)] ??= $episode->audioUrl;
            array_push($variants, ...self::pageVariants($episode->url));
        }
        if ($audio === []) {
            return 0;
        }

        $changed = [];
        foreach (array_chunk(array_values(array_unique($variants)), 500) as $chunk) {
            foreach (Article::query()->where('media_id', $feed->media_id)->whereIn('url', $chunk)->get() as $article) {
                $audioUrl = $audio[self::pageKey($article->url)] ?? null;
                if ($audioUrl === null || isset($changed[$article->id])) {
                    continue;
                }
                $article->audio_url = $audioUrl;
                if ($article->format === ContentFormat::Article) {
                    $article->format = ContentFormat::Podcast;
                }
                if ($article->isDirty()) {
                    $article->save();
                    $changed[$article->id] = $article;
                }
            }
        }
        $this->classifier->classify(array_values($changed));

        return count($changed);
    }

    /** Clé d'une page : hôte sans « www », chemin sans barre finale, paramètres ; sans le protocole. */
    private static function pageKey(string $url): string
    {
        $parts = parse_url($url);
        $host = (string) preg_replace('/^www\./', '', strtolower((string) ($parts['host'] ?? '')));
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $host.$path.$query;
    }

    /**
     * Adresses qui ont la même clé (http ou https, avec ou sans « www », avec ou sans barre finale),
     * pour retrouver l'article par son adresse enregistrée.
     *
     * @return list<string>
     */
    private static function pageVariants(string $url): array
    {
        $parts = parse_url($url);
        $host = (string) preg_replace('/^www\./', '', strtolower((string) ($parts['host'] ?? '')));
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $variants = [];
        foreach (['https://', 'http://'] as $scheme) {
            foreach ([$host, 'www.'.$host] as $h) {
                foreach (array_unique([$path, $path.'/', $path === '' ? '/' : $path]) as $p) {
                    $variants[] = $scheme.$h.$p.$query;
                }
            }
        }

        return $variants;
    }

    /**
     * Moments des épisodes d'un flux d'écoute, pour la relève : leur date de publication passée,
     * dans la fenêtre d'historique (un flux d'écoute n'a pas d'articles à lui).
     *
     * @param  list<NormalizedArticle>  $episodes
     * @return list<DateTimeImmutable>
     */
    private function episodeMoments(array $episodes, CarbonImmutable $now): array
    {
        $since = $now->subDays($this->interval->policy()->historyDays);
        $moments = [];
        foreach ($episodes as $episode) {
            if ($episode->publishedAt !== null && $episode->publishedAt >= $since && $episode->publishedAt <= $now) {
                $moments[] = $episode->publishedAt;
            }
        }
        rsort($moments);

        return $moments;
    }

    /**
     * Flux de rubrique « Ailleurs » d'un média local (ADR 032) : ses articles, souvent déjà connus par
     * le flux principal avec le même guid, ne reçoivent plus la région du média, puis sont reclassés.
     * La marque n'est jamais retirée.
     *
     * @param  Collection<string, Article>  $known
     * @param  list<Article>  $already  articles déjà à reclasser (pas deux fois)
     * @return list<Article>
     */
    private function declareOutsideRegion(Feed $feed, Collection $known, array $already): array
    {
        if (! $feed->outside_media_region) {
            return [];
        }
        $skip = array_flip(array_map(static fn (Article $a): int => $a->id, $already));
        $marked = [];
        foreach ($known as $article) {
            if ($article->outside_media_region) {
                continue;
            }
            $article->forceFill(['outside_media_region' => true])->save();
            if (! isset($skip[$article->id])) {
                $marked[] = $article;
            }
        }

        return $marked;
    }

    /**
     * Sépare, parmi les nouveaux articles, ceux qui sont la version corrigée d'un article déjà connu
     * du même flux : même date de publication, titre presque identique, et l'ancien guid n'est plus
     * dans le flux (sinon ce sont deux articles, comme deux épisodes d'une série publiés ensemble).
     *
     * @param  list<NormalizedArticle>  $new
     * @param  list<NormalizedArticle>  $batch
     * @return array{0: list<NormalizedArticle>, 1: list<array{0: Article, 1: NormalizedArticle}>}
     */
    private function corrections(Feed $feed, array $new, array $batch, CarbonImmutable $now): array
    {
        $dates = array_values(array_unique(array_filter(array_map(
            static fn (NormalizedArticle $a): ?string => $a->publishedAt === null ? null : CarbonImmutable::instance($a->publishedAt)->utc()->toDateTimeString(),
            $new,
        ))));
        if ($dates === []) {
            return [$new, []];
        }

        $inFeed = array_map(static fn (NormalizedArticle $a): string => $a->guid, $batch);
        $candidates = Article::query()
            ->where('feed_id', $feed->id)
            ->whereIn('published_at', $dates)
            ->where('first_seen_at', '>=', $now->subDays(30))
            ->whereNotIn('guid', $inFeed)
            ->get();
        if ($candidates->isEmpty()) {
            return [$new, []];
        }

        $kept = [];
        $corrections = [];
        foreach ($new as $article) {
            $date = $article->publishedAt === null ? null : CarbonImmutable::instance($article->publishedAt)->utc()->toDateTimeString();
            $match = $date === null ? null : $candidates->first(fn (Article $old): bool => $old->published_at?->copy()->utc()->toDateTimeString() === $date
                && $this->corrected->sameArticle($old->title, $article->title));
            if ($match === null) {
                $kept[] = $article;

                continue;
            }
            $corrections[] = [$match, $article];
            $candidates = $candidates->reject(fn (Article $old): bool => $old->id === $match->id);
        }

        return [$kept, $corrections];
    }

    /**
     * Ce que le flux donne à un article déjà connu qui ne l'a pas encore : l'auteur, le statut payant
     * déclaré (ADR 042), et le fichier son (avec le format podcast pour un simple article). Les articles collectés avant la lecture de ces
     * champs, ou par un autre flux du média sous le même guid (le flux du site, puis son flux podcast),
     * les reçoivent tant qu'ils sont dans le flux. Rien de connu n'est remplacé ; un flux vidéo ne
     * donne pas de son (certains déclarent leurs MP4 comme du son).
     *
     * @param  list<NormalizedArticle>  $articles
     * @param  Collection<string, Article>  $known
     * @return list<Article> articles complétés
     */
    private function fillMissing(Feed $feed, array $articles, Collection $known): array
    {
        $updated = [];
        foreach ($articles as $article) {
            $model = $known->get($article->guid);
            if ($model === null) {
                continue;
            }
            $model->author ??= $article->author;
            $model->declared_paywalled ??= $article->paywalled ?? $feed->default_paywalled;
            if ($article->audioUrl !== null && $feed->default_format !== ContentFormat::Video) {
                $model->audio_url ??= $article->audioUrl;
                if ($model->format === ContentFormat::Article) {
                    $model->format = ContentFormat::Podcast;
                }
            }
            if ($model->isDirty()) {
                $model->save();
                $updated[$model->id] = $model;
            }
        }

        return array_values($updated);
    }

    /**
     * Catégories que le flux donne à un article déjà connu et qu'il n'a pas encore : une catégorie
     * ajoutée après coup par le média, ou une rubrique que la lecture ne savait pas encore trouver
     * (rubrique SPIP). On n'en retire jamais.
     *
     * @param  list<NormalizedArticle>  $articles
     * @param  Collection<string, Article>  $known
     * @return list<Article> articles qui ont reçu au moins une catégorie
     */
    private function addNewCategories(array $articles, Collection $known): array
    {
        if ($known->isEmpty()) {
            return [];
        }

        $existing = [];
        foreach (ArticleCategory::query()->whereIn('article_id', $known->pluck('id'))->get(['article_id', 'normalized_value']) as $row) {
            $existing[$row->article_id][$row->normalized_value] = true;
        }

        $enriched = [];
        DB::transaction(function () use ($articles, $known, $existing, &$enriched): void {
            foreach ($articles as $article) {
                $model = $known->get($article->guid);
                if (! $model instanceof Article) {
                    continue;
                }
                $rows = [];
                foreach ($article->categories as $value) {
                    $normalized = mb_substr($this->normalizedCategory($value), 0, 500);
                    if ($normalized !== '' && ! isset($existing[$model->id][$normalized])) {
                        $existing[$model->id][$normalized] = true;
                        $rows[] = ['value' => mb_substr($value, 0, 500), 'normalized_value' => $normalized, 'origin' => ArticleCategory::ORIGIN_FEED];
                    }
                }
                if ($rows !== []) {
                    $model->categories()->createMany($rows);
                    $enriched[] = $model;
                }
            }
        });

        return $enriched;
    }

    /**
     * Catégories du flux, puis rubriques de l'adresse (ADR 023) qui ne répètent pas une catégorie.
     *
     * @param  list<string>  $categories
     * @return list<array{value: string, normalized_value: string, origin: string}>
     */
    private function categoryRows(array $categories, string $url): array
    {
        $rows = [];
        $seen = [];
        foreach ($categories as $value) {
            $normalized = mb_substr($this->normalizedCategory($value), 0, 500);
            $seen[$normalized] = true;
            $rows[] = ['value' => mb_substr($value, 0, 500), 'normalized_value' => $normalized, 'origin' => ArticleCategory::ORIGIN_FEED];
        }
        foreach ($this->urlSections->sections($url) as $value) {
            $normalized = mb_substr($this->normalizedCategory($value), 0, 500);
            if (! isset($seen[$normalized])) {
                $seen[$normalized] = true;
                $rows[] = ['value' => $value, 'normalized_value' => $normalized, 'origin' => ArticleCategory::ORIGIN_URL];
            }
        }

        return $rows;
    }

    private function normalizedCategory(string $value): string
    {
        return $this->categoryNormalizer->normalize($value);
    }

    /**
     * Moments de parution des articles du flux collectés pendant l'historique de la relève.
     *
     * @return list<DateTimeImmutable>
     */
    private function recentMoments(Feed $feed, CarbonImmutable $now): array
    {
        return Article::query()
            ->where('feed_id', $feed->id)
            ->where('first_seen_at', '>=', $now->subDays($this->interval->policy()->historyDays))
            ->orderByDesc('first_seen_at')
            ->limit(self::HISTORY_LIMIT)
            ->get(['published_at', 'first_seen_at'])
            ->map(static fn (Article $a): DateTimeImmutable => FetchInterval::moment(
                $a->published_at?->toDateTimeImmutable(), $a->first_seen_at->toDateTimeImmutable(),
            ))
            ->values()
            ->all();
    }

    /** Nombre d'articles affichés par le flux à sa dernière lecture complète. */
    private function lastFeedSize(Feed $feed): int
    {
        $observed = (int) ($feed->observation['items'] ?? 0);

        return $observed > 0 ? $observed : (int) $feed->fetches()->where('http_status', 200)->latest('id')->value('items_count');
    }

    private function succeeded(Feed $feed, CarbonImmutable $now, FetchResult $fetch, FetchDecision $decision, ?DateTimeImmutable $lastPublished): void
    {
        $feed->forceFill([
            'last_fetched_at' => $now,
            'last_http_status' => $fetch->httpStatus,
            'consecutive_errors' => 0,
            'etag' => $fetch->etag ?? $feed->etag,
            'last_modified' => $fetch->lastModified ?? $feed->last_modified,
            'interval_minutes' => $decision->minutes,
            'fetch_pace' => $decision->pace,
            'slower_reads' => $decision->slowerReads,
            'next_fetch_at' => $now->addMinutes($decision->minutes),
            'last_published_at' => $lastPublished ?? $feed->last_published_at,
        ])->save();
    }

    private function failed(Feed $feed, CarbonImmutable $now, ?int $httpStatus, int $durationMs, string $error, ?int $retryAfterSeconds = null): CollectResult
    {
        // L'intervalle normal du flux ne bouge pas : seule la prochaine lecture est repoussée.
        $errors = $feed->consecutive_errors + 1;
        $wait = $this->interval->afterError($feed->interval_minutes, $errors, $retryAfterSeconds);

        $feed->forceFill([
            'last_fetched_at' => $now,
            'last_http_status' => $httpStatus,
            'consecutive_errors' => $errors,
            'next_fetch_at' => $now->addMinutes($wait),
        ])->save();

        $this->log($feed, $now, $httpStatus, $durationMs, 0, 0, $error);

        return new CollectResult(FetchStatus::Error, nextIntervalMinutes: $wait, error: $error);
    }

    private function log(Feed $feed, CarbonImmutable $now, ?int $httpStatus, int $durationMs, int $items, int $new, ?string $error): void
    {
        $feed->fetches()->create([
            'fetched_at' => $now,
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'items_count' => $items,
            'new_items_count' => $new,
            'error' => $error === null ? null : mb_substr($error, 0, 1000),
        ]);
    }

    /** @param  list<NormalizedArticle>  $articles */
    private function lastPublished(array $articles, CarbonImmutable $now): ?DateTimeImmutable
    {
        $latest = null;
        foreach ($articles as $article) {
            $date = $article->publishedAt;
            if ($date !== null && $date <= $now && ($latest === null || $date > $latest)) {
                $latest = $date;
            }
        }

        return $latest;
    }
}
