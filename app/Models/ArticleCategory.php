<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catégorie d'un article : lue dans le flux, ou rubrique lue dans son adresse (ADR 023). */
class ArticleCategory extends Model
{
    public const ORIGIN_FEED = 'feed';

    public const ORIGIN_URL = 'url';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
