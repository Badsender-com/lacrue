<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MappingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Correspondance, pour un média, d'une valeur de catégorie vers un thème. Seules les valeurs validées comptent.
 *
 * @property MappingStatus $status
 * @property int $articles_count
 * @property Carbon|null $validated_at
 */
class CategoryMapping extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MappingStatus::class,
            'articles_count' => 'integer',
            'validated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
