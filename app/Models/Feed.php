<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditStatus;
use App\Enums\ContentFormat;
use App\Enums\FeedRole;
use App\Enums\FetchPace;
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
 * @property FeedRole $role lettres, ou écoute seulement (podcast qui double le site, ADR 033)
 * @property bool $outside_media_region flux de rubrique « Ailleurs » : ses articles ne reçoivent pas la région du média (ADR 032)
 */
class Feed extends Model
{
    /** Genres qu'un flux de rubrique peut déclarer (ADR 029), avec leur libellé. */
    public const GENRES = ['enquete' => 'Enquêtes et reportages'];

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['role' => 'letters', 'slower_reads' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_format' => ContentFormat::class,
            'audit_status' => AuditStatus::class,
            'is_active' => 'boolean',
            'outside_media_region' => 'boolean',
            'role' => FeedRole::class,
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
