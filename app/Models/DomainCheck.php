<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Réputation d'un domaine vers lequel renvoient les lettres (T37, ADR 047).
 *
 * @property string $domain
 * @property list<string>|null $listed_on
 * @property Carbon|null $checked_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $listed_since
 * @property Carbon $seen_at
 */
class DomainCheck extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'listed_on' => 'array',
            'checked_at' => 'datetime',
            'failed_at' => 'datetime',
            'listed_since' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }

    public function isListed(): bool
    {
        return ($this->listed_on ?? []) !== [];
    }
}
