<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une racine de mot d'un thème (ADR 016).
 *
 * @property string $theme
 * @property string $word
 */
class ThemeWord extends Model
{
    protected $guarded = ['id'];
}
