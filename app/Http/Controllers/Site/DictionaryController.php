<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Classification\Dictionary;
use App\Http\Controllers\Controller;
use App\Models\AdminChange;
use Illuminate\Contracts\View\View;

/**
 * Les mots du classement, publics (ADR 016) : racines et mots exclus (ADR 031) de chaque thème, et
 * l'historique daté de leurs changements, sans le nom de la personne qui les a faits.
 */
final class DictionaryController extends Controller
{
    public function __invoke(Dictionary $dictionary): View
    {
        $history = AdminChange::query()->where('action', 'dictionary.words')->latest('id')->limit(100)->get()
            ->map(function (AdminChange $change) use ($dictionary): array {
                $before = (array) (($change->before ?? [])['words'] ?? []);
                $after = (array) (($change->after ?? [])['words'] ?? []);
                $excludedBefore = (array) (($change->before ?? [])['exclusions'] ?? []);
                $excludedAfter = (array) (($change->after ?? [])['exclusions'] ?? []);

                return [
                    'date' => $change->created_at->setTimezone((string) config('lacrue.timezone')),
                    'theme' => $dictionary->themeLabels()[(string) $change->subject_label] ?? (string) $change->subject_label,
                    'added' => array_values(array_diff($after, $before)),
                    'removed' => array_values(array_diff($before, $after)),
                    'excluded' => array_values(array_diff($excludedAfter, $excludedBefore)),
                    'unexcluded' => array_values(array_diff($excludedBefore, $excludedAfter)),
                ];
            });

        return view('public.dictionary', [
            'themes' => $dictionary->themeLabels(),
            'words' => $dictionary->themeWords(),
            'exclusions' => $dictionary->themeExclusions(),
            'history' => $history,
            'retention' => (int) config('lacrue.admin_journal.retention_days'),
        ]);
    }
}
