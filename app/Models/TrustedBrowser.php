<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Navigateur de confiance d'un compte d'administration (ADR 039) : il saute le second facteur
 * jusqu'à `expires_at`. Seule l'empreinte du jeton est gardée.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $label
 * @property Carbon|null $last_used_at
 * @property Carbon $expires_at
 * @property Carbon $created_at
 */
final class TrustedBrowser extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
