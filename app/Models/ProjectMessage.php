<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Mot de La Crue, poussé par l'hébergeur de l'instance.
 *
 * @property Carbon|null $published_at
 * @property bool $is_active
 */
class ProjectMessage extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ProjectMessageDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(ProjectMessageDelivery::class);
    }
}
