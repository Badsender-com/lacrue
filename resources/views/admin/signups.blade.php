@extends('admin.layout')

@section('title', 'Inscriptions')

@push('styles')
<style>
    .summary { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0; margin: 0 0 1rem; list-style: none; }
    .summary li { background: var(--sheet); border: 1px solid var(--rule); padding: .4rem .75rem; }
    .summary strong { font: 700 1.2rem/1 var(--titre); margin-right: .25rem; }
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
    <h1>Inscriptions</h1>
    <p>Des nombres par jour (heure de Paris), rien d’individuel. Une part élevée de désinscriptions depuis la lettre de bienvenue, ou d’expirations, signale un formulaire utilisé pour inscrire des adresses de tiers.</p>

    <ul class="summary">
        <li><strong>{{ $active }}</strong> {{ $active > 1 ? 'abonnés qui reçoivent' : 'abonné qui reçoit' }} les lettres</li>
        <li><strong>{{ $pending }}</strong> en attente de confirmation</li>
        <li><strong>{{ $reconfirmPaused }}</strong> en pause faute de réponse à “Vous lisez toujours ?”</li>
    </ul>

    <div class="table-wrap">
        <table>
            <caption>30 derniers jours</caption>
            <thead>
                <tr>
                    <th scope="col">Jour</th>
                    <th scope="col" class="num">Inscriptions</th>
                    <th scope="col" class="num">Confirmées</th>
                    <th scope="col" class="num">Expirées</th>
                    <th scope="col" class="num">Désinscriptions depuis la bienvenue</th>
                    <th scope="col" class="num">Part désinscrites</th>
                    <th scope="col" class="num">Part expirées</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <th scope="row">{{ $row['day'] }}</th>
                        <td class="num">{{ $row['signups'] }}</td>
                        <td class="num">{{ $row['confirmed'] }}</td>
                        <td class="num">{{ $row['expired'] }}</td>
                        <td class="num">{{ $row['welcome_unsubscribes'] }}</td>
                        <td class="num">{{ $share($row['welcome_unsubscribes'], $row['signups']) }}</td>
                        <td class="num">{{ $share($row['expired'], $row['signups']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">Aucune inscription sur la période.</td></tr>
                @endforelse
            </tbody>
            @if ($rows !== [])
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="num">{{ $totals['signups'] }}</td>
                        <td class="num">{{ $totals['confirmed'] }}</td>
                        <td class="num">{{ $totals['expired'] }}</td>
                        <td class="num">{{ $totals['welcome_unsubscribes'] }}</td>
                        <td class="num">{{ $share($totals['welcome_unsubscribes'], $totals['signups']) }}</td>
                        <td class="num">{{ $share($totals['expired'], $totals['signups']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    <p class="muted">Les parts rapportent les désinscriptions et les expirations du jour aux inscriptions du même jour : sur une journée, une inscription peut expirer sept jours plus tard. Le total sur 30 jours est plus parlant.</p>

    <h2>Reconfirmation</h2>
    <p>Le bandeau “Vous lisez toujours ?” apparaît en tête de lettre {{ config('lacrue.reconfirm.banner_after_days') }} jours après la dernière confirmation. Sans clic {{ config('lacrue.reconfirm.pause_after_days') }} jours après la première lettre qui l’a posé, les envois sont mis en pause et un dernier message explique comment reprendre ; l’adresse est effacée {{ config('lacrue.reconfirm.erase_after_months') }} mois après le début de la pause. Seul un clic compte : l’ouverture des lettres n’est jamais mesurée.</p>
    <div class="table-wrap">
        <table>
            <caption>30 derniers jours</caption>
            <thead>
                <tr>
                    <th scope="col">Jour</th>
                    <th scope="col" class="num">Réponses “Je lis toujours”</th>
                    <th scope="col" class="num">Mises en pause</th>
                    <th scope="col" class="num">Adresses effacées</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reconfirm as $row)
                    <tr>
                        <th scope="row">{{ $row['day'] }}</th>
                        <td class="num">{{ $row['reconfirmed'] }}</td>
                        <td class="num">{{ $row['reconfirm_paused'] }}</td>
                        <td class="num">{{ $row['reconfirm_erased'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">Aucune reconfirmation, pause ni effacement sur la période.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2>Rebonds et plaintes</h2>
    <p>Événements envoyés par le relais d’envoi (Sweego). Une adresse morte ou une plainte efface l’abonné ; des refus passagers sur {{ config('lacrue.delivery.soft_bounce_days') }} jours différents en {{ config('lacrue.delivery.soft_bounce_window_days') }} jours aussi. Un refus dû à l’expéditeur (authentification, réputation, blocage) ne retire personne : il se corrige de notre côté.</p>
    <div class="table-wrap">
        <table>
            <caption>30 derniers jours</caption>
            <thead>
                <tr>
                    <th scope="col">Jour</th>
                    <th scope="col" class="num">Adresses mortes</th>
                    <th scope="col" class="num">Refus passagers</th>
                    <th scope="col" class="num">Plaintes</th>
                    <th scope="col" class="num">Refus dus à l’expéditeur</th>
                    <th scope="col" class="num">Abonnés effacés</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($delivery as $row)
                    <tr>
                        <th scope="row">{{ $row['day'] }}</th>
                        <td class="num">{{ $row['hard_bounces'] }}</td>
                        <td class="num">{{ $row['soft_bounces'] }}</td>
                        <td class="num">{{ $row['complaints'] }}</td>
                        <td class="num">{{ $row['sender_side'] }}</td>
                        <td class="num">{{ $row['erased'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">Aucun rebond ni aucune plainte sur la période.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
