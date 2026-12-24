<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\MediaDirectory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Une organisation dont des médias sont membres : Coop-médias, Mutu, Spiil… (ADR 050).
 * Étiquette descriptive et publique : ni la sélection ni le classement ne la lisent.
 *
 * @property int $id
 * @property string $slug stable, même si le nom change
 * @property string $name
 * @property string|null $website_url
 */
class Organization extends Model
{
    protected static function booted(): void
    {
        // Le nom paraît dans l'annuaire public, qui est en cache.
        static::saved(static fn () => MediaDirectory::forgetCache());
    }

    protected $guarded = ['id'];

    /**
     * @return BelongsToMany<Media, $this>
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class);
    }
}
