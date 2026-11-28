{!! mb_strtoupper($instanceName) !!}
@if (\App\Support\BetaNotice::enabled())

{!! \App\Support\BetaNotice::plain() !!}
@endif

VOS LETTRES SONT EN PAUSE

Depuis quelques semaines, nous vous demandions en tête de chaque lettre si vous la lisiez toujours. Nous ne mesurons pas l’ouverture des lettres : sans réponse de votre part, nous avons arrêté les envois.

Vous voulez les recevoir de nouveau ? Un clic suffit, vos réglages sont gardés.
Reprendre mes lettres : {!! $resumeUrl !!}

Sans nouvelle de vous, nous effacerons votre adresse et vos réglages le {!! $eraseOn !!}. Vous n’aurez rien d’autre à faire, et nous ne vous écrirons plus d’ici là.

--
Ce message est envoyé à l’adresse {!! $recipient !!}, inscrite à {!! $instanceName !!}.
Modifier mes préférences : {!! $preferencesUrl !!}
Me désinscrire tout de suite : {!! $unsubscribeUrl !!}
Vie privée : {!! rtrim((string) config('app.url'), '/') !!}/confidentialite
Pas de publicité, pas de suivi d’ouverture.
