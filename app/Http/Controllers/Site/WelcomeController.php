<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Subscriptions\Confirmation;
use App\Domain\Subscriptions\SignupStats;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Pages ouvertes par la lettre de bienvenue (ADR 007). Le lien signé mène à une page ; seul le
 * bouton de la page (POST) agit. Sans session ni cookie (ADR 009) : le formulaire renvoie
 * à la même adresse signée.
 */
final class WelcomeController extends Controller
{
    public function showConfirm(Request $request, Subscriber $subscriber): View|Response
    {
        if ($subscriber->status === SubscriberStatus::Unsubscribed) {
            return $this->gone();
        }

        return view('public.welcome.confirm', [
            'subscriber' => $subscriber,
            'action' => $request->fullUrl(),
            'alreadyConfirmed' => $subscriber->status !== SubscriberStatus::Pending,
        ]);
    }

    public function confirm(Subscriber $subscriber, Confirmation $confirmation): View|Response
    {
        if ($subscriber->status === SubscriberStatus::Unsubscribed) {
            return $this->gone();
        }

        $confirmed = $confirmation->confirm($subscriber);

        return view('public.welcome.confirmed', ['subscriber' => $subscriber->refresh(), 'justConfirmed' => $confirmed]);
    }

    public function showDecline(Request $request, Subscriber $subscriber): View
    {
        return view('public.welcome.decline', ['action' => $request->fullUrl()]);
    }

    public function decline(Subscriber $subscriber, SignupStats $stats): View
    {
        DB::transaction(function () use ($subscriber, $stats): void {
            $fresh = Subscriber::query()->lockForUpdate()->find($subscriber->id);
            if ($fresh === null) {
                return;
            }
            if ($fresh->status === SubscriberStatus::Pending) {
                $stats->increment('welcome_unsubscribes');
            }
            $fresh->delete(); // préférences et choix de médias suivent (clés étrangères en cascade)
        });

        return view('public.welcome.declined');
    }

    /** Inscription désinscrite depuis : le lien de la lettre de bienvenue ne vaut plus. */
    private function gone(): Response
    {
        return response()->view('public.link-expired', [
            'title' => 'Cette inscription n’existe plus',
            'message' => 'Cette adresse a été désinscrite. Pour recevoir de nouveau '.config('lacrue.instance_name').', inscrivez-vous sur la page d’accueil.',
        ], 410);
    }
}
