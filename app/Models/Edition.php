<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EditionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un envoi composé pour un abonné.
 *
 * @property Carbon $scheduled_for
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property EditionStatus $status
 * @property int $items_count
 * @property int $media_count
 */
class Edition extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'status' => EditionStatus::class,
            'items_count' => 'integer',
            'media_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return HasMany<EditionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(EditionItem::class);
    }
}
