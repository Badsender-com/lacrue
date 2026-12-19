# Note de retour pour le design system La Crue

Remise le 19 décembre 2026, à la fin de T45a (la lettre) et de T45b (le site). Elle reprend, rangés par composant, les écarts et les compléments notés au fil de l'intégration dans `docs/refonte-lettre/arbitrages.md`, qui garde le détail et les dates. Trois marques : **déjà fait** (le design system a été mis à jour), **à reporter** (décision prise dans le code, le design system doit la suivre), **à trancher** (question ouverte).

## Déjà fait dans le design system

- Sommaire de la lettre en une phrase (`LettreSommaire`, cadre des écrits, README), 26 novembre.
- Cadre des écrits, version 35 : registres, allusion par évitement, curseur « sobre dans le service, vif dans la conviction », exemples de la voix, 26 novembre.
- Jetons `laterite-profonde` et `lien-action-sur-choisi` pour les liens posés sur limon clair, version 36, 28 novembre.

## À reporter : la lettre

| Composant | Ce que fait la lettre | Pourquoi |
|---|---|---|
| Objet, préentête, titre 1, bandeau d'édition | Objet : les médias de la lettre, tirés au sort d'après l'édition, 50 caractères visés (« Mediapart, Narval et 14 autres médias »). Préentête : rubriques et nombre d'articles. Titre 1 : « Le niveau monte : 16 médias à lire chez eux ». Bandeau : « 20 articles · même règle pour tous ». Le nombre d'articles n'est dit qu'une fois | Un objet identique d'une lettre à l'autre faisait regrouper les éditions par certaines messageries. Le tirage n'est pas un choix éditorial : la règle « pas de une » tient |
| `LettreSommaire` | Au-delà de quatre rubriques : « A (2), B (3), C (1), D (4) et 10 autres. » | Le sommaire ne doit pas prendre de hauteur |
| `LettreRubrique` | Piste A : trait limon de 32 × 4 px, en cellule colorée. Pas de statut de suivi | Le surlignage (piste B) n'est pas rendu par Gmail ni Outlook. Le statut était toujours vrai et coûtait une ligne par rubrique |
| `LettreArticle` | Titre cliquable sans soulignement, doublé du lien souligné « Lire sur [média] » (ou « Écouter sur », « Regarder sur » quand le lien mène à la plateforme du média, ADR 035). Date courte (« mar. 24 nov. ») | Beaucoup de lecteurs cliquent sur le titre ; une date relative est fausse dans une lettre lue plus tard. Demande une exception écrite à « liens toujours soulignés » |
| Étiquette de contenu payant | « Réservé aux abonnés » au lieu de « Accès payant », sur les seuls articles concernés ; même vocabulaire partout sur le site | Décision de l'équipe du 28 novembre |
| `LettrePied` | « Personnaliser ma lettre » en bouton primaire dans le bloc « La règle et l'action » ; le pied n'a que des liens. Pas de « Soutenir La Crue » tant qu'il n'y a pas de moyen de don | Un seul bouton par bloc |
| Bandeaux exceptionnels | Un bloc d'action (confirmation, « Vous lisez toujours ? ») fait disparaître le bandeau bêta | Une seule chose à faire en haut de lettre : la règle « un seul bandeau exceptionnel » est à préciser |
| Date d'une lettre du soir | Pour le rythme « deux par jour », l'heure suit la date (« MERCREDI 25 NOVEMBRE 2026 · 18 H ») | Ferme le point ouvert du cadre |
| Polices | Space Grotesk et Schibsted Grotesk servies par l'instance (avec `Access-Control-Allow-Origin: *` pour Apple Mail), repli Helvetica Neue puis Arial | Le README dit seulement que la lettre doit tenir sans elles |
| Logo | PNG du logo inversé, à 2×, texte de remplacement « La Crue » | Gmail et Outlook n'affichent pas le SVG |

Blocs du code absents du design system, à dessiner : « Le mot de La Crue », l'étiquette de contenu payant, « Votre avis sur la lettre », « Version en ligne », les encarts du programme de bienvenue, le lien « Plus ou moins de ce média ».

## À reporter : le site

- **Bandeau bêta** : latérite, texte nuit (5,1:1), comme dans la lettre ; le site avait un jaune hors palette.
- **En-tête mobile** : sans le bouton « Recevoir La Crue », navigation sous le logo, comme l'aperçu `EnTete`.
- **Sommaires** : « Sur cette page » sur la règle, les réglages, la fiche d'un média et la page vie privée.
- **Étiquettes-filtres de l'annuaire** : 24 px de haut (minimum WCAG 2.5.8), pas 44 px, pour garder la forme d'`Etiquette`. La règle de zone de clic est à préciser pour ce cas.
- **Score du diagnostic** : couleurs par jetons (`trait`, `action`, `erreur`), toujours avec un mot. Un composant « jauge de score » manque, comme la liste de critères, les questions fréquentes et le dépliant (`details`).
- **Icône** : rien pour « logiciel libre » parmi les 24.
- **Administration** : couleurs et polices du design system, thème clair seulement.

## Écarts relevés dans le design system lui-même

- `LettrePied` : point médian (« inscrit·e ») et phrase d'ouverture différente du cadre des écrits.
- Bandeau d'édition : « La règle » dans l'aperçu, « Lire la règle » dans le cadre.
- `LettreBandeau` : mentionne encore « le numéro », retiré le 26 novembre.
- Cadre des écrits, « Expéditeur » : l'adresse est `bonjour@lacrue.media`, le point « À confirmer » peut être fermé.
- Cadre des écrits, « Article » : « date relative », alors que la lettre affiche une date courte.

## À trancher

- **Blanc pur** : `fond` vaut #FFFFFF ; les règles d'email design de Badsender déconseillent le blanc et le noir purs, plus souvent permutés par les modes sombres.
- **Hauteur de l'image de tête** : la copie garde les proportions d'origine, et une image en hauteur prend beaucoup de place. Proposé : recadrer la copie en 2:1 quand l'instance la fait (`object-fit` est ignoré par Gmail et Outlook).
- **Poids** : une lettre de 30 articles pèse environ 90 Ko, sous la limite de 102 Ko de Gmail, parce que la police du texte est posée sur les cellules et héritée par les paragraphes. À vérifier dans Outlook.
- **Jauge « Le niveau monte »** : dans la maquette, pas en production tant que les chiffres ne sont pas calculés.
