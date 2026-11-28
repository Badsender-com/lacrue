<?php

declare(strict_types=1);

namespace App\Enums;

/** Nature d'un lien de redirection : lire l'article, ou s'abonner à l'infolettre du média. */
enum LinkKind: string
{
    case Article = 'article';
    case Newsletter = 'newsletter';
}
