<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\MediaDirectory;
use App\Enums\AuditStatus;
use App\Enums\ContentFormat;
use App\Enums\FetchPace;
use App\Enums\Paywalled;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un flux RSS ou Atom d'un média.
 *
 * @property ContentFormat|null $default_format
 * @property AuditStatus|null $audit_status
 * @property bool $is_active
 * @property int $interval_minutes
 * @property FetchPace|null $fetch_pace
 * @property int $slower_reads
 * @property Carbon|null $next_fetch_at
 * @property Carbon|null $last_fetched_at
 * @property int|null $last_http_status
 * @property int $consecutive_errors
 * @property Carbon|null $last_published_at
 * @property array<string, int|bool>|null $observation
 * @property Carbon|null $observed_at
 * @property list<string>|null $excluded_paths débuts de chemin non collectés (ADR 028)
 * @property string|null $default_genre genre déclaré par un flux de rubrique (« enquete », ADR 029)
 * @property string|null $default_language langue de ses articles, réglée par l'équipe, à la place de celle que déclare le flux (ADR 044)
 * @property string|null $default_theme thème des articles de ce flux quand rien d'autre ne les range (flux d'une série, ADR 043)
 * @property Paywalled|null $default_paywalled statut payant de ses articles quand l'élément ne dit rien (ADR 042)
 * @property bool $outside_letters hors lettres : reprend les articles du site (doublon sur une plateforme), montré sur la fiche sans créer d'article (ADR 035)
 * @property bool $platform_links ses éléments renvoient vers une plateforme (YouTube, Ausha…) plutôt que vers le site du média, tenu par la collecte (ADR 035)
 * @property int|null $max_size_mb taille maximale accordée à ce flux, en Mo (ADR 034)
 * @property bool $outside_media_region flux de rubrique « Ailleurs » : ses articles ne reçoivent pas la région du média (ADR 032)
 */
class Feed extends Model
{
    protected static function booted(): void
    {
        // Un flux ajouté ou retiré change l'annuaire public (en cache). Les mises à jour de la
        // collecte, très fréquentes, le vident seulement en fin de passe (FetchFeeds).
        static::created(static fn () => MediaDirectory::forgetCache());
        static::deleted(static fn () => MediaDirectory::forgetCache());
    }

    /** Genres qu'un flux de rubrique peut déclarer (ADR 029), avec leur libellé. */
    public const GENRES = ['enquete' => 'Enquêtes et reportages'];

    /**
     * Taille maximale qu'on peut accorder à un flux, en Mo (ADR 034) : un flux de 15 Mo occupe déjà
     * environ 125 Mo de mémoire à la lecture, pour 161 Mo disponibles sur l'instance.
     */
    public const MAX_SIZE_MB_CEILING = 20;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['outside_letters' => false, 'platform_links' => false, 'slower_reads' => 0];

    /** Limite de taille de ce flux en octets, ou null pour la limite commune (lacrue.fetch.max_bytes). */
    public function maxBytes(): ?int
    {
        return $this->max_size_mb === null ? null : $this->max_size_mb * 1024 * 1024;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_format' => ContentFormat::class,
            'default_paywalled' => Paywalled::class,
            'audit_status' => AuditStatus::class,
            'is_active' => 'boolean',
            'outside_media_region' => 'boolean',
            'max_size_mb' => 'integer',
            'outside_letters' => 'boolean',
            'platform_links' => 'boolean',
            'interval_minutes' => 'integer',
            'fetch_pace' => FetchPace::class,
            'slower_reads' => 'integer',
            'next_fetch_at' => 'datetime',
            'last_fetched_at' => 'datetime',
            'last_http_status' => 'integer',
            'consecutive_errors' => 'integer',
            'last_published_at' => 'datetime',
            'observation' => 'array',
            'observed_at' => 'datetime',
            'excluded_paths' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return HasMany<FeedFetch, $this>
     */
    public function fetches(): HasMany
    {
        return $this->hasMany(FeedFetch::class);
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
