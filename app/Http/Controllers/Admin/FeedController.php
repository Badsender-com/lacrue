<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Feeds\FeedEditor;
use App\Domain\Feeds\FeedTester;
use App\Enums\ContentFormat;
use App\Http\Controllers\Controller;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Flux d'un média dans l'administration : en ajouter un (podcast, vidéo…), en changer l'adresse, le format ou l'état. */
final class FeedController extends Controller
{
    public function store(Request $request, Media $media, FeedEditor $editor, FeedTester $tester): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'default_format' => ['nullable', Rule::enum(ContentFormat::class)],
        ]);

        $test = $tester->test($data['url']);
        $feed = $editor->add($media, $data['url'], ContentFormat::tryFrom((string) ($data['default_format'] ?? '')));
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
        ]);

        $editor->update($feed, [
            'url' => $data['url'],
            'default_format' => ContentFormat::tryFrom((string) ($data['default_format'] ?? '')),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->to(url()->previous().'#media-'.$feed->media_id)->with('status', 'Flux enregistré.');
    }
}
