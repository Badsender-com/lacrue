<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\AdminOperation;
use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryEditor;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Les racines de mots de chaque thème (ADR 016) : essai, puis enregistrement. */
final class DictionaryController extends Controller
{
    public function index(Dictionary $dictionary): View
    {
        return view('admin.dictionary', [
            'themes' => $dictionary->themeLabels(),
            'words' => $dictionary->themeWords(),
            'days' => DictionaryEditor::RECLASSIFY_DAYS,
        ]);
    }

    public function update(Request $request, Dictionary $dictionary, DictionaryEditor $editor, AdminOperation $operation): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys($dictionary->themeLabels()))],
            'add' => ['nullable', 'string', 'max:500'],
            'remove' => ['array'],
            'remove.*' => ['string', 'max:60'],
        ]);
        $add = array_values(array_filter(array_map('trim', explode(',', (string) ($data['add'] ?? ''))), fn (string $w): bool => $w !== ''));
        $apply = $request->input('mode') === 'apply';

        $run = $operation->run(fn (): array => $editor->change($data['theme'], $add, array_values($data['remove'] ?? [])), $apply);
        $r = $run['result'];

        return redirect()->to(route('admin.dictionary').'#theme-'.$data['theme'])
            ->withInput($apply ? [] : $request->only(['theme', 'add', 'remove']))
            ->with('status', sprintf(
                '%s%s : %d ajoutée(s), %d retirée(s) ; %d articles sur %d des %d derniers jours %s de thème.',
                $apply ? '' : 'Essai, rien n’est enregistré. ',
                $dictionary->themeLabels()[$r['theme']] ?? $r['theme'],
                count($r['added']), count($r['removed']), $r['articles_changed'], $r['articles_checked'], DictionaryEditor::RECLASSIFY_DAYS,
                $apply ? 'ont changé' : 'changeraient',
            ).($r['already_out_of_date'] > 0 ? sprintf(
                ' À part : %d articles étaient classés avec un dictionnaire plus ancien%s.',
                $r['already_out_of_date'], $apply ? ' et ont été remis à jour' : ' (ils seront remis à jour en enregistrant)',
            ) : ''))
            ->with('examples', $r['examples']);
    }
}
