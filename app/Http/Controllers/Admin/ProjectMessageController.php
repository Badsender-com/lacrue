<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Sending\ProjectMessages;
use App\Http\Controllers\Controller;
use App\Models\ProjectMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Le mot de La Crue (T24) : écrire, publier, retirer ; voir combien d'abonnés l'ont reçu. */
final class ProjectMessageController extends Controller
{
    public function index(ProjectMessages $messages): View
    {
        return view('admin.project-message', [
            'active' => $messages->active()?->loadCount('deliveries'),
            'history' => ProjectMessage::query()->where('is_active', false)->withCount('deliveries')->latest('published_at')->limit(10)->get(),
            'max' => ProjectMessages::MAX_LENGTH,
        ]);
    }

    public function publish(Request $request, ProjectMessages $messages): RedirectResponse
    {
        $data = $request->validate(
            ['body' => ['required', 'string', 'max:'.ProjectMessages::MAX_LENGTH]],
            ['body.required' => 'Écrivez le mot avant de le publier.', 'body.max' => 'Le mot ne doit pas dépasser '.ProjectMessages::MAX_LENGTH.' caractères.'],
        );
        $messages->publish($data['body']);

        return redirect()->route('admin.project-message')->with('status', 'Mot publié : il partira dans le prochain envoi de chaque abonné.');
    }

    public function withdraw(ProjectMessages $messages): RedirectResponse
    {
        $messages->withdraw();

        return redirect()->route('admin.project-message')->with('status', 'Mot retiré : il ne part plus.');
    }
}
