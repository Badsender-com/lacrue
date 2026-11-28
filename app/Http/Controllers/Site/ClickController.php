<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Mail\ClickCounter;
use App\Http\Controllers\Controller;
use App\Models\Link;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Redirection d'un lien compté (T25) : compte le clic du jour pour le média, puis mène au média. */
final class ClickController extends Controller
{
    public function __invoke(Request $request, string $code, ClickCounter $counter): RedirectResponse|Response
    {
        $link = Link::query()->where('code', $code)->first();
        if ($link === null) {
            return response()->view('public.link-expired', [
                'message' => 'Ce lien ne mène nulle part : il a peut-être été mal copié.',
            ], 404);
        }

        if ($counter->countable($request)) {
            $counter->record($link->media_id, $link->kind);
        }

        // La cible vient de la base (adresse d'article lue dans un flux, limitée à http et https).
        return redirect()->away($link->target_url, 302)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
