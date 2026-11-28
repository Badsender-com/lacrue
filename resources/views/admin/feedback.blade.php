@extends('admin.layout')

@section('title', 'Retours des testeurs')

@push('styles')
<style>
    .counts { display: flex; flex-wrap: wrap; gap: 1rem; margin: 0 0 1.5rem; padding: 0; list-style: none; }
    .counts li { background: var(--sheet); border: 1px solid var(--rule); padding: .5rem .9rem; }
    .item { background: var(--sheet); border: 1px solid var(--rule); padding: 1rem 1.25rem; margin-bottom: 1rem; max-width: 50rem; }
    .item h2 { font-size: 1rem; margin: 0 0 .5rem; }
    .item dl { margin: 0; }
    .item dt { font-weight: 700; margin-top: .5rem; }
    .item dd { margin: .25rem 0 0; white-space: pre-line; overflow-wrap: anywhere; }
    .item form { margin-top: .75rem; }
    .item button { min-height: 44px; padding: .5rem .9rem; font: 700 .95rem/1.2 var(--titre); cursor: pointer; border: 2px solid var(--ink); background: var(--sheet); color: var(--ink); }
    .hint { color: var(--muted); font-size: .95rem; }
    .pager { display: flex; gap: 1rem; align-items: center; }
    .pager a { min-height: 44px; display: inline-flex; align-items: center; }
</style>
@endpush

@section('content')
    <h1>Retours des testeurs</h1>
    <p>Réponses anonymes au formulaire <a href="{{ route('feedback.show') }}">{{ route('feedback.show') }}</a> : ni adresse, ni IP, ni lien avec un abonné. Effacées automatiquement après {{ $retention }} jours.</p>
    <p class="hint">Lien « Votre avis sur la lettre » en pied de lettre : {{ $linkInLetters ? 'affiché' : 'masqué (variable LACRUE_FEEDBACK_LINK)' }}.</p>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif

    <h2>Les articles correspondent-ils aux choix ?</h2>
    <ul class="counts">
        @foreach ($counts as $key => $total)
            <li>{{ $labels[$key] }} : <strong>{{ $total }}</strong></li>
        @endforeach
    </ul>

    <h2>{{ $items->total() }} {{ $items->total() > 1 ? 'retours' : 'retour' }}</h2>
    @forelse ($items as $item)
        <article class="item">
            <h2>{{ $item->created_at->setTimezone(config('lacrue.timezone'))->locale('fr')->isoFormat('D MMMM YYYY [à] H [h] mm') }}</h2>
            <dl>
                @if ($item->relevance)<dt>Correspond aux choix</dt><dd>{{ $labels[$item->relevance] ?? $item->relevance }}</dd>@endif
                @if ($item->misfiled)<dt>Articles mal rangés</dt><dd>{{ $item->misfiled }}</dd>@endif
                @if ($item->comment)<dt>Autre chose</dt><dd>{{ $item->comment }}</dd>@endif
            </dl>
            <form method="post" action="{{ route('admin.feedback.destroy', ['feedback' => $item, 'page' => $items->currentPage()]) }}">
                @csrf
                <button type="submit">Effacer ce retour</button>
            </form>
        </article>
    @empty
        <p class="hint">Aucun retour pour l’instant.</p>
    @endforelse

    @if ($items->hasPages())
        <nav class="pager" aria-label="Pages">
            @if ($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">← Plus récents</a>@endif
            <span class="hint">Page {{ $items->currentPage() }} sur {{ $items->lastPage() }}</span>
            @if ($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Plus anciens →</a>@endif
        </nav>
    @endif
@endsection
