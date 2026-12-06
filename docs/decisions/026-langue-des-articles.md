# 026 · Seulement les articles en français

Statut : décidé (6 décembre 2026).

## Contexte

La Crue reprend des médias francophones, mais certains publient aussi dans d'autres langues, parfois dans le même flux. Cas réel : Vertige Media donne dans un seul flux la version française et la version anglaise de chaque article (adresses « /en/… », guid « …:en »). Les deux versions entraient dans les lettres, rangées dans les mêmes thèmes.

La colonne `articles.language` existait depuis le début (`docs/architecture.md`), mais rien ne la remplissait.

## Décision

- **La langue d'un article se lit, elle ne se devine pas** (`App\Domain\Feeds\ArticleLanguage`, calcul pur). Dans l'ordre :
  1. l'attribut `xml:lang` de l'élément de l'article ;
  2. un segment de langue en tête du chemin de son adresse (« /en/… », « /pt-br/… »), parmi une liste fermée de codes (`ArticleLanguage::URL_LANGUAGES`) : « /tv/ » ou « /eu/ » (Europe) sont des rubriques, pas des langues ;
  3. la langue déclarée par le flux (`language`, `dc:language`, `xml:lang` du flux).
  Sinon, la langue est inconnue (null). Aucun détecteur de langue sur le texte : ce serait un classifieur (ADR 003), et il se tromperait sur les extraits courts.
- **L'adresse passe avant la langue du flux.** Un flux déclare une langue pour tous ses articles ; Vertige Media déclarerait le français pour ses articles anglais. Un article précis l'emporte sur une déclaration générale. C'est un écart volontaire avec l'ordre proposé au départ (élément, flux, adresse).
- On garde le code principal en minuscules (« fr-FR » → « fr »).
- **Sélection** : seuls les articles en français ou de langue inconnue entrent dans les lettres (`App\Domain\Selection\InstanceRules`, appliqué par `EditionBuilder`). Les langues gardées se règlent par instance (`lacrue.selection.languages`, variable `LACRUE_SELECTION_LANGUAGES`, « fr » par défaut ; vide : toutes). La règle est la même pour tous les lecteurs : « mêmes réglages, même lettre » reste vrai.
- **Rattrapage** des articles déjà collectés : `lacrue:fill-article-languages [--media=slug] [--dry-run]`, d'après l'adresse seulement (le flux tel qu'il était à la collecte n'est plus là). Il ne remplit qu'une langue inconnue, jamais n'en change une ; relançable ; l'essai donne le compte par langue et, par média, les articles qui sortiraient des lettres.

## Conséquences

- La page « La règle » le dit : « Nous ne gardons que les articles en français. », avec la langue tirée de la configuration.
- Un article dont la langue est inconnue passe : on préfère laisser passer une traduction rare que retirer un article français faute d'indication.
- Risque connu : un site WordPress installé en anglais déclare « en-US » dans son flux, même quand il publie en français. Quand la langue du flux sera lue (voir ci-dessous), un tel média sortirait des lettres. À vérifier sur les médias repris avant d'activer cette lecture ; la parade la plus simple serait de ne lire que la langue de l'élément et l'adresse.
- **Lecture du flux à brancher** : `FeedItem::$language` et `ParsedFeed::$language` existent, `ArticleNormalizer` et `FeedCollector` les utilisent, mais `FeedParser` (modifié en parallèle par une autre tâche) ne les remplit pas encore. En attendant, seule l'adresse donne la langue, ce qui suffit pour le cas de Vertige Media.
- Aucune donnée personnelle en jeu : la langue est une propriété de l'article.
