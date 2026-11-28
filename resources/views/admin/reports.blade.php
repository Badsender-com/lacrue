@extends('admin.layout')

@section('title', 'Rapports aux médias')

@push('styles')
<style>
    .table-wrap { overflow-x: auto; background: var(--sheet); border: 1px solid var(--rule); }
    table { border-collapse: collapse; width: 100%; font-size: .95rem; }
    caption { text-align: left; padding: .75rem; color: var(--muted); }
    th, td { padding: .5rem .75rem; border-top: 1px solid var(--rule); text-align: left; vertical-align: top; }
    thead th { font: 700 .8rem/1.2 var(--titre); text-transform: uppercase; letter-spacing: .03em; border-top: 0; background: var(--paper); }
    td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    td.link { overflow-wrap: anywhere; min-width: 16rem; }
    .months { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0; list-style: none; }
    .months a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 .75rem; border: 1px solid var(--rule); }
    .months a[aria-current] { font-weight: 700; border-color: var(--ink); }
</style>
@endpush

@section('content')
    <h1>Rapports aux médias</h1>
    <p>Les chiffres que chaque média repris voit sur sa fiche publique, déjà passés au seuil : sous {{ $threshold }}, la fiche écrit “moins de {{ $threshold }}”. Pour envoyer son rapport à un média, copiez le lien de sa ligne dans votre message ; aucune adresse de média n’est gardée ici. Les nombres exacts par jour sont dans <a href="{{ route('admin.clicks') }}">Clics</a>.</p>

    <nav aria-label="Mois">
        <ul class="months">
            @foreach ($available as $m)
                <li><a href="{{ route('admin.reports', ['mois' => $m->key()]) }}" @if ($m->equals($month)) aria-current="page" @endif>{{ ucfirst($m->label()) }}</a></li>
            @endforeach
        </ul>
    </nav>

    <div class="table-wrap">
        <table>
            <caption>{{ ucfirst($month->label()) }}{{ ($lines[0]['row'] ?? null)?->partial ? ', mois en cours (partiel)' : '' }}, heure de Paris</caption>
            <thead>
                <tr>
                    <th scope="col">Média</th>
                    <th scope="col" class="num">Clics vers ses articles</th>
                    <th scope="col" class="num">Clics vers son infolettre</th>
                    <th scope="col" class="num">Lettres où il est paru</th>
                    <th scope="col">Lien à envoyer</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lines as $line)
                    <tr>
                        <th scope="row">{{ $line['name'] }}</th>
                        <td class="num">{{ $line['row']->articleClicks->text() }}</td>
                        <td class="num">{{ $line['row']->newsletterClicks->text() }}</td>
                        <td class="num">{{ $line['row']->letters->text() }}</td>
                        <td class="link"><a href="{{ $line['url'] }}">{{ $line['url'] }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">Aucun média repris.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
