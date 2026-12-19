@php
    $texts = new \App\Domain\Mail\LetterTexts;
    $base = rtrim((string) config('app.url'), '/');
    $summary = $texts->summary(array_map(static fn ($s) => $s->label.' ('.count($s->items).')', $view->sections));
    $date = mb_strtoupper(mb_substr($view->dateLabel, 0, 1)).mb_substr($view->dateLabel, 1).($view->timeLabel ? ' · '.$view->timeLabel : '');
@endphp
{!! mb_strtoupper($view->instanceName) !!} · {!! $date !!}
@if ($view->welcomeStep)

{!! mb_strtoupper($view->welcomeStep->label) !!}
{!! $view->welcomeStep->title !!}
{!! $view->welcomeStep->text !!}
@if ($view->welcomeStep->actionLabel && $view->welcomeStep->actionUrl)
{!! $view->welcomeStep->actionLabel !!} : {!! str_starts_with($view->welcomeStep->actionUrl, 'mailto:') ? $base.'/' : $view->welcomeStep->actionUrl !!}
@endif
@foreach ($view->welcomeStep->links as $link)
{!! $link['name'] !!} : {!! $link['url'] !!}
@endforeach
@else
{!! $texts->title($view->mediaCount) !!}
@endif
@if (\App\Support\BetaNotice::enabled() && ! $view->welcome && ! $view->asksReconfirmation())

{!! \App\Support\BetaNotice::plain() !!}
@endif
@if ($view->shareMailto)
Partager {!! $view->instanceName !!} : {!! $base !!}/
@endif
@if ($view->welcome)

BIENVENUE
Voici votre première lettre : des médias indépendants que vous ne connaissez peut-être pas encore, sur vos thèmes. Pour recevoir les suivantes, confirmez votre inscription : sans confirmation sous {{ (int) config('lacrue.signup.pending_days', 7) }} jours, nous effaçons votre adresse.
Confirmer mon inscription : {!! $view->urls->confirm !!}
Je n’ai rien demandé, me désinscrire : {!! $view->urls->welcomeUnsubscribe !!}
@endif
@if ($view->asksReconfirmation())

VOUS LISEZ TOUJOURS ?
Nous ne savons pas si nos lettres sont lues : nous ne mesurons pas leur ouverture. Un clic suffit pour nous le dire.{!! $view->reconfirmBy ? ' Sans réponse avant le '.$view->reconfirmBy.', nous mettons vos envois en pause.' : '' !!}
Oui, je lis toujours : {!! $view->urls->reconfirm !!}
Plus envie de la recevoir ? Me désinscrire : {!! $view->urls->unsubscribe !!}
@endif

@if ($view->articleCount > 0)
{!! $texts->articleCount($view->articleCount) !!} · même règle pour tous
@endif
{!! $view->settingsLine !!}
Personnaliser ma lettre : {!! $view->urls->preferences !!}
Lire la règle : {!! $view->urls->rule !!}

@if ($view->articleCount > 0)
{!! $texts->summaryLead().' '.$summary !!}
@else
Bonjour. Aucun article ne correspond à vos choix parmi les publications des derniers jours. Les prochaines lettres en contiendront dès que vos médias publieront.
@endif
@foreach ($view->sections as $section)

———— {!! mb_strtoupper($section->label) !!} · {!! $texts->articleCount(count($section->items)) !!}
@foreach ($section->items as $item)

{!! $item->title !!}
{!! $item->mediaName !!} · {!! $item->formatLabel !!} · {!! $item->dateLabel !!}{!! $item->placeLabel ? ' · Média local, '.$item->placeLabel : '' !!}{!! $item->paywalled ? ' · Réservé aux abonnés' : '' !!}
@if ($item->excerpt)
{!! $item->excerpt !!}
@endif
{!! $item->readLabel !!} : {!! $item->url !!}
@if ($item->newsletterUrl)
S’abonner à son infolettre : {!! $item->newsletterUrl !!}
@elseif ($item->feedUrl)
Pas d’infolettre : suivre son flux RSS : {!! $item->feedUrl !!}
@endif
Plus ou moins de ce média : {!! $view->urls->mediaChoice($item->mediaId) !!}
@endforeach
@endforeach
@if ($view->discover)

———— DÉCOUVRIR UN MÉDIA
{!! $view->discover['name'] !!}
{!! $view->discover['description'] ?: 'Un média indépendant de vos thèmes, que vous ne suivez pas encore.' !!}
S’abonner à son infolettre : {!! $view->discover['newsletterUrl'] !!}
@endif
@if ($view->projectMessage)

———— LE MOT DE {!! mb_strtoupper($view->instanceName) !!}
{!! $view->projectMessage !!}
@endif

Un article par média et par rubrique, tiré au sort, les plus récents ayant plus de chances. La même règle pour tous.
Lire la règle : {!! $view->urls->rule !!}
Personnaliser ma lettre : {!! $view->urls->preferences !!}

--
Vous recevez cette lettre {!! $view->frequencyLine !!} parce que vous l’avez demandée{!! $view->subscribedOn || $view->recipient ? ' :' : '' !!}{!! $view->subscribedOn ? ' inscription du '.$view->subscribedOn : '' !!}{!! $view->subscribedOn && $view->recipient ? ',' : '' !!}{!! $view->recipient ? ' à l’adresse '.$view->recipient : '' !!}.
Modifier mes préférences : {!! $view->urls->preferences !!}
Faire une pause : {!! $view->urls->pause !!}
Me désinscrire : {!! $view->urls->unsubscribe !!}
Les médias présentés : {!! $view->urls->media !!}
Comment nous choisissons les articles : {!! $view->urls->rule !!}
Vie privée : {!! $base !!}/confidentialite
@if (config('lacrue.feedback.link_in_letters'))
Votre avis sur la lettre : {!! $base !!}/retour
@endif
{!! $view->instanceName !!} est un logiciel libre, porté par {!! config('lacrue.publisher') !!}@if (filled(config('lacrue.publisher_description'))), {!! config('lacrue.publisher_description') !!}@endif. Pas de publicité, pas de suivi d’ouverture.
@if ($view->expiresOn)
Cette sélection expire le {!! $view->expiresOn !!}.
@endif
