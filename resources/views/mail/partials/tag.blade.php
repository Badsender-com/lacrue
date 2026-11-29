{{--
  Étiquette courte de la ligne d'un article (« Local », « Abonnés »). Le mot court est caché aux
  lecteurs d'écran, qui lisent la version longue ; celle-ci est masquée à l'œil (taille d'un pixel,
  couleur transparente, mso-hide pour Outlook) plutôt que retirée (display:none la tairait aussi).
  Le title donne la version longue au survol, dans les messageries web.
--}}<span class="etiquette" title="{{ $long }}"><span aria-hidden="true">{{ $short }}</span><span style="display:inline-block;width:1px;height:1px;overflow:hidden;font-size:1px;line-height:1px;color:transparent;white-space:nowrap;mso-hide:all;">{{ $long }}</span></span>
