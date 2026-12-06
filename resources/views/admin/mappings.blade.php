@extends('admin.layout')

@section('title', 'Correspondances')

@push('styles')
<style>
    .filters { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; margin: 1rem 0; }
    .filters label { display: grid; gap: .25rem; font: 700 .85rem/1.2 var(--titre); }
    .batch { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; background: var(--sheet); border: 1px solid var(--rule); padding: .75rem 1rem; margin: 1rem 0; }
    .rows { list-style: none; margin: 0; padding: 0; display: grid; gap: .5rem; }
    .row { background: var(--sheet); border: 1px solid var(--rule); padding: .75rem 1rem; display: grid; gap: .75rem 1rem; grid-template-columns: minmax(0, 1fr) minmax(0, 16rem) auto; align-items: center; }
    .row > * { min-width: 0; }
    .row > fieldset { min-width: max-content; }
    .row.decided-validate { border-left: 6px solid var(--ok); }
    .row.decided-ignore { border-left: 6px solid var(--muted); opacity: .8; }
    .row.decided-exclude { border-left: 6px dashed var(--ink); }
    .value { font: 700 1.1rem/1.3 var(--titre); }
    .meta { font-size: .9rem; color: var(--muted); }
    .examples { margin: .25rem 0 0; padding-left: 1.1rem; font-size: .9rem; color: var(--muted); }
    fieldset { border: 0; margin: 0; padding: 0; display: flex; gap: .25rem; flex-wrap: nowrap; }
    legend { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
    .choice { display: inline-flex; align-items: center; gap: .35rem; min-height: 44px; padding: 0 .6rem; border: 1px solid var(--rule); background: #fff; cursor: pointer; font: 700 .9rem/1 var(--titre); }
    .choice:has(input:checked) { border: 2px solid var(--ink); }
    .choice input { width: 1.1rem; height: 1.1rem; margin: 0; }
    .theme-select { width: 100%; }
    .actions { position: sticky; bottom: 0; background: var(--paper); border-top: 2px solid var(--ink); padding: .75rem 0; margin-top: 1rem; display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; }
    .pager { display: flex; gap: 1rem; align-items: center; }
    /* En dessous de 1000 px : la catégorie au-dessus, thème et décision en dessous. */
    @media (max-width: 1000px) { .row { grid-template-columns: minmax(0, 1fr) auto; } .row > :first-child { grid-column: 1 / -1; } }
    @media (max-width: 560px) { .actions { position: static; } .row { grid-template-columns: minmax(0, 1fr); } .row > fieldset { min-width: 0; flex-wrap: wrap; } .choice { flex: 1 1 auto; justify-content: center; } }
</style>
@endpush

@section('content')
    <h1>Correspondances à relire</h1>
    <p class="muted">
        Chaque ligne relie une catégorie d’un média à un thème. Seules les correspondances validées comptent pour le classement ;
        les articles concernés sont reclassés dès l’enregistrement. Les plus fréquentes d’abord.
        “Hors sélection” : la catégorie ne range rien et ses articles n’entrent jamais dans une lettre (appels aux dons, annonces du média, contenus de marque).
        En attente : <strong>{{ $totals['proposed'] ?? 0 }}</strong> · validées : {{ $totals['validated'] ?? 0 }} · écartées : {{ $totals['rejected'] ?? 0 }} · hors sélection : {{ $totals['excluded'] ?? 0 }}.
    </p>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <p><strong>Rien n’a été enregistré.</strong></p>
            <ul>@foreach ($errors->unique() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="get" action="{{ route('admin.mappings') }}" class="filters">
        <label>Statut
            <select name="statut">
                <option value="en-attente" @selected($statusFilter === 'en-attente')>En attente</option>
                <option value="validees" @selected($statusFilter === 'validees')>Validées</option>
                <option value="ecartees" @selected($statusFilter === 'ecartees')>Écartées</option>
                <option value="hors-selection" @selected($statusFilter === 'hors-selection')>Hors sélection</option>
            </select>
        </label>
        <label>Média
            <select name="media">
                <option value="">Tous les médias</option>
                @foreach ($mediaOptions as $option)
                    <option value="{{ $option->id }}" @selected($mediaFilter === $option->id)>{{ $option->name }} ({{ $option->proposed_count }})</option>
                @endforeach
            </select>
        </label>
        <label>Suggestion
            <select name="filtre">
                <option value="toutes" @selected($filter === 'toutes')>Toutes</option>
                <option value="avec-suggestion" @selected($filter === 'avec-suggestion')>Avec un thème suggéré</option>
                <option value="sans-suggestion" @selected($filter === 'sans-suggestion')>Sans suggestion</option>
            </select>
        </label>
        <button type="submit" class="secondary">Filtrer</button>
    </form>

    @if ($selectedMedia && $selectedMedia->suggestions_count > 0)
        <form method="post" action="{{ route('admin.mappings.media', $selectedMedia) }}" class="batch">
            @csrf
            <span>{{ $selectedMedia->name }} : {{ $selectedMedia->suggestions_count }} correspondances ont un thème suggéré.</span>
            <button type="submit">Valider toutes les suggestions de ce média</button>
        </form>
    @endif

    @if ($mappings->isEmpty())
        <p>Aucune correspondance à relire avec ces filtres.</p>
    @else
        <form method="post" action="{{ route('admin.mappings.update') }}" id="decisions">
            @csrf
            <ol class="rows">
                @foreach ($mappings as $mapping)
                    @php($old = old("decisions.{$mapping->id}"))
                    @php($action = $old['action'] ?? 'keep')
                    <li class="row" data-row>
                        <div>
                            <div class="value">{{ $mapping->value ?? $mapping->normalized_value }}</div>
                            <div class="meta">{{ $mapping->media?->name }} · {{ $mapping->articles_count }} {{ $mapping->articles_count > 1 ? 'articles' : 'article' }}</div>
                            @if ($examples[$mapping->id] ?? [])
                                <ul class="examples">
                                    @foreach ($examples[$mapping->id] as $title)<li>{{ \Illuminate\Support\Str::limit($title, 110) }}</li>@endforeach
                                </ul>
                            @endif
                        </div>
                        <div>
                            <label for="theme-{{ $mapping->id }}" class="meta">Thème{{ $mapping->theme ? ' (suggéré)' : '' }}</label>
                            <select id="theme-{{ $mapping->id }}" name="decisions[{{ $mapping->id }}][theme]" class="theme-select" data-theme>
                                <option value="">— choisir —</option>
                                @foreach ($themes as $slug => $label)
                                    <option value="{{ $slug }}" @selected(($old['theme'] ?? $mapping->theme) === $slug)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <fieldset>
                            <legend>Décision pour « {{ $mapping->value ?? $mapping->normalized_value }} » ({{ $mapping->media?->name }})</legend>
                            <label class="choice"><input type="radio" name="decisions[{{ $mapping->id }}][action]" value="keep" @checked($action === 'keep') data-action>Laisser</label>
                            <label class="choice"><input type="radio" name="decisions[{{ $mapping->id }}][action]" value="validate" @checked($action === 'validate') data-action>Valider</label>
                            <label class="choice"><input type="radio" name="decisions[{{ $mapping->id }}][action]" value="ignore" @checked($action === 'ignore') data-action>Écarter</label>
                            <label class="choice"><input type="radio" name="decisions[{{ $mapping->id }}][action]" value="exclude" @checked($action === 'exclude') data-action>Hors sélection</label>
                        </fieldset>
                    </li>
                @endforeach
            </ol>

            <div class="actions">
                <div>
                    <button type="submit">Enregistrer les décisions</button>
                    <button type="button" class="secondary" data-validate-suggestions hidden>Valider toutes les suggestions de la page</button>
                </div>
                <nav class="pager" aria-label="Pages">
                    @if ($mappings->previousPageUrl())<a href="{{ $mappings->previousPageUrl() }}">← Précédentes</a>@endif
                    <span class="muted">Page {{ $mappings->currentPage() }} sur {{ $mappings->lastPage() }}</span>
                    @if ($mappings->nextPageUrl())<a href="{{ $mappings->nextPageUrl() }}">Suivantes →</a>@endif
                </nav>
            </div>
        </form>
    @endif

    <script nonce="{{ $cspNonce ?? '' }}">
        // Confort seulement : la page marche sans JavaScript.
        (() => {
            const form = document.getElementById('decisions');
            if (!form) return;
            const paint = (row) => {
                const checked = row.querySelector('[data-action]:checked');
                row.classList.toggle('decided-validate', checked?.value === 'validate');
                row.classList.toggle('decided-ignore', checked?.value === 'ignore');
                row.classList.toggle('decided-exclude', checked?.value === 'exclude');
            };
            form.querySelectorAll('[data-row]').forEach((row) => {
                paint(row);
                row.addEventListener('change', (event) => {
                    // Choisir un thème vaut décision de valider.
                    if (event.target.matches('[data-theme]') && event.target.value) {
                        row.querySelector('[data-action][value="validate"]').checked = true;
                    }
                    paint(row);
                });
            });
            const all = form.querySelector('[data-validate-suggestions]');
            all.hidden = false;
            all.addEventListener('click', () => {
                form.querySelectorAll('[data-row]').forEach((row) => {
                    if (row.querySelector('[data-theme]').value) {
                        row.querySelector('[data-action][value="validate"]').checked = true;
                        paint(row);
                    }
                });
            });
        })();
    </script>
@endsection
