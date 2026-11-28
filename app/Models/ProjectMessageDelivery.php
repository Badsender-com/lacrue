<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trace qu'un mot de La Crue a été montré à un abonné, une seule fois.
 *
 * @property Carbon $delivered_at
 */
class ProjectMessageDelivery extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ProjectMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(ProjectMessage::class, 'project_message_id');
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}
