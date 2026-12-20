@extends('admin.layout')

@section('title', 'État des flux')

@push('styles')
<style>
    .summary { display: flex; flex-wrap: wrap; gap: .5rem; padding: 0; margin: 0 0 1rem; list-style: none; }
    .summary li { background: var(--sheet); border: 1px solid var(--rule); padding: .4rem .75rem; }
    .summary strong { font: 700 1.2rem/1 var(--titre); margin-right: .25rem; }
    .table-wrap { overflow-x: auto; background: var(--sheet); border: 1px solid var(--rule); }
    table { border-collapse: collapse; width: 100%; font-size: .95rem; }
    caption { text-align: left; padding: .75rem; color: var(--muted); }
    th, td { padding: .5rem .75rem; border-top: 1px solid var(--rule); text-align: left; vertical-align: top; }
    thead th { font: 700 .8rem/1.2 var(--titre); text-transform: uppercase; letter-spacing: .03em; border-top: 0; background: var(--paper); position: sticky; top: 0; }
    td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .badge { display: inline-block; padding: .1rem .5rem; border: 2px solid currentColor; font: 700 .8rem/1.4 var(--titre); text-transform: uppercase; white-space: nowrap; }
    .badge-failing { color: var(--stamp); background: #fbe9e7; }
    .badge-erroring { color: var(--stamp); }
    .badge-silent { color: var(--warn); }
    .badge-never { color: var(--muted); }
    .badge-ok { color: var(--ok); }
    .badge-inactive { color: var(--muted); border-style: dashed; }
    tr.attention td:first-child { box-shadow: inset 4px 0 0 var(--stamp); }
    .error { color: var(--stamp); min-width: 14rem; max-width: 28rem; overflow-wrap: anywhere; }
    .feed-url { overflow-wrap: anywhere; }
    td.media { min-width: 16rem; }
</style>
@endpush

@section('content')
    <h1>État des flux</h1>
    <p class="muted">
        {{ $rows->count() }} flux. En tête : les flux en panne ({{ $threshold }} erreurs de suite ou plus), en erreur, puis muets (rien de neuf depuis {{ $silentDays }} jours).
        Heures de Paris. Page calculée le {{ $now->setTimezone($timezone)->translatedFormat('j F Y à H:i') }}.
    </p>

    @if ($listedDomains->isNotEmpty())
        <div class="errors" role="alert" id="reputation">
            <p><strong>Domaines inscrits sur une liste de spam ou d’hameçonnage :</strong> leurs liens ne partent plus dans les lettres tant qu’ils y restent (vérifiés toutes les heures). Le site a peut-être été piraté : prévenir le média.</p>
            <ul>
                @foreach ($listedDomains as $row)
                    <li>{{ $row['check']->domain }} ({{ implode(', ', $row['check']->listed_on ?? []) }}@if ($row['check']->listed_since), depuis le {{ $row['check']->listed_since->timezone($timezone)->format('d/m/Y') }}@endif)@if ($row['media']) : <a href="{{ route('admin.media.edit', $row['media']) }}#reputation">{{ $row['media']->name }}</a>@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    <ul class="summary" aria-label="Résumé">
        @foreach ($healths as $health)
            <li><strong>{{ $counts[$health->value] ?? 0 }}</strong> {{ mb_strtolower($health->label()) }}</li>
        @endforeach
    </ul>

    <div class="table-wrap">
        <table>
            <caption>Flux, du plus urgent au plus calme</caption>
            <thead>
                <tr>
                    <th scope="col">État</th>
                    <th scope="col">Média et flux</th>
                    <th scope="col">Dernière lecture</th>
                    <th scope="col">Erreurs</th>
                    <th scope="col">Articles<br><span class="muted">7 j / total</span></th>
                    <th scope="col">Dernière publication</th>
                    <th scope="col">Intervalle</th>
                    <th scope="col">Prochaine lecture</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as ['feed' => $feed, 'health' => $health])
                    <tr @class(['attention' => $health->needsAttention()])>
                        <td><span class="badge badge-{{ $health->value }}">{{ $health->label() }}</span></td>
                        <td class="media">
                            <a href="{{ $feed->media?->website_url }}">{{ $feed->media?->name }}</a>
                            <div class="mono muted feed-url">{{ $feed->url }}</div>
                            @if ($feed->audit_status?->value === 'dormant')
                                <div class="muted">En sommeil à l’audit</div>
                            @endif
                        </td>
                        <td class="num">
                            @if ($feed->last_fetched_at)
                                <time datetime="{{ $feed->last_fetched_at->toIso8601String() }}">{{ $feed->last_fetched_at->setTimezone($timezone)->format('d/m H:i') }}</time>
                                <div class="muted">HTTP {{ $feed->last_http_status ?? '—' }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <span class="num">{{ $feed->consecutive_errors }}</span>
                            @if ($feed->consecutive_errors > 0 && $feed->last_error)
                                <div class="error">{{ \Illuminate\Support\Str::limit($feed->last_error, 160) }}</div>
                            @endif
                        </td>
                        <td class="num">{{ $feed->articles_week_count }} / {{ $feed->articles_count }}</td>
                        <td class="num">
                            @if ($feed->last_published_at)
                                <time datetime="{{ $feed->last_published_at->toIso8601String() }}">{{ $feed->last_published_at->setTimezone($timezone)->format('d/m/Y') }}</time>
                                <div class="muted">{{ $feed->last_published_at->locale('fr')->diffForHumans() }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td class="num">
                            {{ \App\Domain\Feeds\FetchPolicy::label($feed->interval_minutes) }}
                            @if ($feed->fetch_pace)
                                <div class="muted">{{ $feed->fetch_pace->label() }}</div>
                            @endif
                        </td>
                        <td class="num">
                            @if (! $feed->is_active)
                                —
                            @elseif ($feed->next_fetch_at)
                                <time datetime="{{ $feed->next_fetch_at->toIso8601String() }}">{{ $feed->next_fetch_at->setTimezone($timezone)->format('d/m H:i') }}</time>
                            @else
                                dès que possible
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
