<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Media\Organizations;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Organisations dont des médias sont membres (ADR 050) : liste, ajout, nom et site. */
final class OrganizationController extends Controller
{
    public function index(): View
    {
        return view('admin.organizations', [
            'organizations' => Organization::query()->withCount('media')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Organizations $organizations): RedirectResponse
    {
        return $this->save($request, 'new', fn (): Organization => $organizations->create($request->only(['name', 'website_url'])), 'ajoutée');
    }

    public function update(Request $request, Organization $organization, Organizations $organizations): RedirectResponse
    {
        // Champ vide : null (le site est effacé, le nom est refusé).
        $data = ['name' => $request->input('name'), 'website_url' => $request->input('website_url')];

        return $this->save($request, (string) $organization->id, fn (): Organization => $organizations->update($organization, $data), 'enregistrée');
    }

    /**
     * Chaque organisation a son formulaire : « form » dit lequel montre l'erreur et la saisie.
     *
     * @param  callable(): Organization  $operation
     */
    private function save(Request $request, string $form, callable $operation, string $done): RedirectResponse
    {
        try {
            $organization = $operation();
        } catch (ValidationException $e) {
            return redirect()->route('admin.organizations')->withErrors($e->errors())->withInput($request->only(['name', 'website_url']) + ['form' => $form]);
        }

        return redirect()->route('admin.organizations')->with('status', "{$organization->name} : {$done}.");
    }
}
