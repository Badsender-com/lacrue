<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un article collecté. Jamais son texte complet : titre, extrait court, lien.
 *
 * @property ContentFormat $format
 * @property list<string>|null $subdivisions départements cités, codes ISO 3166-2 (ADR 038)
 * @property Carbon|null $published_at
 * @property string|null $declared_genre genre déclaré par un flux de rubrique du média (ADR 029)
 * @property Paywalled|null $declared_paywalled statut payant déclaré par l'élément du flux ou par son flux (ADR 042)
 * @property string|null $audio_url fichier son de l'article (flux qui l'a collecté, ou flux d'écoute, ADR 033)
 * @property bool $outside_media_region vu dans un flux de rubrique « Ailleurs » du média : pas de région du média (ADR 032)
 * @property Carbon $first_seen_at
 * @property Paywalled $paywalled
 * @property bool $is_investigation
 * @property string|null $language code de langue (« fr », « en »), null si inconnue (ADR 026)
 * @property bool $is_sponsored contenu sponsorisé, d'après le dictionnaire (ADR 027)
 * @property bool $in_excluded_category porte une catégorie hors sélection (ADR 027)
 * @property string|null $author auteurs déclarés par le flux, noms seulement (ADR 040)
 * @property bool $is_wire dépêche d'agence, jamais dans une lettre (ADR 040)
 * @property Carbon|null $withdrawn_at retiré à la main par l'équipe, jamais dans une lettre (ADR 045)
 * @property string|null $withdrawn_reason raison du retrait, interne
 */
class Article extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => ContentFormat::class,
            'published_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'paywalled' => Paywalled::class,
            'declared_paywalled' => Paywalled::class,
            'is_investigation' => 'boolean',
            'is_sponsored' => 'boolean',
            'outside_media_region' => 'boolean',
            'in_excluded_category' => 'boolean',
            'is_wire' => 'boolean',
            'subdivisions' => 'array',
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
     * @return BelongsTo<Feed, $this>
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    /**
     * @return HasMany<ArticleCategory, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(ArticleCategory::class);
    }

    /**
     * @return HasMany<ArticleTheme, $this>
     */
    public function themes(): HasMany
    {
        return $this->hasMany(ArticleTheme::class);
    }

    /**
     * @return HasMany<ArticlePlace, $this>
     */
    public function places(): HasMany
    {
        return $this->hasMany(ArticlePlace::class);
    }
}
