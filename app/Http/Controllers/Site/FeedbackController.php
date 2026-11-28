<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\FormTokenCheck;
use App\Http\Controllers\Controller;
use App\Http\Forms\Text;
use App\Models\Feedback;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;

/**
 * Formulaire de retour des testeurs (T27), sans session ni cookie (ADR 009). Anonyme : on ne garde
 * ni adresse email, ni adresse IP, ni lien avec un abonné ; le lien de la lettre ne porte rien
 * qui identifie le lecteur.
 */
final class FeedbackController extends Controller
{
    public function show(): View
    {
        return $this->view(['relevance' => '', 'misfiled' => '', 'comment' => ''], new MessageBag);
    }

    public function store(Request $request, FormToken $tokens): RedirectResponse|Response
    {
        $input = [
            'relevance' => Text::of($request, 'relevance'),
            // Le navigateur compte un retour à la ligne pour un caractère mais l'envoie en CRLF.
            'misfiled' => trim(str_replace("\r\n", "\n", Text::of($request, 'misfiled'))),
            'comment' => trim(str_replace("\r\n", "\n", Text::of($request, 'comment'))),
        ];

        // Robots : même parade que l'inscription (T19), sans rien garder.
        $token = Text::of($request, 'form_token');
        $check = $tokens->check($token !== '' ? $token : null, Carbon::now()->toDateTimeImmutable());
        if ($request->filled('website') || in_array($check, [FormTokenCheck::Invalid, FormTokenCheck::TooFast], true)) {
            return redirect()->route('feedback.thanks', status: 303);
        }
        if ($check === FormTokenCheck::Expired) {
            return response($this->view($input, new MessageBag(['form' => 'Le formulaire est resté ouvert longtemps : relisez votre message et envoyez-le de nouveau.'])), 422);
        }

        $max = (int) config('lacrue.feedback.max_length', 2000);
        $maxText = number_format($max, 0, ',', "\u{202F}");
        $validator = Validator::make($input, [
            'relevance' => ['nullable', Rule::in(array_keys(Feedback::RELEVANCE))],
            'misfiled' => ['nullable', 'string', "max:{$max}"],
            'comment' => ['nullable', 'string', "max:{$max}"],
        ], [
            'relevance.in' => 'Choisissez une des réponses proposées.',
            'misfiled.max' => "Votre texte dépasse {$maxText} caractères : raccourcissez-le.",
            'comment.max' => "Votre texte dépasse {$maxText} caractères : raccourcissez-le.",
        ]);
        $validator->after(function ($validator) use ($input): void {
            if ($input['relevance'] === '' && $input['misfiled'] === '' && $input['comment'] === '') {
                $validator->errors()->add('form', 'Répondez à au moins une question pour envoyer votre avis.');
            }
        });
        if ($validator->fails()) {
            // Même jeton : une correction renvoyée aussitôt ne doit pas passer pour un robot.
            return response($this->view($input, $validator->errors(), $token), 422);
        }

        Feedback::create([
            'relevance' => $input['relevance'] !== '' ? $input['relevance'] : null,
            'misfiled' => $input['misfiled'] !== '' ? $input['misfiled'] : null,
            'comment' => $input['comment'] !== '' ? $input['comment'] : null,
        ]);

        return redirect()->route('feedback.thanks', status: 303);
    }

    public function thanks(): View
    {
        return view('public.feedback.thanks');
    }

    /** @param  array{relevance: string, misfiled: string, comment: string}  $values */
    private function view(array $values, MessageBag $errors, ?string $formToken = null): View
    {
        return view('public.feedback.form', [
            'values' => $values,
            'errors' => $errors,
            'choices' => Feedback::RELEVANCE,
            'max' => (int) config('lacrue.feedback.max_length', 2000),
            'formToken' => $formToken ?? app(FormToken::class)->issue(Carbon::now()->toDateTimeImmutable()),
        ]);
    }
}
