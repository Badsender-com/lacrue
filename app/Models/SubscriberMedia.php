<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriberMediaMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Média suivi en priorité ou écarté par un abonné.
 *
 * @property SubscriberMediaMode $mode
 */
class SubscriberMedia extends Model
{
    protected $table = 'subscriber_media';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => SubscriberMediaMode::class,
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
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
