@php
    /** @var \App\Domain\Mail\EditionView $view */
    $texts = new \App\Domain\Mail\LetterTexts;
    $base = rtrim((string) config('app.url'), '/');
    $rubricStyle = ($rubricStyle ?? 'a') === 'b' ? 'b' : 'a';
    // Un seul bouton primaire par lettre : « Personnaliser » cède la place à la confirmation ou à la reconfirmation.
    $personalizePrimary = ! $view->welcome && ! $view->asksReconfirmation();
    $dateLine = mb_strtoupper(mb_substr($view->dateLabel, 0, 1)).mb_substr($view->dateLabel, 1).($view->timeLabel ? ' · '.$view->timeLabel : '');
@endphp
<!DOCTYPE html>
<html lang="fr" xmlns="http://www.w3.org/1999/xhtml">
<head>
@include('mail.partials.head', ['title' => $view->subject])
</head>
<body style="margin:0;padding:0;">
{{-- Préentête, affiché à côté de l'objet dans la boîte de réception --}}
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{{ $view->preheader }}&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="outer">
<tr><td align="center" style="padding: 0 0 24px;">

<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" class="sheet" style="width:600px;max-width:600px;">
{{-- Le bandeau bêta s'efface quand la lettre demande une action (confirmation, « Vous lisez toujours ? ») --}}
@include('mail.partials.beta-notice', ['hideBeta' => $view->welcome || $view->asksReconfirmation()])

  @if ($view->welcome)
  {{-- Bienvenue (première lettre) : le seul bouton primaire de cette lettre --}}
  <tr><td class="accent px" style="padding: 24px 32px;">
    <p class="libelle libelle-encre" style="margin:0 0 8px;">Bienvenue</p>
    <p class="text" style="margin:0 0 16px;">Voici votre première lettre : des médias indépendants que vous ne connaissez peut-être pas encore, sur vos thèmes. Pour recevoir les suivantes, confirmez votre inscription : sans confirmation sous {{ (int) config('lacrue.signup.pending_days', 7) }} jours, nous effaçons votre adresse.</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="stack"><tr><td class="btn-primaire-cell">
      <a href="{{ $view->urls->confirm }}" class="btn-primaire">Confirmer mon inscription</a>
    </td></tr></table>
    <p class="small" style="margin:14px 0 0;"><a href="{{ $view->urls->welcomeUnsubscribe }}">Je n’ai rien demandé : me désinscrire</a></p>
  </td></tr>
  @endif

  @if ($view->asksReconfirmation())
  {{-- « Vous lisez toujours ? » (T36) : seul le clic compte, l'ouverture n'est jamais mesurée --}}
  <tr><td class="accent px" style="padding: 24px 32px;">
    <p class="libelle libelle-encre" style="margin:0 0 8px;">Vous lisez toujours ?</p>
    <p class="text" style="margin:0 0 16px;">Nous ne savons pas si nos lettres sont lues : nous ne mesurons pas leur ouverture. Un clic suffit pour nous le dire.@if ($view->reconfirmBy) Sans réponse avant le {{ $view->reconfirmBy }}, nous mettons vos envois en pause.@endif</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="stack"><tr><td class="btn-primaire-cell">
      <a href="{{ $view->urls->reconfirm }}" class="btn-primaire">Oui, je lis toujours</a>
    </td></tr></table>
    <p class="small" style="margin:14px 0 0;">Plus envie de la recevoir ? <a href="{{ $view->urls->unsubscribe }}">Me désinscrire</a></p>
  </td></tr>
  @endif

@include('mail.partials.bar', ['instanceName' => $view->instanceName, 'shareMailto' => $view->shareMailto])

  {{-- Bloc titre : la date en libellé, le nombre de médias en titre 1 (les médias sont dans l’objet, les rubriques dans le préentête).
       Programme de bienvenue : l'encart du jour remplace le titre 1 (libellé du sujet, titre, texte, action). --}}
  <tr><td class="choisi px" style="padding: 26px 32px 28px;">
    <p class="libelle libelle-encre" style="margin:0 0 10px;">{{ $dateLine }}</p>
    @if ($step = $view->welcomeStep)
    <p class="libelle libelle-local" style="margin:0 0 6px;">{{ $step->label }}</p>
    <h1 class="h1">{{ $step->title }}</h1>
    <p class="text" style="margin:12px 0 0;">{{ $step->text }}</p>
    @if ($step->actionLabel && $step->actionUrl)
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="stack" style="margin-top:16px;"><tr><td class="btn-secondaire-cell">
      <a href="{{ $step->actionUrl }}" class="btn-secondaire">{{ $step->actionLabel }}</a>
    </td></tr></table>
    @endif
    @if ($step->links !== [])
    <p class="text" style="margin:16px 0 0;">@foreach ($step->links as $link)<a href="{{ $link['url'] }}" class="lien-action">{{ $link['name'] }}</a>@if (! $loop->last)&nbsp;· @endif @endforeach</p>
    @endif
    @else
    <h1 class="h1">{{ $texts->title($view->mediaCount) }}</h1>
    @endif
  </td></tr>

  {{-- Bandeau d'édition : le décompte (seul endroit où il figure), les réglages, deux liens --}}
  <tr><td class="accent px" style="padding: 14px 32px;">
    @if ($view->articleCount > 0)
    <p class="edition" style="margin:0 0 4px;"><span class="repere" aria-hidden="true">▸</span>&nbsp;<strong class="edition-compte">{{ $texts->articleCount($view->articleCount) }}</strong> · même règle pour tous</p>
    @endif
    <p class="edition">{{ $view->settingsLine }} <a href="{{ $view->urls->preferences }}">Personnaliser ma lettre</a> · <a href="{{ $view->urls->rule }}">Lire la règle</a></p>
  </td></tr>

  {{-- Sommaire : une phrase, pour ne pas prendre de hauteur avant les articles --}}
  <tr><td class="px" style="padding: 24px 32px 0;">
    @if ($view->articleCount > 0)
    <p class="text">{{ $texts->summaryLead() }} {!! $texts->summary(array_map(static fn ($s): string => '<a href="#'.e($s->anchor).'">'.e($s->label).'</a>&nbsp;('.count($s->items).')', $view->sections)) !!}</p>
    @else
    <p class="text">Bonjour. Aucun article ne correspond à vos choix parmi les publications des derniers jours. Les prochaines lettres en contiendront dès que vos médias publieront.</p>
    @endif
  </td></tr>

  {{-- Rubriques et articles --}}
  @foreach ($view->sections as $section)
  @php($parts = $texts->sectionParts($section->label))
  <tr><td class="px" id="{{ $section->anchor }}" style="padding: 40px 32px 0;">
    <a name="{{ $section->anchor }}"></a>
    @if ($parts['kicker'])
    <p class="libelle libelle-local" style="margin:0 0 6px;">{{ $parts['kicker'] }}</p>
    @endif
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
      @if ($rubricStyle === 'a')
      <td width="44" valign="middle" style="width:44px;padding-right:12px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="trait" width="32" height="4" style="width:32px;height:4px;font-size:0;line-height:0;">&nbsp;</td></tr></table></td>
      <td valign="middle"><h2 class="rubrique">{{ $parts['name'] }}</h2></td>
      @else
      <td valign="bottom"><h2 class="rubrique rubrique-b"><span class="surligne">{{ $parts['name'] }}</span></h2></td>
      @endif
      <td align="right" valign="middle" class="compte" style="padding-left:12px;">{{ $texts->articleCount(count($section->items)) }}</td>
    </tr></table>

    @foreach ($section->items as $item)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="art{{ $loop->first ? '' : ' filet' }}" style="padding: 20px 0;">
      @if ($item->imageUrl)
        <a href="{{ $item->url }}" style="text-decoration:none;"><img src="{{ $item->imageUrl }}" alt="" width="536" class="lead-image" style="margin-bottom: 14px;"></a>
      @endif
      <p class="libelle" style="margin:0 0 8px;">{{ $item->mediaName }} · {{ $item->formatLabel }} · {{ $item->dateLabel }}@if ($item->placeLabel)&nbsp; @include('mail.partials.tag', ['short' => 'Local', 'long' => 'Média local, '.$item->placeLabel])@endif{!! '' !!}@if ($item->paywalled)&nbsp; @include('mail.partials.tag', ['short' => 'Abonnés', 'long' => 'Réservé aux abonnés'])@endif</p>
      <h3 class="titre-article"><a href="{{ $item->url }}" class="titre-lien">{{ $item->title }}</a></h3>
      @if ($item->excerpt)<p class="text" style="margin:8px 0 0;">{{ $item->excerpt }}</p>@endif
      <p style="margin:10px 0 0;"><a href="{{ $item->url }}" class="lien-action">{{ $item->readLabel }}</a></p>
      <p class="small" style="margin:6px 0 0;">
        @if ($item->newsletterUrl)<a href="{{ $item->newsletterUrl }}">S’abonner à son infolettre</a> · @elseif ($item->feedUrl)Pas d’infolettre : <a href="{{ $item->feedUrl }}">suivre son flux RSS</a> · @endif<a href="{{ $view->urls->mediaChoice($item->mediaId) }}" class="lien-discret">Plus ou moins de ce média</a>
      </p>
    </td></tr></table>
    @endforeach
  </td></tr>
  @endforeach

  @if ($view->discover)
  {{-- Découvrir un média : choisi par la règle, jamais d'après le lecteur --}}
  <tr><td class="px" style="padding: 32px 32px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="art choisi" style="padding: 24px;">
      <p class="libelle libelle-encre" style="margin:0 0 10px;"><span class="repere" aria-hidden="true">▸</span>&nbsp;Découvrir un média</p>
      <h2 class="h2" style="margin:0 0 10px;">{{ $view->discover['name'] }}</h2>
      <p class="text" style="margin:0 0 16px;">{{ $view->discover['description'] ?: 'Un média indépendant de vos thèmes, que vous ne suivez pas encore.' }}</p>
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="btn-secondaire-cell">
        <a href="{{ $view->discover['newsletterUrl'] }}" class="btn-secondaire">S’abonner à son infolettre</a>
      </td></tr></table>
    </td></tr></table>
  </td></tr>
  @endif

  @if ($view->projectMessage)
  {{-- Le mot de La Crue (écrit dans l'administration) --}}
  <tr><td class="px" style="padding: 32px 32px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="art filet" style="padding: 20px 0 0;">
      <p class="libelle libelle-encre" style="margin:0 0 8px;">Le mot de {{ $view->instanceName }}</p>
      <p class="text">{!! nl2br(e($view->projectMessage)) !!}</p>
    </td></tr></table>
  </td></tr>
  @endif

  @if ($view->gauge)
  {{-- Jauge « Le niveau monte » : chiffres agrégés, jamais un suivi individuel (maquette) --}}
  <tr><td class="px" style="padding: 32px 32px 0;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="art regle" style="padding: 24px 0 0;">
      <h2 class="h2 h2-petit" style="margin:0 0 10px;">Le niveau monte.</h2>
      <p class="text" style="margin:0 0 14px;">{{ number_format($view->gauge['readers'], 0, ',', ' ') }} lectrices et lecteurs. Ce mois-ci, {{ number_format($view->gauge['visits'], 0, ',', ' ') }} visites envoyées aux médias indépendants.</p>
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
        <td class="jauge-niveau" width="{{ $view->gauge['percent'] }}%" height="14" style="height:14px;font-size:0;line-height:0;">&nbsp;</td>
        <td class="jauge-fond" height="14" style="height:14px;font-size:0;line-height:0;">&nbsp;</td>
      </tr></table>
      <p class="small" style="margin:6px 0 0;text-align:right;"><span class="compte">Prochain palier : {{ number_format($view->gauge['next'], 0, ',', ' ') }}</span></p>
    </td></tr></table>
  </td></tr>
  @endif

  {{-- La règle et l'action --}}
  <tr><td class="px" style="padding: 40px 32px 32px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="art regle" style="padding: 24px 0 0;">
      <p class="text" style="margin:0 0 16px;">Un article par média et par rubrique, tiré au sort, les plus récents ayant plus de chances. La même règle pour tous. <a href="{{ $view->urls->rule }}">Lire la règle</a></p>
      @if ($personalizePrimary)
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="stack"><tr><td class="btn-primaire-cell">
        <a href="{{ $view->urls->preferences }}" class="btn-primaire">Personnaliser ma lettre</a>
      </td></tr></table>
      @else
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="btn-secondaire-cell">
        <a href="{{ $view->urls->preferences }}" class="btn-secondaire">Personnaliser ma lettre</a>
      </td></tr></table>
      @endif
    </td></tr></table>
  </td></tr>

  {{-- Pied --}}
  <tr><td class="accent px" style="padding: 28px 32px 32px;">
    <p class="small" style="margin:0 0 14px;">Vous recevez cette lettre {{ $view->frequencyLine }} parce que vous l’avez demandée{{ $view->subscribedOn || $view->recipient ? ' :' : '' }}{{ $view->subscribedOn ? ' inscription du '.$view->subscribedOn : '' }}{{ $view->subscribedOn && $view->recipient ? ',' : '' }}{{ $view->recipient ? ' à l’adresse '.$view->recipient : '' }}.</p>
    <p class="small" style="margin:0 0 14px;"><a href="{{ $view->urls->preferences }}">Modifier mes préférences</a> · <a href="{{ $view->urls->pause }}">Faire une pause</a> · <a href="{{ $view->urls->unsubscribe }}">Me désinscrire</a></p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td class="art pied-filet" style="padding: 14px 0 0;">
      <p class="small" style="margin:0 0 14px;"><a href="{{ $view->urls->media }}">Les médias présentés</a> · <a href="{{ $view->urls->rule }}">Comment nous choisissons les articles</a> · <a href="{{ $base }}/confidentialite">Vie privée</a>@if (config('lacrue.feedback.link_in_letters')) · <a href="{{ $base }}/retour">Votre avis sur la lettre</a>@endif @if ($view->urls->webVersion) · <a href="{{ $view->urls->webVersion }}">Version en ligne</a>@endif</p>
      <p class="small" style="margin:0;">{{ $view->instanceName }} est un logiciel libre, porté par {{ config('lacrue.publisher') }}@if (filled(config('lacrue.publisher_description'))), {{ config('lacrue.publisher_description') }}@endif. Pas de publicité, pas de suivi d’ouverture.</p>
      @if ($view->expiresOn)<p class="small" style="margin:14px 0 0;"><span class="lien-discret" style="text-decoration:none;">Cette sélection expire le {{ $view->expiresOn }}.</span></p>@endif
    </td></tr></table>
  </td></tr>

</table>

</td></tr>
</table>
</body>
</html>
