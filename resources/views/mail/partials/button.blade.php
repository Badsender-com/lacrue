{{--
  Bouton des emails (T45a, d'après les gabarits de Grégory).
  Paramètres : href, label, variant (primaire, secondaire, bandeau), title (facultatif),
  stack (pleine largeur sur mobile, pour le bouton principal), style (marges de la table).

  Outlook sous Windows ignore la marge intérieure d'un lien : elle est donnée aussi à la cellule
  par mso-padding-alt, que seul Outlook lit. Les autres messageries gardent la marge sur le lien,
  pour que tout le bouton soit cliquable (zone de clic de 44 px au moins).
--}}
@php
    $variant ??= 'primaire';
    $padding = ['primaire' => '16px 24px', 'secondaire' => '10px 18px', 'bandeau' => '10px 16px'][$variant];
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0"@if (! empty($stack)) class="stack"@endif @if (! empty($style)) style="{{ $style }}"@endif><tr><td class="btn-{{ $variant }}-cell" style="mso-padding-alt: {{ $padding }};">
  <a href="{{ $href }}" class="btn-{{ $variant }}"@if (! empty($title)) title="{{ $title }}"@endif>{{ $label }}</a>
</td></tr></table>
