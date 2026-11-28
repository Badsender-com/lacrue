{{-- Rapport mensuel aux médias (T38) : des totaux par mois, passés au seuil ; rien sur les lecteurs. --}}
@php($min = $monthlyReport->threshold)
<section class="part" aria-labelledby="rapport">
    <h2 id="rapport">Ce que la lettre apporte à ce média, mois par mois</h2>
    <p>Ce tableau compte les clics des lectrices et lecteurs de {{ config('lacrue.instance_name') }} vers ce média, et les lettres où il est paru. Ce sont des totaux par mois, en heure de Paris : rien ne dit qui a lu, ni qui a cliqué.</p>

    <div class="table-wrap">
        <table class="lc-table report-table">
            <caption>Clics et lettres par mois pour {{ $media->name }}, le mois le plus récent en premier</caption>
            <thead>
                <tr>
                    <th scope="col">Mois</th>
                    <th scope="col">Clics vers ses articles</th>
                    <th scope="col">Clics vers son infolettre</th>
                    <th scope="col">Lettres où il est paru</th>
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

    <h3>Ce que ces nombres disent, et ce qu’ils ne disent pas</h3>
    <ul class="lc-liste lc-liste--puces report-limits">
        <li><span>Sous {{ $min }}, nous écrivons “moins de {{ $min }}”, zéro compris : un nombre plus petit pourrait désigner un lecteur.</span></li>
        <li><span>Nous ne comptons que les clics des personnes qui l’ont accepté. Pour les autres, les liens mènent directement à votre site, avec des paramètres qui indiquent dans vos statistiques que la visite vient de {{ config('lacrue.instance_name') }} (utm_source=lacrue). Les visites venues de la lettre sont donc plus nombreuses que ces chiffres.</span></li>
        <li><span>Un clic n’est pas une personne : un lecteur qui clique deux fois compte deux fois, et un clic dans une lettre transférée à un proche compte aussi.</span></li>
        <li><span>Les robots de sécurité des messageries, les préchargements et les outils automatiques sont écartés d’après leur signature. Ce tri se fait au mieux : un robot peut passer, un vrai clic peut être écarté.</span></li>
        <li><span>Un clic compte le jour où il a lieu : une lettre de fin de mois peut apporter des clics le mois suivant. Les liens d’une lettre restent valables {{ $linksRetentionDays }} jours.</span></li>
        <li><span>Une lettre compte quand au moins un article du média y est paru, une seule fois même s’il y en a plusieurs. Nous ne comptons pas la première lettre, envoyée à l’inscription, ni une simple mention dans la rubrique “Découvrir un média”.</span></li>
        <li><span>Le mois en cours n’est pas terminé : ses nombres augmentent jusqu’à la fin du mois.</span></li>
    </ul>
</section>
