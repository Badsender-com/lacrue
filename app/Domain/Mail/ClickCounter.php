<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Enums\LinkKind;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Comptage des clics (T25) : un nombre par média et par jour (clics vers les articles, et à part
 * vers l'infolettre du média). Rien sur la personne : ni adresse IP, ni cookie, ni identifiant.
 * Les robots de sécurité des messageries, les préchargements et les requêtes HEAD ouvrent les
 * liens sans lecteur : ils sont redirigés mais pas comptés.
 */
final class ClickCounter
{
    private const ROBOTS = '/bot|crawl|spider|slurp|preview|scan|barracuda|proofpoint|mimecast|symantec|forcepoint|safelinks|sophos|trend ?micro|fortiguard|zscaler|curl|wget|python|httpclient|okhttp|java\/|go-http|libwww|headless|phantom|axios|node-fetch/i';

    public function countable(Request $request): bool
    {
        $agent = (string) $request->userAgent();
        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose') ?? $request->header('X-Moz') ?? ''));

        return $request->isMethod('GET')
            && trim($agent) !== ''
            && preg_match(self::ROBOTS, $agent) !== 1
            && ! str_contains($purpose, 'prefetch')
            && ! str_contains($purpose, 'prerender');
    }

    public function record(int $mediaId, LinkKind $kind, ?Carbon $now = null): void
    {
        $date = ($now ?? Carbon::now())->copy()->setTimezone((string) config('lacrue.timezone'))->toDateString();
        $column = $kind === LinkKind::Newsletter ? 'newsletter_clicks' : 'clicks';

        DB::table('click_counts')->insertOrIgnore(['media_id' => $mediaId, 'date' => $date, 'clicks' => 0, 'newsletter_clicks' => 0]);
        DB::table('click_counts')->where('media_id', $mediaId)->where('date', $date)->increment($column);
    }
}
