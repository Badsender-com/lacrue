@extends('admin.layout')

@section('title', 'Dictionnaire')

@push('styles')
<style>
    .themes { list-style: none; padding: 0; display: grid; gap: .75rem; }
    .themes > li { background: var(--sheet); border: 1px solid var(--rule); padding: 1rem; scroll-margin-top: 1rem; }
    .themes h2 { font: 700 1.1rem/1.3 var(--titre); margin: 0 0 .5rem; }
    .roots { display: flex; flex-wrap: wrap; gap: .35rem; margin: 0 0 .75rem; padding: 0; list-style: none; }
    .roots label { display: inline-flex; align-items: center; gap: .35rem; min-height: 44px; padding: 0 .6rem; border: 1px solid var(--rule); background: #fff; font: .95rem/1 ui-monospace, Menlo, Consolas, monospace; }
    .add { display: grid; gap: .25rem; font: 700 .85rem/1.2 var(--titre); max-width: 36rem; }
    .buttons { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .6rem; }
    .examples { font-size: .95rem; }
</style>
@endpush

@section('content')
    <h1>Dictionnaire</h1>
    <p class="muted">
        Les racines de mots qui rangent les articles (ADR 016). Un mot exclu ne compte pour aucune racine de son thème : « livreur » empêche la racine « livre » de reconnaître « livreurs » (ADR 031). Un changement reclasse les articles des {{ $days }} derniers jours ; « Essayer » montre combien changeraient de thème, sans rien enregistrer.
        Les mots sont publics (<a href="{{ route('rule.words') }}">les mots du classement</a>), avec la date de chaque changement.
        Créer, renommer ou supprimer un thème se fait dans <code>data/dictionnaire.json</code>, par un commit : les réglages des abonnés en dépendent.
    </p>

    @if (session('status'))
        <div class="status" role="status">
            <p>{{ session('status') }}</p>
            @if (session('examples'))
                <ul class="examples">
                    @foreach (session('examples') as $example)
                        <li>{{ $example['title'] }} : {{ implode(', ', $example['before']) ?: 'aucun thème' }} → {{ implode(', ', $example['after']) ?: 'aucun thème' }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <ol class="themes">
        @foreach ($themes as $slug => $label)
            <li id="theme-{{ $slug }}">
                <h2>{{ $label }} <span class="muted">({{ count($words[$slug] ?? []) }})</span></h2>
                <form method="post" action="{{ route('admin.dictionary.update') }}">
                    @csrf
                    <input type="hidden" name="theme" value="{{ $slug }}">
                    <fieldset style="border:0;padding:0;margin:0">
                        <legend class="muted">Cochez une racine pour la retirer</legend>
                        <ul class="roots">
                            @foreach ($words[$slug] ?? [] as $word)
                                <li><label><input type="checkbox" name="remove[]" value="{{ $word }}" @checked(old('theme') === $slug && in_array($word, (array) old('remove', []), true))> {{ $word }}</label></li>
                            @endforeach
                        </ul>
                    </fieldset>
                    @if (($exclusions[$slug] ?? []) !== [])
                        <fieldset style="border:0;padding:0;margin:0">
                            <legend class="muted">Mots exclus : cochez-en un pour qu’il compte à nouveau</legend>
                            <ul class="roots">
                                @foreach ($exclusions[$slug] as $word)
                                    <li><label><input type="checkbox" name="unexclude[]" value="{{ $word }}" @checked(old('theme') === $slug && in_array($word, (array) old('unexclude', []), true))> {{ $word }}</label></li>
                                @endforeach
                            </ul>
                        </fieldset>
                    @endif
                    <label class="add" for="add-{{ $slug }}">Ajouter des racines (séparées par des virgules)
                        <input id="add-{{ $slug }}" name="add" maxlength="500" value="{{ old('theme') === $slug ? old('add') : '' }}" placeholder="exemple : agricult, paysan">
                    </label>
                    <label class="add" for="exclude-{{ $slug }}">Exclure des mots (un mot chacun, séparés par des virgules)
                        <input id="exclude-{{ $slug }}" name="exclude" maxlength="500" value="{{ old('theme') === $slug ? old('exclude') : '' }}" placeholder="exemple : livreur">
                    </label>
                    <div class="buttons">
                        <button type="submit" name="mode" value="try">Essayer</button>
                        <button type="submit" name="mode" value="apply">Enregistrer</button>
                    </div>
                </form>
            </li>
        @endforeach
    </ol>
@endsection
