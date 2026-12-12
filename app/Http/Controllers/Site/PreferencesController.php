<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Selection\DiversityPicker;
use App\Domain\Sending\SendPlan;
use App\Domain\Subscriptions\Confirmation;
use App\Domain\Subscriptions\Preferences;
use App\Domain\Subscriptions\Reconfirmation;
use App\Domain\Subscriptions\Timezones;
use App\Enums\FollowStatus;
use App\Enums\Frequency;
use App\Enums\SubscriberMediaMode;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Http\Forms\SubscriptionForm;
use App\Http\Forms\Text;
use App\Models\Media;
use App\Models\Subscriber;
use App\Models\SubscriberPreference;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;

/**
 * Centre de préférences (T21), sans mot de passe : la clé secrète de l'abonné, dans l'adresse,
 * donne accès à ses réglages. Sans session ni cookie (ADR 009). La page ne doit pas fuiter
 * cette adresse : pas de référent vers les sites des médias, pas de cache, pas d'indexation.
 */
final class PreferencesController extends Controller
{
    public function __construct(private readonly SubscriptionForm $form) {}

    public function show(Request $request, string $key): Response
    {
        $subscriber = $this->find($key);

        return $this->page($subscriber, $this->values($subscriber), new MessageBag, $this->notice($request));
    }

    public function update(Request $request, string $key, Preferences $preferences): RedirectResponse|Response
    {
        $subscriber = $this->find($key);
        $input = $this->form->normalize($request, preferences: true);
        $validator = Validator::make($input, $this->form->rules(preferences: true), $this->form->messages());
        if ($validator->fails()) {
            return $this->page($subscriber, $input, $validator->errors(), null, 422);
        }

        $choices = $this->form->mediaChoices($input);
        $preferences->update($subscriber, [
            'frequency' => Frequency::from($input['frequency']),
            'send_times' => $this->form->sendTimes($input),
            'weekly_day' => $input['frequency'] === Frequency::Weekly->value ? (int) $input['weekly_day'] : null,
            'themes' => $this->form->themes($input),
            'countries' => $this->form->countryCodes($input),
            'regions' => $this->form->regions($input),
            'subdivisions' => $this->form->subdivisions($input) ?: null,
            'formats' => $this->form->formats($input),
            'investigations_only' => $input['investigations_only'],
            'exclude_paywalled' => $input['exclude_paywalled'],
            'other_local_media' => $input['other_local_media'],
            'max_items' => (int) $input['max_items'],
            'timezone' => $this->form->timezone($input),
        ], $choices['priority'], $choices['excluded'], $input['clicks_consent']);

        return $this->back($key, 'enregistre');
    }

    /** Un seul média, depuis le lien « plus ou moins de ce média » de la lettre : la visite ne change rien. */
    public function showMedia(string $key, int $media): Response
    {
        $subscriber = $this->find($key);
        $item = $this->mediaOrFail($media);

        return $this->private(response()->view('public.preferences-media', [
            'key' => $key,
            'media' => $item,
            'current' => $this->currentChoice($subscriber, $item->id),
            'choices' => self::mediaChoices(),
            'saved' => false,
        ]));
    }

    public function updateMedia(Request $request, string $key, int $media, Preferences $preferences): Response
    {
        $subscriber = $this->find($key);
        $item = $this->mediaOrFail($media);
        $choice = Text::of($request, 'choice');
        if (! array_key_exists($choice, self::mediaChoices())) {
            // Rien n'est changé sans choix explicite (préchargement, envoi vide).
            return $this->private(response()->view('public.preferences-media', [
                'key' => $key, 'media' => $item, 'current' => $this->currentChoice($subscriber, $item->id), 'choices' => self::mediaChoices(), 'saved' => false,
            ], 422));
        }
        $preferences->setMediaChoice($subscriber, $item->id, match ($choice) {
            'priority' => SubscriberMediaMode::Priority,
            'excluded' => SubscriberMediaMode::Excluded,
            default => null,
        });

        return $this->private(response()->view('public.preferences-media', [
            'key' => $key, 'media' => $item, 'current' => $choice, 'choices' => self::mediaChoices(), 'saved' => true,
        ]));
    }

    public function confirm(string $key, Confirmation $confirmation): RedirectResponse
    {
        $confirmation->confirm($this->find($key));

        return $this->back($key, 'confirme');
    }

    public function pause(Request $request, string $key, Preferences $preferences): RedirectResponse|Response
    {
        $subscriber = $this->find($key);
        $duration = Text::of($request, 'duration');
        if (! array_key_exists($duration, Preferences::PAUSES)) {
            return $this->page($subscriber, $this->values($subscriber), new MessageBag(['duration' => 'Choisissez une durée de pause.']), null, 422);
        }
        $preferences->pause($subscriber, $duration);

        return $this->back($key, 'pause');
    }

    public function resume(string $key, Preferences $preferences): RedirectResponse
    {
        $preferences->resume($this->find($key));

        return $this->back($key, 'reprise');
    }

    public function unsubscribe(string $key, Preferences $preferences): Response
    {
        $preferences->unsubscribe($this->find($key));

        return $this->private(response()->view('public.preferences-done', [
            'title' => 'Votre adresse est effacée',
            'message' => 'Vous ne recevrez plus de lettre. Nous avons effacé votre adresse et vos réglages ; le lien de vos réglages ne fonctionne plus. Vous pouvez vous réinscrire quand vous voulez.',
        ]));
    }

    /**
     * Choix proposés pour un média (mêmes valeurs que le centre de préférences), plafond lu dans la configuration.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function mediaChoices(): array
    {
        $max = app(DiversityPicker::class)->priorityCap();

        return [
            'priority' => ['Prioritaire', "Choisi avant les autres médias dans vos thèmes, jusqu’à {$max} articles par rubrique au lieu d’un."],
            'included' => ['Normal', 'Il entre dans le tirage au sort, comme les autres médias.'],
            'excluded' => ['Ne plus recevoir', 'Plus aucun article de ce média dans vos lettres.'],
        ];
    }

    private function currentChoice(Subscriber $subscriber, int $mediaId): string
    {
        return match ($subscriber->mediaChoices->firstWhere('media_id', $mediaId)?->mode) {
            SubscriberMediaMode::Priority => 'priority',
            SubscriberMediaMode::Excluded => 'excluded',
            default => 'included',
        };
    }

    private function mediaOrFail(int $id): Media
    {
        // Tout média dont les articles peuvent figurer dans une lettre (repris, ou passé « à suivre »
        // alors que ses articles récents y sont encore), jamais un média écarté.
        return Media::query()->with('themes')->whereKey($id)
            ->where(fn ($q) => $q->where('follow_status', '!=', FollowStatus::Excluded->value)->orWhereNull('follow_status'))
            ->first()
            ?? throw new HttpResponseException($this->private(response()->view('public.link-expired', [
                'title' => 'Ce média n’est plus repris',
                'message' => 'Ses articles n’entrent plus dans les lettres. Vos autres réglages restent accessibles par le lien “Personnaliser ma lettre”, en haut de chaque lettre.',
            ], 404)));
    }

    private function find(string $key): Subscriber
    {
        $subscriber = Subscriber::query()
            ->with(['preferences', 'mediaChoices'])
            ->where('preferences_key', $key)
            ->where('status', '!=', SubscriberStatus::Unsubscribed)
            ->first();

        return $subscriber ?? throw new HttpResponseException($this->private(response()->view('public.link-expired', [
            'message' => 'Le lien de vos réglages a peut-être changé après une désinscription, ou il a été mal copié. Le bon lien est “Personnaliser ma lettre”, en haut de chaque lettre.',
        ], 404)));
    }

    /** @return array<string, mixed> valeurs du formulaire tirées des réglages enregistrés */
    private function values(Subscriber $subscriber): array
    {
        $p = $subscriber->preferences;
        [$first, $second] = (array) config('lacrue.signup.default_times');
        $times = $p instanceof SubscriberPreference ? $p->send_times : [];
        $media = [];
        foreach ($subscriber->mediaChoices as $choice) {
            $media[$choice->media_id] = $choice->mode === SubscriberMediaMode::Priority ? 'priority' : 'excluded';
        }

        return [
            'frequency' => $p?->frequency->value ?? Frequency::Daily->value,
            'time_1' => $times[0] ?? $first,
            'time_2' => $times[1] ?? $second,
            'weekly_day' => (string) ($p->weekly_day ?? config('lacrue.signup.default_weekly_day')),
            'timezone' => $p instanceof SubscriberPreference ? $p->zone() : '',
            'themes' => $p->themes ?? [],
            'regions' => $p->regions ?? [],
            'subdivisions' => $p->subdivisions ?? [],
            'countries' => $this->form->countryKeys($p->countries ?? []),
            'formats' => $p->formats ?? [],
            'investigations_only' => (bool) $p?->investigations_only,
            'exclude_paywalled' => (bool) $p?->exclude_paywalled,
            'other_local_media' => (bool) $p?->other_local_media,
            'max_items' => (string) ($p->max_items ?? config('lacrue.signup.default_max_items')),
            'media' => $media,
            'clicks_consent' => $subscriber->clicks_consent,
        ];
    }

    /** @param  array<string, mixed>  $values */
    private function page(Subscriber $subscriber, array $values, MessageBag $errors, ?string $notice, int $status = 200): Response
    {
        $p = $subscriber->preferences;
        $paused = $subscriber->paused_until?->isFuture() ? $subscriber->paused_until : null;
        $next = null;
        // Pause faute de réponse à « Vous lisez toujours ? » (T36) : rien ne part avant la reprise.
        $eraseAt = app(Reconfirmation::class)->eraseDate($subscriber);
        if ($subscriber->status === SubscriberStatus::Active && $eraseAt === null && $p instanceof SubscriberPreference) {
            // Dans le fuseau du lecteur, et comme le fera l'envoi (SendPlan) : pas d'heure déjà servie ce jour-là.
            $next = app(SendPlan::class)->next($subscriber, $p, CarbonImmutable::now());
        }
        $zone = $p instanceof SubscriberPreference ? $p->zone() : Timezones::instance();
        $pausedUntil = $paused?->setTimezone($zone)->locale('fr')->isoFormat('dddd D MMMM YYYY');
        // « 8 h », « 18 h 30 » : les minutes seulement quand il y en a.
        $local = $next?->setTimezone($zone)->locale('fr');
        $nextSend = $local?->isoFormat($local->minute === 0 ? 'dddd D MMMM YYYY [à] H [h]' : 'dddd D MMMM YYYY [à] H [h] mm');

        $options = $this->form->options();
        $priority = $options['media']->whereIn('id', array_keys(array_filter($values['media'], static fn (string $c): bool => $c === 'priority')))->values();

        return $this->private(response()->view('public.preferences', [
            'key' => $subscriber->preferences_key,
            'maskedEmail' => self::mask($subscriber->email),
            'pending' => $subscriber->status === SubscriberStatus::Pending,
            'pausedUntil' => $pausedUntil,
            // Jour du calendrier de l'instance, où se comptent les délais de reconfirmation (ADR 018, 022).
            'reconfirmationEraseOn' => $eraseAt?->setTimezone(Timezones::instance())->locale('fr')->isoFormat('D MMMM YYYY'),
            'nextSend' => $nextSend,
            'zoneLabel' => Timezones::shortLabel($zone),
            'notice' => $this->noticeText($notice, $pausedUntil, $nextSend),
            'values' => $values,
            'errors' => $errors,
            'pauses' => Preferences::PAUSES,
            'priorityMedia' => $priority,
            ...$options,
        ], $status));
    }

    /** Action qui vient d'être enregistrée, d'après l'adresse de retour (sans session). */
    private function notice(Request $request): ?string
    {
        foreach (['enregistre', 'confirme', 'pause', 'reprise'] as $flag) {
            if ($request->query->has($flag)) {
                return $flag;
            }
        }

        return null;
    }

    /**
     * Message de succès : ce qui est fait (titre), puis ce qui suit.
     *
     * @return array{0: string, 1: string}|null
     */
    private function noticeText(?string $flag, ?string $pausedUntil, ?string $nextSend): ?array
    {
        return match ($flag) {
            'enregistre' => ['Vos réglages sont enregistrés', 'Ils s’appliquent à la prochaine lettre.'],
            'confirme' => ['Inscription confirmée', 'Vos lettres arrivent désormais selon vos réglages.'],
            'pause' => ['Pause enregistrée', $pausedUntil !== null ? "Vos lettres reprennent d’elles-mêmes le {$pausedUntil}." : 'Vos lettres reprennent d’elles-mêmes à la fin de la pause.'],
            'reprise' => ['Vos lettres reprennent', $nextSend !== null ? "Prochaine lettre : {$nextSend}." : 'Elles partent de nouveau selon vos réglages.'],
            default => null,
        };
    }

    private function back(string $key, string $flag): RedirectResponse
    {
        return redirect()->to(route('preferences.show', ['key' => $key]).'?'.$flag.'=1', 303);
    }

    /** La page porte un secret dans son adresse : ni cache, ni référent, ni indexation. */
    private function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** « camille@exemple.fr » → « c•••••@exemple.fr ». */
    public static function mask(string $email): string
    {
        $at = (int) mb_strrpos($email, '@');

        return mb_substr($email, 0, 1).str_repeat('•', max(1, mb_strlen(mb_substr($email, 0, $at)) - 1)).mb_substr($email, $at);
    }
}
