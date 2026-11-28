<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Journal d'une lecture de flux.
 *
 * @property Carbon $fetched_at
 * @property int|null $http_status
 * @property int $duration_ms
 * @property int $items_count
 * @property int $new_items_count
 */
class FeedFetch extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fetched_at' => 'datetime',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'items_count' => 'integer',
            'new_items_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Feed, $this>
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }
}
