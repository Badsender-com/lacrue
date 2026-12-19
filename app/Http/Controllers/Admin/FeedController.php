<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Feeds\ExcludedPaths;
use App\Domain\Feeds\FeedEditor;
use App\Domain\Feeds\FeedTester;
use App\Enums\ContentFormat;
use App\Enums\Paywalled;
use App\Http\Controllers\Controller;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Flux d'un média dans l'administration : en ajouter un (podcast, vidéo…), en changer l'adresse, le format,
 * les débuts de chemin à ne pas collecter (ADR 028) ou l'état.
 */
final class FeedController extends Controller
{
    /** Longueur de la saisie des débuts de chemin : de quoi écrire la liste entière (ExcludedPaths la borne ensuite). */
    private const EXCLUDED_PATHS_MAX = (ExcludedPaths::MAX_LENGTH + 1) * ExcludedPaths::MAX_PATHS;

    public function store(Request $request, Media $media, FeedEditor $editor, FeedTester $tester): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'default_format' => ['nullable', Rule::enum(ContentFormat::class)],
            'excluded_paths' => ['nullable', 'string', 'max:'.self::EXCLUDED_PATHS_MAX],
            'default_genre' => ['nullable', Rule::in(array_keys(Feed::GENRES))],
        ]);

        $excluded = FeedEditor::excludedPaths($data['excluded_paths'] ?? null); // vérifié avant de tester le flux
        $test = $tester->test($data['url']);
        $feed = $editor->add($media, $data['url'], ContentFormat::tryFrom((string) ($data['default_format'] ?? '')), excludedPaths: $excluded->paths, genre: $data['default_genre'] ?? null, outsideMediaRegion: $request->boolean('outside_media_region'), outsideLetters: $request->boolean('outside_letters'));
        $message = $test['ok']
            ? "{$media->name} : flux ajouté ({$test['items']} articles lus)."
            : "{$media->name} : flux ajouté, mais illisible pour l’instant : {$test['error']}";

        return redirect()->to(route('admin.follow-up', ['statut' => 'tous']).'#media-'.$feed->media_id)->with('status', $message);
    }

    public function update(Request $request, Feed $feed, FeedEditor $editor): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'default_format' => ['nullable', Rule::enum(ContentFormat::class)],
            'excluded_paths' => ['nullable', 'string', 'max:'.self::EXCLUDED_PATHS_MAX],
            'default_genre' => ['nullable', Rule::in(array_keys(Feed::GENRES))],
            'default_paywalled' => ['nullable', Rule::in(['yes', 'no'])],
            'default_theme' => ['nullable', 'string', 'max:60'],
            'max_size_mb' => ['nullable', 'integer', 'min:0', 'max:'.Feed::MAX_SIZE_MB_CEILING],
        ]);

        $editor->update($feed, [
            'url' => $data['url'],
            'default_format' => ContentFormat::tryFrom((string) ($data['default_format'] ?? '')),
            'is_active' => $request->boolean('is_active'),
            'excluded_paths' => $data['excluded_paths'] ?? null,
            'default_genre' => $data['default_genre'] ?? null,
            'default_paywalled' => Paywalled::tryFrom((string) ($data['default_paywalled'] ?? '')),
            'default_theme' => $data['default_theme'] ?? null,
            'outside_media_region' => $request->boolean('outside_media_region'),
            'outside_letters' => $request->boolean('outside_letters'),
            'max_size_mb' => isset($data['max_size_mb']) ? (int) $data['max_size_mb'] : null,
        ]);

        return redirect()->to(url()->previous().'#media-'.$feed->media_id)->with('status', 'Flux enregistré.');
    }
}
