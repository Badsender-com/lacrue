<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Delivery\DeliveryEvents;
use App\Domain\Delivery\WebhookSignature;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Webhooks Sweego (T35, ADR 006) : rebonds et plaintes. La signature est vérifiée avant toute
 * lecture du corps ; sans secret configuré, la route n'existe pas. Ni session, ni cookie.
 */
final class SweegoWebhookController extends Controller
{
    private const MAX_BODY_BYTES = 65_536;

    public function __invoke(Request $request, DeliveryEvents $events): Response
    {
        $secret = (string) config('services.sweego.webhook_secret', '');
        abort_if($secret === '', 404);

        $body = $request->getContent();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return response('', 413);
        }

        $id = (string) $request->header('webhook-id', '');
        $valid = (new WebhookSignature($secret))->isValid(
            $id,
            (string) $request->header('webhook-timestamp', ''),
            (string) $request->header('webhook-signature', ''),
            $body,
            Carbon::now()->getTimestamp(),
        );
        if (! $valid) {
            return response('', 401);
        }

        // Sweego renvoie un événement non acquitté : on ne le traite qu'une fois.
        $seen = 'sweego-webhook:'.hash('sha256', $id);
        if (! Cache::add($seen, true, now()->addDay())) {
            return response('', 200);
        }

        $event = json_decode($body, true, 16);
        if (! is_array($event)) {
            return response('', 400);
        }
        try {
            $events->handle($event);
        } catch (Throwable $e) {
            // Échec du traitement : Sweego réessaiera, l'événement ne doit pas passer pour traité.
            Cache::forget($seen);

            throw $e;
        }

        return response('', 200);
    }
}
