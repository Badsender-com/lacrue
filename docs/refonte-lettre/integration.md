# Lettre La Crue · dossier d'intégration pour Grégory

Version du 26 novembre 2026. La lettre décrite ici part aux abonnés depuis le 26 novembre : tes corrections seront reportées dans le gabarit après coup.

## Ce qu'est la lettre

La Crue lit les flux RSS de médias indépendants, range les articles par rubriques et envoie à chaque abonné une lettre composée selon ses réglages (rythme, thèmes, régions, nombre d'articles : 10, 20 ou 30). Chaque article renvoie vers le média.

Règles du produit qui touchent le HTML :

- jamais le texte complet d'un article : titre, extrait d'environ 200 caractères, nom du média, lien ;
- aucun pixel d'ouverture, aucun identifiant d'abonné dans les liens d'articles (les clics sont comptés par média et par jour, par une redirection `/r/{code}` partagée) ;
- aucune ressource tierce : polices, logo et image de tête sont servis par lacrue.media, avec la même adresse pour tous les lecteurs ;
- une seule image d'article par lettre (celle de l'article de tête), toujours une copie allégée faite par l'instance.

## Contenu du dossier

- `maquettes/` : les cas rendus par la production, avec de vrais articles du jour (HTML final tel qu'il part, styles mis en ligne, et version texte) :
  - `1-lettre-chargee` : 30 articles, 14 rubriques (le volume maximal), avec la jauge « Le niveau monte » (chiffres de démonstration, pas encore en production) ;
  - `2-un-article` ;
  - `3-cas-limites` : le titre le plus long de la base, un article sans extrait, un article payant, « Le mot de La Crue » ;
  - `4-premiere-lettre` : bloc de confirmation en tête ;
  - `5-vous-lisez-toujours` : bloc de reconfirmation, deux lettres par jour (heure après la date) ;
  - `6-message-de-pause` ;
  - `7-sans-article`.
- `sources/` : ce qui produit ces fichiers.
  - `edition.blade.php` : le gabarit (Blade, Laravel). Les `{{ }}` et `@if` sont remplacés au rendu.
  - `edition.css` : les styles **mis en ligne** à l'envoi (CssToInlineStyles) sur chaque élément qui porte la classe.
  - `partials/head.blade.php` : le `<style>` de l'en-tête, **non mis en ligne** : `@font-face`, point de rupture mobile, mode sombre, et le conditionnel `mso` qui force Arial.
  - `partials/bar.blade.php` (logo et bouton « Partager »), `partials/beta-notice.blade.php` (bandeau bêta), `reconfirmation-pause.blade.php`, et les versions texte.

Pour me renvoyer une correction : le plus simple est de modifier directement les fichiers de `sources/` (ou de m'envoyer le HTML corrigé d'un cas, je reporterai dans le gabarit).

## Choix faits, et pourquoi

| Sujet | Choix | Raison |
| --- | --- | --- |
| Structure | Tableaux imbriqués, 600 px, une colonne, un seul point de rupture à 620 px | Charte Badsender |
| Styles | Mis en ligne au rendu ; le `<style>` de tête ne porte que polices, mobile et mode sombre | Gmail sans `<style>` (comptes non Google) |
| Police du texte | Posée sur les cellules (`.px`, `.art`) et héritée par les paragraphes, pas répétée sur chaque `<p>` | Poids : voir plus bas. À vérifier dans Outlook Windows (le conditionnel `mso` force Arial partout) |
| Polices web | Space Grotesk (titres, libellés, boutons), Schibsted Grotesk (texte), en woff2, dans un `@media screen` ; repli `'Helvetica Neue', Arial, sans-serif` | Affichées par Apple Mail et iOS ; Gmail et Outlook les ignorent |
| Logo | PNG transparent 280 × 56 affiché en 140 × 28, sur fond nuit, `alt="La Crue"` stylé (couleur, taille) | Le SVG n'est affiché ni par Gmail ni par Outlook |
| Boutons | Angles droits, cellule colorée + lien en `display:inline-block` avec padding. Primaire : latérite, 52 px de haut, un seul par lettre | Design system ; dégradation nulle sans arrondis |
| Rubriques | Trait limon de 32 × 4 px (cellule colorée) devant le nom | Le nom surligné (ombre interne) n'était pas rendu par Gmail : abandonné |
| Titre d'article | Lien vers l'article, sans soulignement ; « Lire sur [média] », souligné, juste en dessous | Beaucoup de lecteurs cliquent sur le titre |
| Ancres du sommaire | `href="#rubrique-…"`, avec `id` sur la cellule et `<a name>` | Ancres ignorées par certaines applications : la lettre reste lisible sans |
| Mode sombre | `color-scheme: light dark` et surcharges `!important` sous `prefers-color-scheme: dark` (jetons du thème sombre du design system) | Les messageries qui inversent elles-mêmes (Gmail app, Outlook) ne sont pas pilotées |
| Préentête | `div` masqué suivi de caractères de remplissage | Éviter que le début du corps apparaisse après le préentête |

## Contraintes à garder en tête

- **Poids** : la lettre de 30 articles pèse 93 Ko (95 415 octets) en piste A, pour une limite de 102 Ko au-delà de laquelle Gmail coupe la lettre. La marge est faible : toute ligne répétée par article (style en ligne, `span`, table) compte trente fois. Le HTML est déjà minifié entre balises.
- **Contenu variable** : titres de 20 à 200 caractères, extraits absents, images de tête absentes ou en hauteur (la copie garde les proportions d'origine, 1040 px de large au plus, affichée en 536 px), noms de médias avec « ! » ou apostrophes, 1 à 14 rubriques.
- **Accessibilité** : corps de texte à 16 px, zones de clic de 44 px au moins, liens soulignés, contrastes AA (latérite #E0703F sous texte nuit #241B3B : 5,1:1).
- **Jetons** : nuit #241B3B, rosée #F7EFEA, limon #7FA898, limon clair #CFE0D6, latérite #E0703F, latérite foncée #A8461F (liens d'action), gris #5E5670, filet #E3E8E5, fond #FFFFFF.

## Testé

- Rendu local : Chromium bureau, mobile 375 px, mode sombre ; polices chargées.
- Envois réels le 26 novembre vers Gmail, Outlook.com et une adresse Badsender. Seul retour à ce jour : le surlignage des rubriques ne passait pas dans Gmail, d'où le passage au trait.
- Pas encore testé : Outlook Windows (bureau), Orange, Apple Mail sur Mac, applications Gmail et Outlook sur mobile en mode sombre.

## Questions ouvertes

1. **Blanc pur** : le design system fixe le fond à #FFFFFF ; la charte Badsender déconseille blanc et noir purs, plus souvent permutés en mode sombre. On garde #FFFFFF ?
2. **Outlook Windows** : l'héritage de la police depuis les cellules tient-il, ou faut-il la répéter (et trouver le poids ailleurs) ?
3. **Boutons** : faut-il un VML ou un `mso-padding-alt` pour que la zone de clic des boutons tienne dans Outlook ?
4. **Trait des rubriques** : la cellule de 4 px de haut garde-t-elle sa hauteur partout (Outlook, Yahoo) ?
5. **Mode sombre forcé** (Gmail app, Outlook) : le logo PNG blanc sur fond nuit reste-t-il lisible si le bandeau est éclairci ? Faut-il un contour ?
6. **Image de tête en hauteur** : je propose de recadrer la copie en 2:1 au moment où l'instance la fait. Un avis ?
7. **Préentête et remplissage** : la séquence actuelle te convient-elle ?
8. Tout ce que tu vois d'autre.
