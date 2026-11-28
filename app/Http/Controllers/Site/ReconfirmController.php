<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Subscriptions\Reconfirmation;
use App\Domain\Subscriptions\ReconfirmLinks;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * « Vous lisez toujours ? » (T36, ADR 018). Le lien signé du bandeau ou du dernier message mène à
 * une page ; seul le bouton de la page (POST) reconfirme, et reprend les envois d'un abonné mis en
 * pause faute de réponse. Sans session ni cookie (ADR 009) : le formulaire renvoie à la même
 * adresse signée.
 */
final class ReconfirmController extends Controller
{
    public function show(Request $request, Subscriber $subscriber, Reconfirmation $reconfirmation): Response
    {
        if (! $this->stillValid($request, $subscriber)) {
            return self::gone();
        }

        return response()->view('public.reconfirm.ask', [
            'action' => $request->fullUrl(),
            'paused' => $subscriber->isReconfirmationPaused(),
            'eraseOn' => $this->day($reconfirmation->eraseDate($subscriber)),
        ]);
    }

    public function confirm(Request $request, Subscriber $subscriber, Reconfirmation $reconfirmation): Response
    {
        if (! $this->stillValid($request, $subscriber)) {
            return self::gone();
        }
        $wasPaused = $subscriber->isReconfirmationPaused();
        $reconfirmation->record($subscriber);

        return response()->view('public.reconfirm.done', ['resumed' => $wasPaused]);
    }

    /** Lien d'une inscription effacée, en attente ou remplacée par une nouvelle inscription. */
    public static function gone(): Response
    {
        return response()->view('public.link-expired', [
            'title' => 'Cette inscription n’existe plus',
            'message' => 'Ce lien ne vaut plus pour cette adresse : elle a été désinscrite, effacée après '.config('lacrue.reconfirm.erase_after_months').' mois de pause sans nouvelle de vous, ou inscrite de nouveau depuis. Pour recevoir de nouveau '.config('lacrue.instance_name').', inscrivez-vous sur la page d’accueil.',
        ], 410);
    }

    private function stillValid(Request $request, Subscriber $subscriber): bool
    {
        return $subscriber->status === SubscriberStatus::Active
            && ReconfirmLinks::matches($subscriber, (string) $request->query('v', ''));
    }

    private function day(?CarbonImmutable $at): ?string
    {
        return $at?->setTimezone((string) config('lacrue.timezone'))->locale('fr')->isoFormat('D MMMM YYYY');
    }
}
