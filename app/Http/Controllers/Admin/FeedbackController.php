<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Retours anonymes des testeurs (T27), du plus récent au plus ancien. */
final class FeedbackController extends Controller
{
    public function index(): View
    {
        $counts = Feedback::query()->whereNotNull('relevance')->selectRaw('relevance, count(*) as total')->groupBy('relevance')->pluck('total', 'relevance');

        return view('admin.feedback', [
            'items' => Feedback::query()->orderByDesc('created_at')->orderByDesc('id')->paginate(50),
            'counts' => collect(Feedback::RELEVANCE)->map(fn (string $label, string $key): int => (int) ($counts[$key] ?? 0)),
            'labels' => Feedback::RELEVANCE,
            'retention' => (int) config('lacrue.feedback.retention_days', 180),
            'linkInLetters' => (bool) config('lacrue.feedback.link_in_letters'),
        ]);
    }

    public function destroy(Request $request, Feedback $feedback): RedirectResponse
    {
        $feedback->delete();
        $page = max(1, $request->integer('page', 1));

        return redirect()->route('admin.feedback', $page > 1 ? ['page' => $page] : [])->with('status', 'Retour effacé.');
    }
}
