@extends('admin.layout')

@section('title', 'Journal des modifications')

@push('styles')
<style>
    .tabs { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0; margin: 1rem 0; list-style: none; }
    .tabs a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 .9rem; border: 1px solid var(--rule); background: var(--sheet); text-decoration: none; color: var(--ink); font: 700 .95rem/1 Arial, sans-serif; }
    .tabs a[aria-current="page"] { border: 2px solid var(--ink); }
    table { border-collapse: collapse; width: 100%; font-size: .95rem; }
    th, td { text-align: left; vertical-align: top; padding: .5rem .5rem .5rem 0; border-bottom: 1px solid var(--rule); }
    td.diff { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: .85rem; overflow-wrap: anywhere; }
    .before { color: var(--stamp); }
    .after { color: var(--ok); }
</style>
@endpush

@section('content')
    <h1>Journal des modifications</h1>
    <p class="muted">
        Chaque changement fait sur les médias, les flux, les thèmes et les mots du dictionnaire, depuis l’administration, le serveur MCP ou une commande.
        Gardé {{ $retention }} jours. Aucune donnée d’abonné n’y figure.
    </p>

    <ul class="tabs" aria-label="Filtrer par source">
        @foreach ([null => 'Tout', 'admin' => 'Administration', 'mcp' => 'Serveur MCP', 'commande' => 'Commandes'] as $value => $label)
            <li><a href="{{ route('admin.changes', $value ? ['source' => $value] : []) }}" @if ($source === ($value ?: null)) aria-current="page" @endif>{{ $label }}</a></li>
        @endforeach
    </ul>

    @if ($changes->isEmpty())
        <p>Aucune modification enregistrée.</p>
    @else
        <table>
            <thead><tr><th scope="col">Quand</th><th scope="col">Qui</th><th scope="col">Action</th><th scope="col">Sur</th><th scope="col">Changement</th></tr></thead>
            <tbody>
                @foreach ($changes as $change)
                    <tr>
                        <td>{{ $change->created_at->setTimezone('Europe/Paris')->format('d/m/Y H:i') }}</td>
                        <td>{{ $change->user?->name ?? '—' }}<br><span class="muted">{{ $change->source }}</span></td>
                        <td>{{ $change->action }}</td>
                        <td>{{ $change->subject_label }}</td>
                        <td class="diff">
                            @foreach (array_unique([...array_keys($change->before ?? []), ...array_keys($change->after ?? [])]) as $key)
                                <div>{{ $key }} :
                                    @if (array_key_exists($key, $change->before ?? []))<span class="before">{{ json_encode($change->before[$key], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</span> → @endif
                                    <span class="after">{{ json_encode(($change->after ?? [])[$key] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</span>
                                </div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
