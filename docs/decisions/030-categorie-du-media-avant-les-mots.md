# 030 · La catégorie du média avant les mots, faux signes de genre et de format, région du média

Date : 7 décembre 2026. Révise l'ordre des thèmes de l'ADR 024.

## Contexte

Les revues de médias de décembre 2026 ont montré des articles dont aucune catégorie validée ne se retrouvait dans les thèmes. « La Quadrature du steak » (AOC) porte trois catégories validées vers culture et idées (Fiction, Fictions, Nouvelle) ; deux racines du titre et de l'extrait (`tech` dans « technocratique », un mot d'écologie) prenaient les deux places. L'ordre de l'ADR 024 mettait tous les thèmes des mots avant ceux des catégories, même quand une seule racine, trop large, les donnait.

Les mêmes revues ont relevé des enquêtes et des formats donnés à tort :
- « l'enquête est à la traîne » (une enquête judiciaire racontée), « sur *Enquête sur le double fantôme* » (le titre d'un livre critiqué) ;
- la catégorie « Documentaire », qui chez Acrimed, AOC ou Pyrénées Magazine désigne un film critiqué, pas un travail du média ;
- « Jeux vidéo » ou « Jeu » puis « Vidéo » qui donnaient le format vidéo, « Radio France » qui donnait le format podcast.

## Décision

- **Ordre des thèmes** (deux au plus, inchangé) : d'abord les thèmes que donnent à la fois une catégorie et les mots ; s'il n'y en a aucun, le thème que donnent le plus de catégories de l'article prend la première place ; puis les thèmes des mots (le plus de racines d'abord) ; puis les autres thèmes de catégorie. À égalité, l'ordre alphabétique. Le titre garde ainsi une place (ce que voulait l'ADR 024 : un titre précis sous une rubrique « Monde ») et le média aussi.
- **Genre enquête** : « documentaire » n'est plus une racine du genre. Deux motifs s'ajoutent à `genres_exclusions.enquete` : l'enquête racontée (« l'enquête est, avance, piétine, se poursuit… ») et le titre d'œuvre cité (« sur Enquête sur… »).
- **Format** : `FormatWords::SUBJECTS` retire « jeu(x) vidéo(s) », « video game » et « Radio France » du texte des catégories avant d'y chercher un mot de format.
- Racines du dictionnaire changées en base (ADR 016) : `tech` remplacée par « big tech », « high tech », « technolog » ; `interpell` par « interpellation » et « garde à vue ».
- **Régions** : « PACA », « Région Sud » et « Sud Paca » rejoignent les alias de Provence-Alpes-Côte d'Azur. La région d'un média local n'est plus ajoutée à un article qui ne cite que des lieux d'autres régions (Altermidi, média d'Occitanie, sur Marseille). Les régions belges attendent.
- Les racines « quebec » et « canada » restent dans international : pour un lecteur de France, c'est le bon thème, et le nouvel ordre rend leur place aux catégories d'un média québécois.

## Conséquences

- Un média qui catégorise bien voit ses catégories gardées même face à des mots du titre.
- Les articles en base sont reclassés une fois (`lacrue:classify --all`, `docs/operations-de-masse.md`).
- « La règle » et `docs/concept.md` décrivent le nouvel ordre et les nouvelles exclusions dans le même commit.
