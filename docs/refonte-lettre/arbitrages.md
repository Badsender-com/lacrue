# Refonte de la lettre · arbitrages et retours pour le design system

Journal des décisions prises pendant T45a qui s'écartent du design system (artefact « La Crue ») ou le complètent. Il sert de base à la note de retour pour Olivier, remise à la fin de l'exercice. Chaque ligne dit si le design system a déjà été mis à jour.

| Date | Sujet | Décision | Design system |
| --- | --- | --- | --- |
| 2026-11-26 | Sommaire de la lettre | Une phrase avec les rubriques en liens et leur nombre d'articles entre parenthèses, pas une liste graduée : le sommaire ne doit pas prendre de hauteur. | Mis à jour le 26 novembre (guide et aperçu `LettreSommaire`, cadre des écrits, README). |
| 2026-11-26 | Polices dans la lettre | Space Grotesk et Schibsted Grotesk hébergées sur lacrue.media et chargées dans la lettre ; elles s'affichent là où la messagerie le permet (Apple Mail, iOS, certaines applications), sinon repli Helvetica Neue puis Arial. Même règle que l'image de tête : même adresse pour tous les lecteurs, rien de compté. | À proposer : le README dit seulement que la lettre doit tenir sans les polices web. |
| 2026-11-26 | Logo dans la lettre | Image servie par l'instance, texte de remplacement « La Crue » : le SVG n'est affiché ni par Gmail ni par Outlook. | À proposer : fournir une version PNG du logo inversé (sur `bandeau`), à 2× pour les écrans haute densité. |
| 2026-11-26 | Bandeaux exceptionnels | Le bandeau bêta s'efface quand la lettre porte un bloc d'action (confirmation de la première lettre, « Vous lisez toujours ? ») : une seule chose à faire en haut de lettre. Il reste dans les autres lettres et dans le message de pause. | À proposer : préciser la règle du cadre « un seul bandeau exceptionnel par lettre » (les blocs d'action passent avant le bandeau bêta). |
| 2026-11-26 | Date, deux lettres par jour | L'heure suit la date dans le libellé, seulement pour ce rythme (« MERCREDI 25 NOVEMBRE 2026 · 18 H »). | À proposer : ferme le point ouvert du cadre. |
| 2026-11-26 | Statut de suivi des rubriques | Supprimé : toujours vrai, il n'apprend rien et coûte une ligne par rubrique. | À proposer : guide `LettreRubrique`. |
| 2026-11-26 | « Soutenir La Crue » | Pas affiché tant qu'il n'existe ni page ni moyen de don. | À proposer : guide `LettrePied`. |
| 2026-11-26 | Nombre d'articles en haut de lettre | Dit une seule fois, dans le bandeau d'édition ; le titre 1 donne les rubriques, le sommaire commence par « Bonjour, au sommaire : ». | À proposer : cadre, « Barre d'en-tête et bloc titre ». |
| 2026-11-26 | Bouton du pied | « Personnaliser ma lettre » en bouton primaire dans le bloc « La règle et l'action » ; le pied n'a que des liens. | À proposer : aperçu `LettrePied` (bouton secondaire). |
| 2026-11-26 | Sommaire long | La phrase nomme les quatre premières rubriques puis compte les autres : « Bonjour, au sommaire : A (2), B (3), C (1), D (4) et 10 autres. » Les rubriques non nommées restent dans la lettre, dans l'ordre. | À proposer : guide `LettreSommaire`. |
| 2026-11-28 | Objet, préentête et titre 1 | L'objet était identique d'une lettre à l'autre pour un même lecteur (ses rubriques, « 20 articles ») : certaines messageries regroupaient les éditions, et le titre 1 recopiait l'objet. Objet : les médias de la lettre, tirés au sort d'après l'édition, 50 caractères visés (« Mediapart, Narval et 14 autres médias »). Préentête : les rubriques et le nombre d'articles. Titre 1 : « Le niveau monte : 16 médias à lire chez eux », dans l'élan du titre d'accueil (« Ce que publient… », jugé trop mou, remplacé le jour même). Bandeau : « 20 articles · même règle pour tous ». | À reporter dans le cadre : « Objet » (format, règle « pas de une » inchangée : le tirage n'est pas un choix), « Préentête », « Titre 1 », « Bandeau d'édition » ; ligne dans « Tranchés ». |
| 2026-11-28 | Liens et libellés sur limon clair | Les encarts du programme de bienvenue posent un libellé et des liens d'action dans le bloc titre (limon clair), où la latérite foncée (#A8461F) n'atteint que 4,3:1. Ils passent en #923C1A (5,3:1), dans ce bloc seulement ; ailleurs, la latérite foncée ne change pas. | Mis à jour le 28 novembre (version 36) : jetons `laterite-profonde` et `lien-action-sur-choisi` (sombre : #F0936A, 5,4:1), notes de `laterite-foncee` et `lien-action`. |
| 2026-11-28 | Articles réservés aux abonnés | Décision de l'équipe : l'étiquette de la lettre devient « Réservé aux abonnés » (au lieu de « Accès payant », n° 34 de `textes.md`), seulement sur les articles concernés. La fiche publique d'un média dit « Accès libre à tous les articles », « Certains articles sont réservés aux abonnés » ou « Tous les articles sont réservés aux abonnés » ; l'annuaire, l'inscription, le centre de préférences, la règle et le diagnostic suivent le même vocabulaire. | À proposer : remplacer l'étiquette « Accès payant » du design system. |
| 2026-11-26 | Titre d'article | Cliquable, vers l'article, sans soulignement ; « Lire sur [média] », souligné, reste le lien signalé. Beaucoup de lecteurs cliquent sur le titre. | À proposer : aperçu `LettreArticle`, et exception à « liens toujours soulignés » pour un titre doublé d'un lien explicite. |
| 2026-11-26 | Rubriques | Piste A : trait limon de 32 × 4 px devant le nom. La piste B (nom surligné en limon clair) avait été choisie, puis abandonnée après le test du 26 novembre : le surlignage n'apparaît pas dans Gmail. | À proposer : guide `LettreRubrique` (le trait est une cellule colorée, rendue partout ; un surlignage par ombre ou dégradé ne l'est pas dans Gmail ni Outlook). |
| 2026-11-26 | Jauge « Le niveau monte » | Dans la maquette pour Grégory, hors de la première mise en production : les chiffres ne sont pas encore calculés. | Sans changement. |
| 2026-12-20 | Boutons dans Outlook (retours de Grégory) | Repris de son projet Maizzle (`lacrue-gabarits`) : la marge intérieure d'un bouton doit être portée par une cellule, Outlook ignorant celle d'un lien. Fait avec `mso-padding-alt` sur la cellule (lu par Outlook seul) en gardant la marge sur le lien ailleurs : sa version, qui met la marge sur une cellule intérieure, réduisait la zone de clic au texte (20 px) hors d'Outlook. Un seul gabarit de bouton (`mail/partials/button.blade.php`) ; sur mobile, le bouton principal prend toute la largeur (table, ligne et cellule, comme chez lui). Le reste de son projet correspond à la lettre en production. | À proposer : guide des boutons de la lettre (marge pour Outlook, zone de clic). |

## Site (T45b), décisions prises pendant l'intégration

- **Bandeau bêta du site** : en latérite, texte nuit, comme dans la lettre (le site utilisait un jaune hors palette).
- **En-tête sur mobile** : sans le bouton « Recevoir La Crue », comme l'aperçu mobile `EnTete` ; la navigation passe sous le logo.
- **Sommaires** : intitulés « Sur cette page » (aperçu `Sommaire`) sur la règle, les réglages, la fiche d'un média et la page vie privée.
- **Étiquettes cliquables de l'annuaire** : 24 px de haut (minimum WCAG 2.5.8), pas 44 px, pour garder la forme de `Etiquette`. À proposer : préciser la règle de zone de clic pour les étiquettes-filtres.
- **Score du diagnostic** : couleurs par jetons (`trait`, `action`, `erreur`), toujours avec un mot. À proposer : un composant « jauge de score » pour la fiche d'un média.
- **Administration** : couleurs et polices du design system, thème clair seulement, mise en page inchangée.
- **Icône manquante** : rien pour « logiciel libre » dans les 24 icônes.

## Voix et convictions (26 novembre 2026)

Diagnostic et pistes : `docs/refonte-site/voix-pistes.md`. Choix validés un par un dans le chat, publiés sur le site le 26 novembre. **Cadre des écrits mis à jour dans le design system le 26 novembre (version 35)** : registres (4.12), allusion par évitement (4.6), curseur « sobre dans le service, vif dans la conviction », convictions reformulées dans les textes, « le niveau » comme élan dans le titre d'accueil, exemples de la voix (8.3), ligne dans « Tranchés ». Choix de Jonathan à retenir : humour et contre-pied dans les textes de conviction, mais les pages de service restent sobres (confirmation, désinscription, 404 inchangés).

## Écarts relevés en lisant le design system, à remonter

- Aperçu `LettrePied` : point médian (« inscrit·e ») et phrase d'ouverture différente du cadre des écrits.
- Bandeau d'édition : « La règle » dans l'aperçu, « Lire la règle » dans le cadre.
- Fiche générée `LettreBandeau` : mentionne encore « le numéro » (retiré le 26 novembre).
- Cadre des écrits, « Expéditeur » : l'adresse est `bonjour@lacrue.media`, le point « À confirmer » peut être fermé.
- Cadre des écrits, « Article » : « date relative » ; la lettre affiche une date courte (« mar. 24 nov. »), plus sûre pour une lettre lue plus tard.
- Blocs du code absents du design system : « Le mot de La Crue », l'étiquette de contenu payant, « Votre avis sur la lettre », « Version en ligne ».

## Points relevés pendant l'intégration (étape 2), à valider

Validés le 26 novembre, sauf le titre, le sommaire et les rubriques, tranchés autrement (tableau ci-dessus) :

- **Bandeau bêta** : en latérite (`action`) avec le texte nuit (5,1:1), au lieu du jaune vif hors palette. C'est la seule couleur vive du design system ; elle est aussi celle du bouton primaire.
- **Blanc pur** : le design system fixe `fond` à #FFFFFF ; les règles d'email design de Badsender (et un test de l'ancien gabarit) déconseillent le blanc et le noir purs, plus souvent permutés par les modes sombres. À trancher avec Grégory.
- **Hauteur de l'image de tête** : la copie garde les proportions d'origine ; une image en hauteur prend beaucoup de place. Proposé : recadrer la copie en 2:1 (ratio de l'aperçu `LettreArticle`) au moment où l'instance la fait, plutôt qu'en CSS (`object-fit` ignoré par Gmail et Outlook).
- **Poids** : une lettre de 30 articles (le volume maximal) pèse environ 90 Ko, sous la limite de 102 Ko de Gmail. Pour y arriver, la police du texte est posée sur les cellules et héritée par les paragraphes : à vérifier dans Outlook.
- **Polices** : servies avec `Access-Control-Allow-Origin: *`, sans quoi Apple Mail ne les charge pas.

Les points tranchés au fil de l'eau s'ajoutent ici.
