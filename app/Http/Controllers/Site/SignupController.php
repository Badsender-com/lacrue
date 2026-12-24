<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\FormTokenCheck;
use App\Domain\Subscriptions\Signup;
use App\Domain\Subscriptions\SignupBudget;
use App\Domain\Subscriptions\SignupData;
use App\Enums\Frequency;
use App\Http\Controllers\Controller;
use App\Http\Forms\SubscriptionForm;
use App\Http\Forms\Text;
use App\Jobs\SendWelcomeLetter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;

/**
 * Inscription (T18). Comme le reste du site public, sans session ni cookie (ADR 009) :
 * une erreur réaffiche directement le formulaire, avec les choix déjà faits.
 */
final class SignupController extends Controller
{
    public function __construct(private readonly SubscriptionForm $form) {}

    public function show(): View
    {
        return $this->view($this->defaults(), new MessageBag);
    }

    public function store(Request $request, Signup $signup, FormToken $tokens, SignupBudget $budget): RedirectResponse|Response
    {
        $input = $this->form->normalize($request);

        // Robots (T19) : champ piège rempli, jeton absent, faux ou envoyé trop vite. On fait comme
        // si l'inscription était acceptée, sans rien garder ni journaliser : le robot n'apprend rien.
        $token = Text::of($request, 'form_token');
        $check = $tokens->check($token !== '' ? $token : null, Carbon::now()->toDateTimeImmutable());
        // Un jeton déjà utilisé (T46) est traité de même : une page lue une fois ne sert qu'une fois.
        if ($request->filled('website') || in_array($check, [FormTokenCheck::Invalid, FormTokenCheck::TooFast], true) || $budget->tokenUsed($token)) {
            return redirect()->route('signup.thanks', status: 303);
        }
        if ($check === FormTokenCheck::Expired) {
            return response($this->view($input, new MessageBag(['form' => 'Le formulaire est resté ouvert longtemps : vérifiez vos choix et envoyez-le de nouveau.'])), 422);
        }

        $validator = Validator::make($input, $this->form->rules(), $this->form->messages());
        if ($validator->fails()) {
            // Même jeton : une correction renvoyée aussitôt ne doit pas passer pour un robot.
            return response($this->view($input, $validator->errors(), $token), 422);
        }

        // Plafond de l'instance entière (T46) : au-delà, on le dit, sans rien garder.
        $now = Carbon::now()->getTimestamp();
        if ($budget->exhausted($now)) {
            return response($this->view($input, new MessageBag(['form' => 'Beaucoup d’inscriptions en ce moment : nous les avons suspendues un temps pour protéger nos envois. Réessayez un peu plus tard.']), $token), 429);
        }
        $budget->spend($token, $now);

        $subscriber = $signup->register(new SignupData(
            email: $input['email'],
            frequency: Frequency::from($input['frequency']),
            sendTimes: $this->form->sendTimes($input),
            weeklyDay: $input['frequency'] === Frequency::Weekly->value ? (int) $input['weekly_day'] : null,
            themes: $this->form->themes($input),
            regions: $this->form->regions($input),
            excludePaywalled: $input['exclude_paywalled'],
            otherLocalMedia: $input['other_local_media'],
            clicksConsent: $input['clicks_consent'],
            timezone: $this->form->timezone($input),
            subdivisions: $this->form->subdivisions($input),
            countries: $this->form->countryCodes($input),
        ));

        if ($subscriber !== null) {
            SendWelcomeLetter::dispatch($subscriber->id)->afterCommit();
        }

        // Même réponse que l'adresse soit nouvelle ou déjà inscrite (Signup).
        return redirect()->route('signup.thanks', status: 303);
    }

    public function thanks(): View
    {
        return view('public.signup-thanks');
    }

    /** @param  array<string, mixed>  $values */
    private function view(array $values, MessageBag $errors, ?string $formToken = null): View
    {
        return view('public.signup', [
            'values' => $values,
            'errors' => $errors,
            'formToken' => $formToken ?? app(FormToken::class)->issue(Carbon::now()->toDateTimeImmutable()),
            ...$this->form->options(),
        ]);
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        [$first, $second] = (array) config('lacrue.signup.default_times');

        return [
            'email' => '', 'frequency' => Frequency::Daily->value, 'time_1' => $first, 'time_2' => $second,
            'weekly_day' => (string) config('lacrue.signup.default_weekly_day'), 'timezone' => '', 'themes' => [], 'regions' => [], 'subdivisions' => [], 'countries' => [],
            'exclude_paywalled' => false, 'other_local_media' => false, 'media' => [], 'clicks_consent' => false,
        ];
    }
}
