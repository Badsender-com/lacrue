<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LinkKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lien de redirection /r/{code}. Partagé par tous les abonnés : jamais d'identifiant d'abonné.
 *
 * @property LinkKind $kind
 * @property Carbon $valid_on
 */
class Link extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LinkKind::class,
            'valid_on' => 'date',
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
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
