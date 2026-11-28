<!DOCTYPE html>
<html lang="fr" xmlns="http://www.w3.org/1999/xhtml">
<head>
@include('mail.partials.head', ['title' => 'Vos lettres '.$instanceName.' sont en pause'])
</head>
<body style="margin:0;padding:0;">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">Un clic pour les reprendre. Sans nouvelle de vous, votre adresse sera effacée le {{ $eraseOn }}.&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="outer">
<tr><td align="center" style="padding: 0 0 24px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" class="sheet" style="width:600px;max-width:600px;">
@include('mail.partials.beta-notice')
@include('mail.partials.bar', ['instanceName' => $instanceName, 'shareMailto' => null])

  <tr><td class="choisi px" style="padding: 26px 32px 28px;">
    <h1 class="h1">Vos lettres sont en pause</h1>
  </td></tr>

  <tr><td class="px" style="padding: 28px 32px 32px;">
    <p class="text" style="margin:0 0 14px;">Depuis quelques semaines, nous vous demandions en tête de chaque lettre si vous la lisiez toujours. Nous ne mesurons pas l’ouverture des lettres : sans réponse de votre part, nous avons arrêté les envois.</p>
    <p class="text" style="margin:0 0 20px;">Vous voulez les recevoir de nouveau ? Un clic suffit, vos réglages sont gardés.</p>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="stack"><tr><td class="btn-primaire-cell">
      <a href="{{ $resumeUrl }}" class="btn-primaire">Reprendre mes lettres</a>
    </td></tr></table>
    <p class="text" style="margin:20px 0 0;">Sans nouvelle de vous, nous effacerons votre adresse et vos réglages le {{ $eraseOn }}. Vous n’aurez rien d’autre à faire, et nous ne vous écrirons plus d’ici là.</p>
  </td></tr>

  <tr><td class="accent px" style="padding: 28px 32px 32px;">
    <p class="small" style="margin:0 0 14px;">Ce message est envoyé à l’adresse {{ $recipient }}, inscrite à {{ $instanceName }}.</p>
    <p class="small" style="margin:0 0 14px;"><a href="{{ $preferencesUrl }}">Modifier mes préférences</a> · <a href="{{ $unsubscribeUrl }}">Me désinscrire tout de suite</a> · <a href="{{ rtrim((string) config('app.url'), '/') }}/confidentialite">Vie privée</a></p>
    <p class="small" style="margin:0;">Pas de publicité, pas de suivi d’ouverture.</p>
  </td></tr>

</table>
</td></tr>
</table>
</body>
</html>
