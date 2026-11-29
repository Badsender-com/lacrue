{{-- Rapport mensuel aux médias (T38) : des totaux par mois, passés au seuil ; rien sur les lecteurs. --}}
@php($min = $monthlyReport->threshold)
<section class="part" aria-labelledby="rapport">
    <h2 id="rapport">Ce que la lettre apporte {{ $nameTo }}, mois par mois</h2>
    <p>Ce tableau compte les clics des lectrices et lecteurs de {{ config('lacrue.instance_name') }} vers {{ $media->name }}, et les lettres où ses articles sont parus. Ce sont des totaux par mois, en heure de Paris : rien ne dit qui a lu, ni qui a cliqué.</p>

    <div class="table-wrap">
        <table class="lc-table report-table">
            <caption>Clics et lettres par mois pour {{ $media->name }}, le mois le plus récent en premier</caption>
            <thead>
                <tr>
                    <th scope="col">Mois</th>
                    <th scope="col">Clics vers ses articles</th>
                    <th scope="col">Clics vers son infolettre</th>
                    <th scope="col">Lettres où ses articles sont parus</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($monthlyReport->rows as $row)
                    <tr @if ($row->partial) class="report-partial" @endif>
                        <th scope="row">{{ ucfirst($row->month->label()) }}@if ($row->partial)<span class="report-note"> (en cours)</span>@endif</th>
                        <td>{{ $row->articleClicks->text() }}</td>
                        <td>{{ $row->newsletterClicks->text() }}</td>
                        <td>{{ $row->letters->text() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h3>Pour lire ces nombres</h3>
    <ul class="lc-liste lc-liste--puces report-limits">
        <li><span>Sous {{ $min }}, nous écrivons “moins de {{ $min }}”, zéro compris, pour qu’aucun lecteur ne soit reconnaissable.</span></li>
        <li><span>Seuls les clics des personnes qui l’ont accepté sont comptés. Les autres visites venues de la lettre apparaissent dans vos statistiques avec utm_source=lacrue.</span></li>
        <li><span>Un clic n’est pas une personne, et le mois en cours n’est pas terminé.</span></li>
    </ul>
</section>
