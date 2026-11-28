@extends('admin.layout')

@section('title', 'Le mot de '.config('lacrue.instance_name'))

@push('styles')
<style>
    .message-box { background: var(--sheet); border: 1px solid var(--rule); padding: 1rem 1.25rem; white-space: pre-line; }
    textarea { font: inherit; font-size: 1rem; width: 100%; max-width: 40rem; min-height: 9rem; padding: .7rem .8rem; border: 2px solid var(--ink); background: var(--sheet); }
    textarea:focus-visible, button:focus-visible { outline: 3px solid var(--blue); outline-offset: 2px; }
    .actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: .75rem; }
    .actions button { min-height: 44px; padding: .6rem 1rem; font: 700 1rem/1.2 var(--titre); cursor: pointer; border: 2px solid var(--ink); background: var(--ink); color: var(--paper); }
    .actions button.secondary { background: var(--sheet); color: var(--ink); }
    .hint { color: var(--muted); font-size: .95rem; }
    table { border-collapse: collapse; width: 100%; max-width: 50rem; font-size: .95rem; background: var(--sheet); }
    th, td { padding: .5rem .75rem; border-top: 1px solid var(--rule); text-align: left; vertical-align: top; }
    td.num { text-align: right; white-space: nowrap; }
</style>
@endpush

@section('content')
    <h1>Le mot de {{ config('lacrue.instance_name') }}</h1>
    <p>Un message court, glissé une seule fois dans le prochain envoi de chaque abonné confirmé, quel que soit son rythme. Jamais dans la lettre de bienvenue. Un seul mot à la fois : publier un nouveau mot retire le précédent.</p>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <h2>Mot en cours</h2>
    @if ($active)
        <div class="message-box">{{ $active->body }}</div>
        <p class="hint">Publié le {{ $active->published_at?->setTimezone(config('lacrue.timezone'))->locale('fr')->isoFormat('D MMMM YYYY [à] H [h] mm') }} · {{ $active->deliveries_count }} {{ $active->deliveries_count > 1 ? 'abonnés l’ont reçu' : 'abonné l’a reçu' }}</p>
        <form method="post" action="{{ route('admin.project-message.withdraw') }}" class="actions">
            @csrf
            <button type="submit" class="secondary">Retirer ce mot</button>
        </form>
    @else
        <p class="hint">Aucun mot en cours.</p>
    @endif

    <h2>{{ $active ? 'Remplacer par un nouveau mot' : 'Écrire un mot' }}</h2>
    <form method="post" action="{{ route('admin.project-message.publish') }}">
        @csrf
        <label for="body">Texte du mot <span class="hint">({{ $max }} caractères au plus, texte simple ; les retours à la ligne sont gardés dans la version texte)</span></label><br>
        <textarea id="body" name="body" maxlength="{{ $max }}" required>{{ old('body') }}</textarea>
        <div class="actions"><button type="submit">Publier le mot</button></div>
    </form>

    @if ($history->isNotEmpty())
        <h2>Mots précédents</h2>
        <table>
            <thead><tr><th scope="col">Publié le</th><th scope="col">Texte</th><th scope="col" class="num">Reçu par</th></tr></thead>
            <tbody>
                @foreach ($history as $message)
                    <tr>
                        <td>{{ $message->published_at?->setTimezone(config('lacrue.timezone'))->locale('fr')->isoFormat('D MMM YYYY') }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($message->body, 140) }}</td>
                        <td class="num">{{ $message->deliveries_count }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
