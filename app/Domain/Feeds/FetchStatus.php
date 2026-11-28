<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

enum FetchStatus: string
{
    /** 2xx : un corps à lire. */
    case Ok = 'ok';

    /** 304 : rien n'a changé depuis la dernière lecture. */
    case NotModified = 'not_modified';

    /** Erreur HTTP, réseau, délai dépassé ou corps trop gros. */
    case Error = 'error';
}
