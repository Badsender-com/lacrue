<?php

declare(strict_types=1);

namespace App\Enums;

/** Raison d'un thème dans le classement (article_themes.source). */
enum ThemeSource: string
{
    case MediaDefault = 'media_default';
    case Category = 'category';
    case Keywords = 'keywords';
    case Place = 'place';
}
