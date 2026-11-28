<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

enum DiagnosticStatus: string
{
    case Included = 'included';                       // repris dans les lettres
    case IncludedWithIssues = 'included_with_issues'; // repris, avec des points à améliorer
    case NotIncluded = 'not_included';                // pas encore repris
}
