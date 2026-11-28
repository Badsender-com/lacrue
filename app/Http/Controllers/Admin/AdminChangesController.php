<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminChange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Journal des modifications (ADR 014) : les 200 dernières, filtrables par source. */
final class AdminChangesController extends Controller
{
    public function __invoke(Request $request): View
    {
        $source = in_array($request->query('source'), ['admin', 'mcp', 'commande'], true) ? (string) $request->query('source') : null;

        return view('admin.changes', [
            'changes' => AdminChange::query()->with('user:id,name')
                ->when($source !== null, fn ($q) => $q->where('source', $source))
                ->latest('id')->limit(200)->get(),
            'source' => $source,
            'retention' => (int) config('lacrue.admin_journal.retention_days'),
        ]);
    }
}
