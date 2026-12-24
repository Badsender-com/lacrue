@extends('admin.layout')

@section('title', 'Médias')

@push('styles')
<style>
    .filters { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; margin: 1rem 0; }
    .filters label, .field { display: grid; gap: .25rem; font: 700 .85rem/1.2 var(--titre); }
    .field select { font: 400 1rem/1.2 var(--texte); width: 100%; }
    .rows { list-style: none; margin: 0; padding: 0; display: grid; gap: .5rem; }
    .row { background: var(--sheet); border: 1px solid var(--rule); padding: .75rem 1rem; display: grid; gap: .75rem 1rem; grid-template-columns: minmax(0, 1.4fr) repeat(4, minmax(0, 1fr)); align-items: end; }
    .row > * { min-width: 0; }
    .row.missing { border-left: 6px solid var(--stamp); }
    .name { font: 700 1.05rem/1.3 var(--titre); }
    .meta { font-size: .9rem; color: var(--muted); }
    .suggestion { font-size: .9rem; margin-top: .25rem; }
    .suggestion button { min-height: 44px; padding: .3rem .75rem; font-size: .85rem; margin: .25rem 0 0 .25rem; }
    .progress { background: var(--sheet); border: 1px solid var(--rule); padding: .75rem 1rem; }
    .actions { position: sticky; bottom: 0; background: var(--paper); border-top: 2px solid var(--ink); padding: .75rem 0; margin-top: 1rem; }
    @media (max-width: 1100px) { .row { grid-template-columns: repeat(2, minmax(0, 1fr)); } .row > :first-child { grid-column: 1 / -1; } }
    @media (max-width: 560px) { .row { grid-template-columns: minmax(0, 1fr); } .actions { position: static; } }
</style>
@endpush

@section('content')
    <h1>Médias</h1>
    <p class="muted">
        Thèmes par défaut (un ou deux) : tout article du média les reçoit, et un article qu’on ne sait pas classer prend ceux-là.
        Statut payant : un média payant voit tous ses articles marqués « réservé aux abonnés ». Région : un média local rattache tous ses articles à sa région.
        Les médias sans thème d’abord. Chaque modification reclasse les articles du média.
    </p>
    <p class="progress">
        <strong>{{ $progress['withTheme'] }}</strong> médias sur {{ $progress['total'] }} ont un thème par défaut ·
        <strong>{{ $progress['withPaywall'] }}</strong> ont un statut payant renseigné.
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

    <form method="get" action="{{ route('admin.media') }}" class="filters">
        <label>Afficher
            <select name="filtre">
                <option value="tous" @selected($filter === 'tous')>Tous les médias</option>
                <option value="sans-theme" @selected($filter === 'sans-theme')>Sans thème par défaut</option>
                <option value="sans-statut-payant" @selected($filter === 'sans-statut-payant')>Sans statut payant</option>
            </select>
        </label>
        <label>Membres de
            <select name="organisation">
                <option value="">Toutes les organisations et aucune</option>
                @foreach ($organizations as $slug => $label)<option value="{{ $slug }}" @selected($organization === (string) $slug)>{{ $label }}</option>@endforeach
            </select>
        </label>
        <button type="submit" class="secondary">Filtrer</button>
    </form>

    @if ($media->isEmpty())
        <p>Aucun média avec ce filtre.</p>
    @else
        <form method="post" action="{{ route('admin.media.update') }}" id="media-settings">
            @csrf
            <ol class="rows">
                @foreach ($media as $item)
                    @php($current = $item->themes->pluck('theme')->all())
                    @php($old = old("media.{$item->id}"))
                    @php($chosen = $old['themes'] ?? $current)
                    @php($suggestion = $suggestions[$item->id] ?? null)
                    <li @class(['row', 'missing' => $item->themes_count === 0]) data-row>
                        <div>
                            <div class="name"><a href="{{ $item->website_url }}">{{ $item->name }}</a> <a href="{{ route('admin.media.edit', $item) }}" class="muted" style="font: 400 .85rem/1 var(--texte)">modifier la fiche</a></div>
                            <div class="meta">
                                {{ $item->country ?? '—' }}{{ $item->organizations->isEmpty() ? '' : ' · '.$item->organizations->pluck('name')->implode(', ') }} · {{ $item->articles_count }} articles
                                @if ($item->active_feeds_count === 0) · <strong>flux inactif</strong>@endif
                            </div>
                            @if ($suggestion && $suggestion['themes'])
                                <div class="suggestion">
                                    D’après {{ $suggestion['articles'] }} articles :
                                    @foreach ($suggestion['themes'] as $s){{ $themes[$s['theme']] ?? $s['theme'] }} ({{ $s['share'] }} %)@if (! $loop->last), @endif @endforeach
                                    <button type="button" class="secondary" data-take='@json(array_column($suggestion['themes'], 'theme'))' hidden>Reprendre</button>
                                </div>
                            @endif
                        </div>
                        @foreach ([0 => 'Thème principal', 1 => 'Second thème'] as $index => $label)
                            <label class="field">{{ $label }}
                                <select name="media[{{ $item->id }}][themes][]" data-theme="{{ $index }}" aria-label="{{ $label }} de {{ $item->name }}">
                                    <option value="">{{ $index === 0 ? '— aucun —' : '— aucun —' }}</option>
                                    @foreach ($themes as $slug => $themeLabel)
                                        <option value="{{ $slug }}" @selected(($chosen[$index] ?? null) === $slug)>{{ $themeLabel }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                        <label class="field">Statut payant
                            <select name="media[{{ $item->id }}][paywall]" aria-label="Statut payant de {{ $item->name }}">
                                @foreach ($paywallOptions as $value => $paywallLabel)
                                    <option value="{{ $value }}" @selected(($old['paywall'] ?? $item->paywall_status?->value ?? '') === $value)>{{ $paywallLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">Région (média local)
                            <select name="media[{{ $item->id }}][region]" aria-label="Région de {{ $item->name }}">
                                <option value="">— aucune —</option>
                                @foreach ($regions as $slug => $regionLabel)
                                    <option value="{{ $slug }}" @selected(($old['region'] ?? $item->region) === $slug)>{{ $regionLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                    </li>
                @endforeach
            </ol>
            <div class="actions"><button type="submit">Enregistrer</button></div>
        </form>
    @endif

    <script nonce="{{ $cspNonce ?? '' }}">
        // Confort seulement : « Reprendre » recopie la suggestion dans les deux listes.
        document.querySelectorAll('[data-take]').forEach((button) => {
            button.hidden = false;
            button.addEventListener('click', () => {
                const row = button.closest('[data-row]');
                const themes = JSON.parse(button.dataset.take);
                row.querySelectorAll('[data-theme]').forEach((select) => { select.value = themes[select.dataset.theme] ?? ''; });
            });
        });
    </script>
@endsection
