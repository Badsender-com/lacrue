{{-- Barre d'en-tête : logo (image servie par l'instance, même adresse pour tous) et « Partager » --}}
@php($base = rtrim((string) config('app.url'), '/'))
<tr><td class="bandeau px" style="padding: 14px 32px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
    <td valign="middle"><a href="{{ $base }}/" style="text-decoration:none;"><img src="{{ $base }}/img/la-crue-logo-inverse.png" width="140" height="28" alt="{{ $instanceName }}" style="display:block;border:0;width:140px;height:28px;color:#F7EFEA;font-family:'Space Grotesk','Helvetica Neue',Arial,sans-serif;font-size:20px;font-weight:700;line-height:28px;"></a></td>
    @if (! empty($shareMailto))
    <td align="right" valign="middle" style="padding-left: 16px;">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td class="btn-bandeau-cell">
        <a href="{{ $shareMailto }}" class="btn-bandeau" title="Partager {{ $instanceName }} par email">Partager</a>
      </td></tr></table>
    </td>
    @endif
  </tr></table>
</td></tr>
