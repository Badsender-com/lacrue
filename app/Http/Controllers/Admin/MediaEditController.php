<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Classification\Dictionary;
use App\Domain\Media\MediaEditor;
use App\Domain\Media\Organizations;
use App\Domain\Media\Subdivisions;
use App\Domain\Reputation\ListedDomains;
use App\Enums\PaywallStatus;
use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fiche d'un média dans l'administration : identité, images, réseaux, infolettre, soutien,
 * statut payant, région et thèmes. Les règles de saisie et le journal sont ceux de MediaEditor,
 * comme pour le serveur MCP (ADR 014) : ce contrôleur ne fait que mettre le formulaire en forme.
 */
final class MediaEditController extends Controller
{
    /** Champs texte du formulaire, passés tels quels à MediaEditor. */
    private const TEXT_FIELDS = ['name', 'website_url', 'description', 'country', 'logo_url', 'favicon_url', 'newsletter_url', 'mastodon_url', 'donation_url', 'subscription_url'];

    public function edit(Media $media, Dictionary $dictionary, Subdivisions $subdivisions, Organizations $organizations): View
    {
        $media->load(['organizations', 'themes' => fn ($q) => $q->orderBy('rank')]);

        return view('admin.media-edit', [
            'media' => $media,
            'countries' => (array) config('lacrue.country_labels'),
            'regions' => (array) config('lacrue.regions'),
            'themes' => $dictionary->themeLabels(),
            'organizations' => $organizations->labels(),
            'paywallOptions' => ['' => 'Non renseigné', PaywallStatus::Free->value => 'Gratuit', PaywallStatus::Mixed->value => 'Mixte', PaywallStatus::Paid->value => 'Payant'],
            'zoneLabels' => $media->subdivisions ? $subdivisions->labels($media->subdivisions) : [],
            'listedDomains' => ListedDomains::forMedia($media),
        ]);
    }

    public function update(Request $request, Media $media, MediaEditor $editor): RedirectResponse
    {
        $fields = [];
        foreach (self::TEXT_FIELDS as $field) {
            $fields[$field] = $this->text($request, $field);
        }
        $fields['has_newsletter'] = $request->boolean('has_newsletter');
        // Une adresse par ligne ; MediaEditor vérifie chacune et retire les doublons.
        $fields['social_links'] = $this->split($this->text($request, 'social_links'), '/\R/u');
        // Codes séparés par des virgules, des espaces ou des retours à la ligne (ADR 037).
        $fields['subdivisions'] = $this->split($this->text($request, 'subdivisions'), '/[\s,;]+/u');

        // Cases cochées ; MediaEditor refuse une organisation inconnue (ADR 050).
        $fields['organizations'] = array_values(array_filter((array) $request->input('organizations', []), 'is_string'));

        $themes = array_values(array_filter(array_map(fn ($t): string => is_string($t) ? $t : '', (array) $request->input('themes', [])), fn (string $t): bool => $t !== ''));

        // Tout ou rien : une erreur dans les réglages annule aussi la fiche.
        $result = DB::transaction(function () use ($editor, $media, $fields, $themes, $request): array {
            $editor->update($media, $fields);

            return $editor->settings($media, $themes, $this->text($request, 'paywall_status'), $this->text($request, 'region'), $request->boolean('single_subject'));
        });

        $message = "{$media->name} : fiche enregistrée.";
        if ($result['reclassified'] > 0) {
            $message .= " {$result['reclassified']} articles reclassés.";
        }

        return redirect()->route('admin.media.edit', $media)->with('status', $message);
    }

    /** Valeur texte d'un champ ; vide ou absente : null (le champ est effacé). */
    private function text(Request $request, string $field): ?string
    {
        $value = $request->input($field);

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /** @return list<string> */
    private function split(?string $value, string $pattern): array
    {
        return array_values(array_filter(array_map('trim', preg_split($pattern, (string) $value) ?: []), static fn (string $l): bool => $l !== ''));
    }
}
