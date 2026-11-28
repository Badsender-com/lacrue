@extends('public.layout')

@section('title', 'Votre avis sur la lettre')
@section('description', 'Trois questions sur la lettre : ce qui marche, ce qui ne marche pas.')

@push('head')
    <meta name="robots" content="noindex, nofollow">
@endpush

@php
    $fieldErrors = [
        'relevance' => $errors->first('relevance') ?: null,
        'misfiled' => $errors->first('misfiled') ?: null,
        'comment' => $errors->first('comment') ?: null,
        'form' => $errors->first('form') ?: null,
    ];
    $labels = ['relevance' => 'Vos choix', 'misfiled' => 'Articles mal rangés', 'comment' => 'Autre chose', 'form' => 'Envoi'];
    $anchors = ['relevance' => 'relevance-yes', 'misfiled' => 'misfiled', 'comment' => 'comment', 'form' => 'relevance-yes'];
@endphp

@push('styles')
<style>
    .feedback { margin-top: var(--espace-5); max-width: var(--colonne-texte); }
    .anonymat { max-width: var(--colonne-texte); margin: var(--espace-2) 0 0; }
    .resume { margin-top: var(--espace-4); max-width: var(--colonne-texte); }
    .resume a { color: inherit; }
    .feedback .lc-choix { display: flex; flex-wrap: wrap; gap: 10px; }
    .feedback .lc-choix .lc-carte { flex: 1 1 10rem; }
    textarea.lc-champ { height: auto; min-height: 9rem; padding: 12px 16px; line-height: 1.5; resize: vertical; }
    .trap { position: absolute; left: -10000px; top: auto; width: 1px; height: 1px; overflow: hidden; }
    .feedback .lc-bouton { align-self: flex-start; }
</style>
@endpush

@section('content')
    <div class="lc-tete-page">
        <h1>Votre avis sur la lettre</h1>
        <p class="chapo">Vous testez {{ config('lacrue.instance_name') }} : dites-nous ce qui marche et ce qui ne marche pas. Trois questions : répondez à celles que vous voulez, au moins une.</p>
    </div>
    <p class="anonymat">Ce formulaire est anonyme : nous ne demandons pas votre adresse email, rien ne relie votre réponse à votre inscription, et votre adresse IP ne sert qu’à limiter le nombre d’envois, dans un compteur temporaire : elle n’est jamais enregistrée avec la réponse. Pour recevoir une réponse, écrivez-nous à <a class="lc-lien" href="mailto:{{ config('lacrue.contact_email') }}">{{ config('lacrue.contact_email') }}</a>.</p>

    @if ($errors->any())
        @php($listed = array_filter($fieldErrors))
        <div class="lc-message lc-message--erreur resume" role="alert" aria-labelledby="summary-title" tabindex="-1" id="summary">
            @include('public.partials.icon', ['name' => 'info'])
            <div>
                <p class="lc-message-titre" id="summary-title">{{ count($listed) > 1 ? 'Il reste '.count($listed).' points à corriger' : 'Il reste un point à corriger' }}</p>
                <ol>
                    @foreach ($listed as $key => $message)
                        <li><a class="lc-lien" href="#{{ $anchors[$key] }}">{{ $labels[$key] }} : {{ $message }}</a></li>
                    @endforeach
                </ol>
            </div>
        </div>
    @endif

    <form method="post" action="{{ route('feedback.store') }}" class="feedback lc-pile lc-pile--large" novalidate>
        <input type="hidden" name="form_token" value="{{ $formToken }}">
        <div class="trap" aria-hidden="true">
            <label for="website">Ne pas remplir ce champ</label>
            <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
        </div>

        <fieldset class="lc-groupe" @if ($fieldErrors['relevance']) aria-describedby="relevance-error" @endif>
            <legend class="lc-label">Les articles correspondent-ils à vos choix ?</legend>
            @if ($fieldErrors['relevance'])<p class="lc-message-champ" id="relevance-error">@include('public.partials.icon', ['name' => 'info', 'small' => true]){{ $fieldErrors['relevance'] }}</p>@endif
            <div class="lc-choix">
                @foreach ($choices as $value => $label)
                    <label class="lc-carte"><input class="lc-coche" type="radio" name="relevance" id="relevance-{{ $value }}" value="{{ $value }}" {{ $values['relevance'] === $value ? 'checked' : '' }}>{{ $label }}</label>
                @endforeach
            </div>
        </fieldset>

        <div class="lc-groupe">
            <label for="misfiled" class="lc-label">Des articles mal rangés ?</label>
            <p class="lc-aide" id="misfiled-hint">Un article dans le mauvais thème ou la mauvaise région : collez son titre et dites où vous l’auriez rangé.</p>
            @if ($fieldErrors['misfiled'])<p class="lc-message-champ" id="misfiled-error">@include('public.partials.icon', ['name' => 'info', 'small' => true]){{ $fieldErrors['misfiled'] }}</p>@endif
            <textarea class="lc-champ" id="misfiled" name="misfiled" maxlength="{{ $max }}" @if ($fieldErrors['misfiled']) aria-invalid="true" @endif aria-describedby="{{ $fieldErrors['misfiled'] ? 'misfiled-error ' : '' }}misfiled-hint">{{ $values['misfiled'] }}</textarea>
        </div>

        <div class="lc-groupe">
            <label for="comment" class="lc-label">Autre chose ?</label>
            <p class="lc-aide" id="comment-hint">Par exemple : le rythme, le volume, un média qui manque ou qui revient trop, la lecture sur téléphone.</p>
            @if ($fieldErrors['comment'])<p class="lc-message-champ" id="comment-error">@include('public.partials.icon', ['name' => 'info', 'small' => true]){{ $fieldErrors['comment'] }}</p>@endif
            <textarea class="lc-champ" id="comment" name="comment" maxlength="{{ $max }}" @if ($fieldErrors['comment']) aria-invalid="true" @endif aria-describedby="{{ $fieldErrors['comment'] ? 'comment-error ' : '' }}comment-hint">{{ $values['comment'] }}</textarea>
        </div>

        <div><button type="submit" class="lc-bouton lc-bouton--primaire">Envoyer mon avis</button></div>
    </form>
@endsection
