<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Classification\Dictionary;
use App\Domain\Media\MediaSettings;
use App\Domain\Media\Organizations;
use App\Domain\Media\ThemeSuggestions;
use App\Enums\PaywallStatus;
use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Thèmes par défaut, statut payant et région des médias (T13). */
final class MediaSettingsController extends Controller
{
    public function index(Request $request, Dictionary $dictionary, ThemeSuggestions $suggestions, Organizations $organizations): View
    {
        $filter = (string) $request->query('filtre', 'tous');

        $organizationLabels = $organizations->labels();
        $organization = $request->query('organisation');
        $organization = is_string($organization) && isset($organizationLabels[$organization]) ? $organization : null;

        $media = Media::query()
            ->with(['organizations', 'themes' => fn ($q) => $q->orderBy('rank')])
            ->withCount(['articles', 'themes', 'feeds as active_feeds_count' => fn ($q) => $q->where('is_active', true)])
            ->when($filter === 'sans-theme', fn ($q) => $q->doesntHave('themes'))
            ->when($filter === 'sans-statut-payant', fn ($q) => $q->whereNull('paywall_status'))
            ->when($organization !== null, fn ($q) => $q->whereHas('organizations', fn ($o) => $o->where('slug', $organization)))
            ->get()
            ->sortBy([
                fn (Media $a, Media $b): int => ($a->themes_count > 0) <=> ($b->themes_count > 0),
                fn (Media $a, Media $b): int => strcasecmp($a->name, $b->name),
            ])
            ->values();

        return view('admin.media', [
            'media' => $media,
            'suggestions' => $suggestions->forMedia($media->pluck('id')->all()),
            'themes' => $dictionary->themeLabels(),
            'regions' => (array) config('lacrue.regions'),
            'paywallOptions' => ['' => 'Non renseigné', PaywallStatus::Free->value => 'Gratuit', PaywallStatus::Mixed->value => 'Mixte', PaywallStatus::Paid->value => 'Payant'],
            'filter' => $filter,
            'organizations' => $organizationLabels,
            'organization' => $organization,
            'progress' => [
                'total' => Media::query()->count(),
                'withTheme' => Media::query()->has('themes')->count(),
                'withPaywall' => Media::query()->whereNotNull('paywall_status')->count(),
            ],
        ]);
    }

    public function update(Request $request, MediaSettings $settings, Dictionary $dictionary): RedirectResponse
    {
        $themes = array_keys($dictionary->themeLabels());
        $data = $request->validate([
            'media' => ['array'],
            'media.*.themes' => ['array', 'max:2'],
            'media.*.themes.*' => ['nullable', Rule::in($themes)],
            'media.*.paywall' => ['nullable', Rule::enum(PaywallStatus::class)],
            'media.*.region' => ['nullable', Rule::in(array_keys((array) config('lacrue.regions')))],
        ], [
            'media.*.themes.*.in' => 'Ce thème n’existe pas dans le dictionnaire.',
            'media.*.region.in' => 'Cette région n’existe pas.',
        ]);

        $wanted = [];
        foreach ($data['media'] ?? [] as $id => $values) {
            $chosen = array_values(array_filter((array) ($values['themes'] ?? []), fn ($t): bool => is_string($t) && $t !== ''));
            if (count($chosen) === 2 && $chosen[0] === $chosen[1]) {
                return back()->withInput()->withErrors(['media' => 'Un média ne peut pas avoir deux fois le même thème.']);
            }
            $wanted[(int) $id] = [
                'themes' => $chosen,
                'paywall' => $values['paywall'] ?? null,
                'region' => $values['region'] ?? null,
            ];
        }

        $result = $settings->apply($wanted);

        return back()->with('status', sprintf('%d médias modifiés ; %d articles reclassés.', $result['changed'], $result['reclassified']));
    }
}
