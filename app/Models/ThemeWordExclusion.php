<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un mot exclu d'un thème (ADR 031) : il ne compte pour aucune racine de ce thème.
 *
 * @property string $theme
 * @property string $word
 */
class ThemeWordExclusion extends Model
{
    protected $guarded = ['id'];
}
