<?php

declare(strict_types=1);

namespace App\Enums;

/** Format d'un article ou d'un flux. */
enum ContentFormat: string
{
    case Article = 'article';
    case Video = 'video';
    case Podcast = 'podcast';
    case Magazine = 'magazine';
}
