<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use App\Domain\Admin\AdminJournal;
use App\Domain\Classification\ArticleClassifier;
use App\Domain\Classification\Dictionary;
use App\Domain\Media\FollowUp;
use App\Domain\Network\BlockedUrl;
use App\Domain\Network\OutboundUrlGuard;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Ajout et réglage des flux d'un média (administration et serveur MCP). Un média peut avoir plusieurs
 * flux : le principal, et par exemple un flux de podcast ou de vidéo, dont le format par défaut étiquette
 * les articles quand leurs fichiers joints ne le disent pas. Un flux ne se supprime pas (ses articles
 * partiraient avec lui) : il se désactive. Des débuts de chemin d'adresse peuvent être exclus de la
 * collecte d'un flux (ADR 028), par exemple « /en/ » pour des traductions publiées dans le même flux.
 * Le flux d'une rubrique « Ailleurs » d'un média local ne donne pas la région du média (ADR 032).
 * Un flux d'écoute (podcast qui double le site) est montré sur la fiche sans créer d'article (ADR 033).
 */
final class FeedEditor
{
    public function __construct(
        private readonly OutboundUrlGuard $guard,
        private readonly AdminJournal $journal,
        private readonly FollowUp $followUp,
    ) {}

    /**
     * @param  string|list<string>|null  $excludedPaths  débuts de chemin à ne pas collecter (ADR 028)
     * @param  ?string  $genre  genre déclaré par un flux de rubrique (Feed::GENRES, ADR 029)
     * @param  bool  $outsideMediaRegion  rubrique « Ailleurs » : pas de région du média pour ses articles (ADR 032)
     * @param  bool  $outsideLetters  hors lettres : reprend les articles du site sur une plateforme, montré sur la fiche sans créer d'article (ADR 035)
     * @param  ?int  $maxSizeMb  taille maximale accordée à ce flux, en Mo (ADR 034) ; null : la limite commune
     */
    public function add(Media $media, string $url, ?ContentFormat $format = null, bool $active = true, string|array|null $excludedPaths = null, ?string $genre = null, bool $outsideMediaRegion = false, bool $outsideLetters = false, ?int $maxSizeMb = null, ?Paywalled $paywalled = null, ?string $theme = null): Feed
    {
        $url = $this->checkUrl($url);
        $maxSizeMb = self::maxSizeMb($maxSizeMb);
        $genre = self::genre($genre);
        $theme = self::theme($theme);
        $excluded = self::excludedPaths($excludedPaths);
        if ($media->feeds()->where('url', $url)->exists()) {
            throw ValidationException::withMessages(['url' => 'Ce média a déjà ce flux.']);
        }

        $feed = $media->feeds()->create([
            'url' => $url,
            'default_format' => $format ?? ($outsideLetters ? ContentFormat::Podcast : null), // sans format, un flux hors lettres est un podcast (fiche)
            'is_active' => $active,
            'excluded_paths' => $excluded->toStored(),
            'default_genre' => $genre,
            'default_paywalled' => $paywalled,
            'default_theme' => $theme,
            'outside_media_region' => $outsideMediaRegion,
            'outside_letters' => $outsideLetters,
            'max_size_mb' => $maxSizeMb,
            'interval_minutes' => FetchPolicy::fromConfig()->initialMinutes, // la collecte l'ajuste ensuite au rythme du flux (T40)
        ]);
        $this->journal->record('feed.create', 'feed', $feed->id, "{$media->name} · {$url}", [], self::snapshot($feed));
        $this->followUp->refreshOne($media->refresh());

        return $feed;
    }

    /** @param  array{url?: string, default_format?: ?ContentFormat, is_active?: bool, excluded_paths?: string|list<string>|null, default_genre?: ?string, default_paywalled?: ?Paywalled, default_theme?: ?string, default_language?: ?string, outside_media_region?: bool, outside_letters?: bool, max_size_mb?: ?int}  $changes */
    public function update(Feed $feed, array $changes): Feed
    {
        $before = self::snapshot($feed);
        if (array_key_exists('url', $changes)) {
            $url = $this->checkUrl($changes['url']);
            if ($url !== $feed->url && Feed::where('media_id', $feed->media_id)->where('url', $url)->exists()) {
                throw ValidationException::withMessages(['url' => 'Ce média a déjà ce flux.']);
            }
            if ($url !== $feed->url) {
                // Nouvelle adresse : on repart de zéro pour la lecture conditionnelle et les erreurs.
                $feed->fill(['url' => $url, 'etag' => null, 'last_modified' => null, 'consecutive_errors' => 0, 'next_fetch_at' => null]);
            }
        }
        if (array_key_exists('default_format', $changes)) {
            $feed->default_format = $changes['default_format'];
        }
        if (array_key_exists('is_active', $changes)) {
            $feed->is_active = $changes['is_active'];
        }
        if (array_key_exists('default_genre', $changes)) {
            $feed->default_genre = self::genre($changes['default_genre']);
        }
        if (array_key_exists('default_paywalled', $changes)) {
            // Vaut pour les articles qui arrivent ou réapparaissent ensuite dans ce flux (ADR 042).
            $feed->default_paywalled = $changes['default_paywalled'];
        }
        $themeChanged = false;
        if (array_key_exists('default_theme', $changes)) {
            $feed->default_theme = self::theme($changes['default_theme']);
            $themeChanged = $feed->isDirty('default_theme');
        }
        $languageFrom = false;
        if (array_key_exists('default_language', $changes)) {
            $previous = $feed->default_language;
            $feed->default_language = self::language($changes['default_language']);
            $languageFrom = $feed->isDirty('default_language') ? [$previous] : false;
        }
        if (array_key_exists('outside_letters', $changes)) {
            // Le format reste tel quel : un flux du site passé hors lettres n'en devient pas un podcast
            // (Topo) ; la fiche montre déjà comme podcast un flux hors lettres sans format.
            $feed->outside_letters = $changes['outside_letters'];
        }
        if (array_key_exists('outside_media_region', $changes)) {
            $feed->outside_media_region = $changes['outside_media_region'];
        }
        if (array_key_exists('max_size_mb', $changes)) {
            $feed->max_size_mb = self::maxSizeMb($changes['max_size_mb']);
        }
        if (array_key_exists('excluded_paths', $changes)) {
            $feed->excluded_paths = self::excludedPaths($changes['excluded_paths'])->toStored();
        }
        $feed->save();
        if ($languageFrom !== false && $feed->default_language !== null) {
            // Les articles déjà collectés sans langue, ou avec l'ancienne langue réglée, prennent la nouvelle.
            $feed->articles()->where(fn ($q) => $q->whereNull('language')->when($languageFrom[0] !== null, fn ($q) => $q->orWhere('language', $languageFrom[0])))
                ->update(['language' => $feed->default_language]);
        }
        if ($themeChanged) {
            // Le thème d'un flux ne range que ce que rien d'autre ne range : on reclasse ses articles.
            $classifier = app(ArticleClassifier::class);
            $classifier->forget();
            $feed->articles()->chunkById(500, fn ($articles) => $classifier->classify($articles));
        }

        $media = $feed->media()->firstOrFail();
        $this->journal->record('feed.update', 'feed', $feed->id, "{$media->name} · {$feed->url}", $before, self::snapshot($feed));
        $this->followUp->refreshOne($media);

        return $feed;
    }

    /**
     * Donne un format à tous les articles déjà collectés d'un flux : le format par défaut ne s'applique
     * sinon qu'aux articles collectés ensuite (une chaîne d'émissions d'abord prise pour un podcast).
     * Renvoie le nombre d'articles changés.
     */
    public function reformatArticles(Feed $feed, ContentFormat $format): int
    {
        $byFormat = $feed->articles()->where('format', '!=', $format->value)
            ->selectRaw('format, count(*) as n')->groupBy('format')->pluck('n', 'format')->map(fn ($n): int => (int) $n)->all();
        $changed = array_sum($byFormat);
        if ($changed === 0) {
            return 0;
        }
        $feed->articles()->where('format', '!=', $format->value)->update(['format' => $format->value]);

        $media = $feed->media()->firstOrFail();
        $this->journal->record('feed.reformat', 'feed', $feed->id, "{$media->name} · {$feed->url}", ['articles_by_format' => $byFormat], ['articles_by_format' => [$format->value => $changed]]);

        return $changed;
    }

    /**
     * Articles déjà collectés du flux dont l'adresse répond à ses débuts de chemin exclus : la collecte
     * ne reprend plus les suivants, mais ceux-là restent en base (ADR 028).
     */
    public function alreadyCollectedMatching(Feed $feed): int
    {
        $excluded = ExcludedPaths::fromStored($feed->excluded_paths);
        if ($excluded->isEmpty()) {
            return 0;
        }

        return $feed->articles()->pluck('url')->filter(static fn (string $url): bool => $excluded->matches($url))->count();
    }

    /**
     * Débuts de chemin saisis, vérifiés (ADR 028) : une erreur de saisie devient une erreur de formulaire.
     *
     * @param  string|list<string>|null  $input
     */
    public static function excludedPaths(string|array|null $input): ExcludedPaths
    {
        try {
            return ExcludedPaths::fromInput($input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['excluded_paths' => $e->getMessage()]);
        }
    }

    /** @return array<string, mixed> */
    public static function snapshot(Feed $feed): array
    {
        return ['url' => $feed->url, 'default_format' => $feed->default_format?->value, 'is_active' => (bool) $feed->is_active, 'excluded_paths' => $feed->excluded_paths ?? [], 'default_genre' => $feed->default_genre, 'default_paywalled' => $feed->default_paywalled?->value, 'default_theme' => $feed->default_theme, 'default_language' => $feed->default_language, 'outside_media_region' => (bool) $feed->outside_media_region, 'outside_letters' => (bool) $feed->outside_letters, 'max_size_mb' => $feed->max_size_mb];
    }

    /** Genre d'un flux de rubrique : une clé de Feed::GENRES, ou null (« aucun », chaîne vide). */
    /** Code de langue sur deux lettres (« br », « en ») ; null ou vide : la langue que déclare le flux. */
    public static function language(?string $language): ?string
    {
        if ($language === null || trim($language) === '') {
            return null;
        }
        $code = ArticleLanguage::fromTag($language);
        if ($code === null || strlen($code) !== 2) {
            throw ValidationException::withMessages(['default_language' => "Langue inconnue : « {$language} » (code sur deux lettres, comme « br » ou « en »)."]);
        }

        return $code;
    }

    /** Thème déclaré par un flux (ADR 043) : un thème du dictionnaire, ou rien (« none », vide). */
    public static function theme(?string $theme): ?string
    {
        $theme = trim((string) $theme);
        if ($theme === '' || $theme === 'none') {
            return null;
        }
        if (! app(Dictionary::class)->hasTheme($theme)) {
            throw ValidationException::withMessages(['default_theme' => "Thème inconnu : « {$theme} »."]);
        }

        return $theme;
    }

    public static function genre(?string $genre): ?string
    {
        $genre = trim((string) $genre);
        if ($genre === '' || $genre === 'none') {
            return null;
        }
        if (! array_key_exists($genre, Feed::GENRES)) {
            throw ValidationException::withMessages(['default_genre' => 'Genre inconnu : '.implode(', ', array_keys(Feed::GENRES)).'.']);
        }

        return $genre;
    }

    /**
     * Taille maximale accordée à un flux, en Mo (ADR 034) : null ou 0 pour la limite commune,
     * sinon entre 1 et Feed::MAX_SIZE_MB_CEILING.
     */
    public static function maxSizeMb(?int $megabytes): ?int
    {
        if ($megabytes === null || $megabytes === 0) {
            return null;
        }
        if ($megabytes < 1 || $megabytes > Feed::MAX_SIZE_MB_CEILING) {
            throw ValidationException::withMessages(['max_size_mb' => 'Taille maximale : entre 1 et '.Feed::MAX_SIZE_MB_CEILING.' Mo, ou vide pour la limite commune.']);
        }

        return $megabytes;
    }

    private function checkUrl(string $url): string
    {
        $url = trim($url);
        if (mb_strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw ValidationException::withMessages(['url' => 'Adresse de flux invalide.']);
        }
        try {
            $this->guard->check($url);
        } catch (BlockedUrl $e) {
            throw ValidationException::withMessages(['url' => 'Adresse refusée : '.$e->getMessage()]);
        }

        return $url;
    }
}
