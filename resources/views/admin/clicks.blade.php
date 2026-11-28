@extends('admin.layout')

@section('title', 'Clics')

@push('styles')
<style>
    .table-wrap { overflow-x: auto; background: var(--sheet); border: 1px solid var(--rule); }
    table { border-collapse: collapse; width: 100%; font-size: .95rem; }
    caption { text-align: left; padding: .75rem; color: var(--muted); }
    th, td { padding: .5rem .75rem; border-top: 1px solid var(--rule); text-align: left; }
    thead th { font: 700 .8rem/1.2 var(--titre); text-transform: uppercase; letter-spacing: .03em; border-top: 0; background: var(--paper); }
    td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    tfoot td { font-weight: 700; border-top: 2px solid var(--ink); }
</style>
@endpush

@section('content')
    <h1>Clics</h1>
    <p>Combien de visites chaque média a reçues depuis les lettres, par jour, sans rien sur les personnes : ni adresse, ni identifiant, ni cookie. Seuls les abonnés qui l’ont accepté ont des liens comptés ; les robots de sécurité des messageries et les préchargements ne sont pas comptés.</p>

    <div class="table-wrap">
        <table>
            <caption>7 et 30 derniers jours, heure de Paris</caption>
            <thead>
                <tr>
                    <th scope="col">Média</th>
                    <th scope="col" class="num">Articles, 7 jours</th>
                    <th scope="col" class="num">Infolettre, 7 jours</th>
                    <th scope="col" class="num">Articles, 30 jours</th>
                    <th scope="col" class="num">Infolettre, 30 jours</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <th scope="row">{{ $row['name'] }}</th>
                        <td class="num">{{ $row['clicks_7'] }}</td>
                        <td class="num">{{ $row['newsletter_7'] }}</td>
                        <td class="num">{{ $row['clicks_30'] }}</td>
                        <td class="num">{{ $row['newsletter_30'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Aucun clic compté sur les 30 derniers jours.</td></tr>
                @endforelse
            </tbody>
            @if ($rows !== [])
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="num">{{ $sum('clicks_7') }}</td>
                        <td class="num">{{ $sum('newsletter_7') }}</td>
                        <td class="num">{{ $sum('clicks_30') }}</td>
                        <td class="num">{{ $sum('newsletter_30') }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
@endsection
