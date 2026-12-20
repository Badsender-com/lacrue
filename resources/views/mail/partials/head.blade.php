{{-- En-tête commun des emails refondus (T45a) : polices, mobile, mode sombre. Ces règles ne sont pas mises en ligne. --}}
@php($fonts = rtrim((string) config('app.url'), '/').'/fonts')
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $title }}</title>
<!--[if mso]><style>* { font-family: Arial, Helvetica, sans-serif !important; }</style><![endif]-->
<style>
/* Polices servies par l'instance (même adresse pour tous les lecteurs) ; Gmail et Outlook les ignorent, la lettre tient en Helvetica Neue ou Arial. */
@media screen {
  @font-face { font-family: 'Space Grotesk'; font-weight: 500; font-style: normal; src: url('{{ $fonts }}/space-grotesk-500.woff2') format('woff2'); }
  @font-face { font-family: 'Space Grotesk'; font-weight: 600; font-style: normal; src: url('{{ $fonts }}/space-grotesk-600.woff2') format('woff2'); }
  @font-face { font-family: 'Space Grotesk'; font-weight: 700; font-style: normal; src: url('{{ $fonts }}/space-grotesk-700.woff2') format('woff2'); }
  @font-face { font-family: 'Schibsted Grotesk'; font-weight: 400; font-style: normal; src: url('{{ $fonts }}/schibsted-grotesk-400.woff2') format('woff2'); }
  @font-face { font-family: 'Schibsted Grotesk'; font-weight: 600; font-style: normal; src: url('{{ $fonts }}/schibsted-grotesk-600.woff2') format('woff2'); }
  @font-face { font-family: 'Schibsted Grotesk'; font-weight: 700; font-style: normal; src: url('{{ $fonts }}/schibsted-grotesk-700.woff2') format('woff2'); }
}
:root { color-scheme: light dark; supported-color-schemes: light dark; }
/* Seul point de rupture : petits écrans. */
@media only screen and (max-width: 620px) {
  .sheet { width: 100% !important; }
  .px { padding-left: 20px !important; padding-right: 20px !important; }
  .h1 { font-size: 26px !important; line-height: 31px !important; }
  .titre-article { font-size: 19px !important; line-height: 24px !important; }
  /* Bouton principal en pleine largeur : la table, sa ligne et sa cellule (d'après Grégory). */
  .stack, .stack tbody, .stack tr, .stack td { display: block !important; width: 100% !important; }
  .btn-primaire { display: block !important; text-align: center !important; }
  .hide-mobile { display: none !important; }
}
/* Mode sombre (Apple Mail, iOS, certaines applications) : jetons du thème « sombre ». */
@media (prefers-color-scheme: dark) {
  body, .outer, .sheet { background-color: #18122A !important; }
  .text, .small, .h1, .rubrique, .titre-article, .titre-lien, .h2, .edition, .libelle-encre, a { color: #F7EFEA !important; }
  .libelle, .compte, .lien-discret, .sep { color: #B9B1C9 !important; }
  .libelle-local, .lien-action { color: #F0936A !important; }
  .accent { background-color: #221A38 !important; }
  .choisi, .jauge-fond { background-color: #253830 !important; }
  .bandeau { background-color: #2C2347 !important; }
  .filet, .pied-filet { border-color: #352C4D !important; }
  .regle { border-color: #F7EFEA !important; }
  .btn-secondaire-cell { border-color: #F7EFEA !important; }
  .btn-secondaire { color: #F7EFEA !important; }
  .etiquette { color: #F7EFEA !important; border-color: #9C93B0 !important; }
  .surligne { box-shadow: inset 0 -9px 0 #33514A !important; }
  .btn-primaire, .beta-text, .beta-link, .btn-primaire-cell a { color: #241B3B !important; }
  .btn-bandeau { color: #F7EFEA !important; }
}
</style>
