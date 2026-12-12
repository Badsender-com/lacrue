<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * Mentions légales et vie privée (T34), rendues depuis docs/vie-privee.md : une seule source,
 * tenue à jour à chaque modification (CLAUDE.md). Les marqueurs {signup.pending_days} et
 * semblables prennent la valeur de config/lacrue.php.
 */
final class PrivacyController extends Controller
{
    public const SOURCE = 'docs/vie-privee.md';

    /**
     * Marqueurs remplacés, par liste blanche : un marqueur glissé par erreur vers une clé secrète
     * (identifiants IMAP, par exemple) reste affiché tel quel au lieu de révéler sa valeur.
     */
    public const MARKERS = '/\{((?:signup|send|fetch|freshness|feedback|admin_journal|admin_trusted_browsers|delivery|media_report|reconfirm|images)\.[a-z_]+|contact_email)\}/';

    public function __invoke(): View
    {
        $markdown = (string) file_get_contents(base_path(self::SOURCE));
        $markdown = (string) preg_replace_callback(
            self::MARKERS,
            static fn (array $m): string => is_scalar($value = config('lacrue.'.$m[1])) ? (string) $value : $m[0],
            $markdown,
        );

        // Source versionnée dans le dépôt ; HTML brut écarté et liens dangereux refusés quand même.
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return view('public.privacy', ['content' => $html]);
    }
}
