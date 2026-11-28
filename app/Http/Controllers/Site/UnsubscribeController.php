<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Subscriptions\Preferences;
use App\Domain\Subscriptions\UnsubscribeLinks;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Désinscription des éditions (T23). Le POST désinscrit tout de suite, sans confirmation : c'est
 * ce que font les messageries avec `List-Unsubscribe-Post` (RFC 8058). Le lien visible en pied
 * de lettre mène à une page avec un bouton : la visite seule ne fait rien. Sans session ni
 * cookie (ADR 009).
 */
final class UnsubscribeController extends Controller
{
    public function show(Request $request, Subscriber $subscriber): Response
    {
        if (! $this->stillValid($request, $subscriber)) {
            return $this->already();
        }

        return response()->view('public.unsubscribe', ['action' => $request->fullUrl()]);
    }

    public function unsubscribe(Request $request, Subscriber $subscriber, Preferences $preferences): Response
    {
        if (! $this->stillValid($request, $subscriber)) {
            return $this->already();
        }
        $preferences->unsubscribe($subscriber);

        return response()->view('public.preferences-done', [
            'title' => 'Votre adresse est effacée',
            'message' => 'Vous ne recevrez plus de lettre. Nous avons effacé votre adresse et vos réglages. Vous pouvez vous réinscrire quand vous voulez.',
        ]);
    }

    private function stillValid(Request $request, Subscriber $subscriber): bool
    {
        return $subscriber->status !== SubscriberStatus::Unsubscribed
            && UnsubscribeLinks::matches($subscriber, (string) $request->query('v', ''));
    }

    private function already(): Response
    {
        return response()->view('public.link-expired', [
            'title' => 'Cette adresse est déjà désinscrite',
            'message' => 'Ce lien a déjà servi, ou l’adresse s’est inscrite de nouveau depuis : il ne fonctionne plus. Pour vous désinscrire, utilisez le lien “Me désinscrire” de la dernière lettre reçue.',
        ], 410);
    }
}
