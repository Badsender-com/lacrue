<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ThemeSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un thème d'un article, avec la raison de son attribution.
 *
 * @property ThemeSource $source
 * @property int $weight
 */
class ArticleTheme extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ThemeSource::class,
            'weight' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
