@extends('public.layout')

@section('title', 'Les mots du classement')
@section('description', 'Les racines de mots qui rangent les articles dans les thèmes, les mots exclus, et l’historique de leurs changements.')
@section('canonical', rtrim((string) config('app.url'), '/').'/la-regle/mots')

@push('styles')
<style>
    .mots-retour { margin: 0; }
    .mots-retour a { display: inline-flex; align-items: center; min-height: var(--zone-clic); }
    .mots-racines { font-family: var(--font-code); overflow-wrap: anywhere; }
    .lc-table tbody th.mots-theme { width: 14rem; }
    .mots-changement { display: block; }
    @media (max-width: 599px) {
        .mots-table thead { display: none; }
        .mots-table tr { display: block; border-top: 1px solid var(--filet); padding: var(--espace-1) 0; }
        .mots-table th, .mots-table td { display: block; border-top: 0; padding: var(--espace-1) 0; width: auto; }
        .lc-table tbody th.mots-theme { width: auto; }
    }
</style>
@endpush

@section('content')
    <p class="mots-retour"><a class="lc-lien" href="{{ route('rule') }}">← La règle</a></p>
    <div class="lc-tete-page">
        <h1>Les mots du classement</h1>
        <p class="chapo">Un article est rangé dans un thème quand son titre, son extrait, ou la fin de son adresse qui reprend le titre, contient une de ces racines. Le rangement n’appelle aucune intelligence artificielle : seulement ces listes. La liste de départ a été préparée avec un assistant d’IA, puis relue par l’équipe ; chaque changement est daté ci-dessous.</p>
    </div>

    <div class="lc-texte lc-section">
        <p>Les catégories que lui donne son média comptent aussi, mais seulement celles que nous avons validées et rattachées à un thème. Un article garde {{ \App\Domain\Classification\Classifier::MAX_THEMES }} thèmes au plus : d’abord ceux que donnent à la fois une catégorie et ces mots, puis ceux des mots, puis ceux des catégories.</p>
        <p>Une racine de quatre lettres ou plus reconnaît les mots qui commencent par elle : «&nbsp;ecolog&nbsp;» reconnaît «&nbsp;écologie&nbsp;» et «&nbsp;écologiques&nbsp;». Une racine de trois lettres ou moins doit être le mot entier : «&nbsp;art&nbsp;» ne reconnaît pas «&nbsp;article&nbsp;».</p>
        <p>Un mot exclu ne compte pour aucune racine de son thème, avec la même règle : exclure «&nbsp;livreur&nbsp;» de Culture et idées empêche la racine «&nbsp;livre&nbsp;» de reconnaître «&nbsp;livreurs&nbsp;», sans l’empêcher de reconnaître «&nbsp;livres&nbsp;».</p>
    </div>

    <section class="lc-section" aria-labelledby="racines">
        <h2 id="racines">Les racines, thème par thème</h2>
        <table class="lc-table mots-table">
            <thead><tr><th scope="col">Thème</th><th scope="col">Racines</th><th scope="col">Mots exclus</th></tr></thead>
            <tbody>
                @foreach ($themes as $slug => $label)
                    <tr>
                        <th scope="row" class="mots-theme">{{ $label }}</th>
                        <td class="mots-racines">{{ implode(', ', $words[$slug] ?? []) }}</td>
                        <td class="mots-racines">{{ implode(', ', $exclusions[$slug] ?? []) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="lc-section" aria-labelledby="changements">
        <h2 id="changements">Les derniers changements</h2>
        @if ($history->isEmpty())
            <div class="lc-texte"><p>Aucun changement depuis la liste de départ, fournie avec le logiciel (fichier <code>data/dictionnaire.json</code>).</p></div>
        @else
            <table class="lc-table">
                <thead><tr><th scope="col">Date</th><th scope="col">Thème</th><th scope="col">Changement</th></tr></thead>
                <tbody>
                    @foreach ($history as $row)
                        <tr>
                            <td class="lc-date">{{ $row['date']->locale('fr')->isoFormat('D MMM YYYY') }}</td>
                            <td>{{ $row['theme'] }}</td>
                            <td>
                                @foreach (['added' => 'Racines ajoutées', 'removed' => 'Racines retirées', 'excluded' => 'Mots exclus', 'unexcluded' => 'Exclusions levées'] as $key => $caption)
                                    @if ($row[$key] !== [])
                                        <span class="mots-changement">{{ $caption }} : <span class="mots-racines">{{ implode(', ', $row[$key]) }}</span></span>
                                    @endif
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="texte-petit">Le tableau montre les changements des {{ $retention }} derniers jours. La liste de départ est fournie avec le logiciel.</p>
        @endif
    </section>
@endsection
