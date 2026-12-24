<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\MediaDirectory;
use App\Enums\FollowStatus;
use App\Enums\IndependenceStatus;
use App\Enums\PaywallStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un média de la liste (relevé Communivers pour l'instance La Crue).
 *
 * @property bool $has_newsletter
 * @property PaywallStatus|null $paywall_status
 * @property bool $single_subject média sur un seul sujet : son thème principal est toujours gardé (ADR 043)
 * @property bool $is_active
 * @property FollowStatus|null $follow_status
 * @property Carbon|null $follow_updated_at
 * @property Carbon|null $last_contacted_at
 * @property IndependenceStatus|null $independence_status interne, jamais publié
 * @property Carbon|null $independence_checked_at
 * @property Carbon|null $reviewed_at
 * @property string|null $outreach_note interne : ce qu'on veut dire au média en priorité
 * @property string|null $contact_url interne : page de contact ou adresse générique publiée par le média (mailto:)
 * @property list<string>|null $social_links
 * @property list<string>|null $subdivisions zones d'un média local, codes ISO 3166-2 (ADR 037)
 */
class Media extends Model
{
    protected static function booted(): void
    {
        // L'annuaire public est en cache : une fiche modifiée le vide.
        static::saved(static fn () => MediaDirectory::forgetCache());
        static::deleted(static fn () => MediaDirectory::forgetCache());
    }

    protected $table = 'media';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_newsletter' => 'boolean',
            'paywall_status' => PaywallStatus::class,
            'single_subject' => 'boolean',
            'is_active' => 'boolean',
            'follow_status' => FollowStatus::class,
            'follow_updated_at' => 'datetime',
            'last_contacted_at' => 'date',
            'independence_status' => IndependenceStatus::class,
            'independence_checked_at' => 'date',
            'reviewed_at' => 'date',
            'social_links' => 'array',
            'subdivisions' => 'array',
        ];
    }

    /**
     * @return HasMany<MediaTheme, $this>
     */
    public function themes(): HasMany
    {
        return $this->hasMany(MediaTheme::class);
    }

    /**
     * Organisations dont le média est membre, par nom (ADR 050). Étiquette : la sélection ne la lit pas.
     *
     * @return BelongsToMany<Organization, $this>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->orderBy('name');
    }

    /**
     * @return HasMany<Feed, $this>
     */
    public function feeds(): HasMany
    {
        return $this->hasMany(Feed::class);
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * @return HasMany<CategoryMapping, $this>
     */
    public function categoryMappings(): HasMany
    {
        return $this->hasMany(CategoryMapping::class);
    }

    /**
     * @return HasMany<MediaExposure, $this>
     */
    public function exposures(): HasMany
    {
        return $this->hasMany(MediaExposure::class);
    }

    /**
     * @return HasMany<ClickCount, $this>
     */
    public function clickCounts(): HasMany
    {
        return $this->hasMany(ClickCount::class);
    }
}
