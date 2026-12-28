# ADR 042 · Articles payants des médias mixtes : règle prudente et statut déclaré

Date : 19 décembre 2026. Statut : accepté.

## Contexte

Un article est « payant », « libre » ou « inconnu ». Un média libre donne « libre », un média payant « payant » ; pour un média mixte, seule une catégorie d'accès réservé (« Édition abonnés ») disait « payant ». La composition n'écartait que les articles « payant » : les articles « inconnus » partaient chez les lecteurs qui avaient demandé à ne pas recevoir d'articles réservés aux abonnés.

Le 19 décembre 2026, 33 médias suivis étaient mixtes. Seuls six marquaient une partie de leurs articles. Sur trente jours, environ 1 900 articles étaient « inconnus » (Le Courrier, Mediabask, Politis, Mediacités, Le Crestois, Marsactu…) : la promesse faite à ces lecteurs n'était pas tenue.

Deux voies ont été pesées : traiter l'inconnu comme payant pour ces lecteurs, puis le préciser média par média ; ou ouvrir la page de chaque article pour y lire un marqueur (`isAccessibleForFree`, Poool), ce qui ajoute une requête sortante par article et des pages anti-robots à franchir.

## Décision

1. **Règle prudente.** Un lecteur qui exclut les articles réservés aux abonnés ne reçoit que les articles dont on sait qu'ils sont libres. Un article « inconnu » d'un média mixte ne lui est pas envoyé. Les autres lecteurs le reçoivent, sans étiquette « Abonnés ».
2. **Statut déclaré par l'élément.** Le flux peut le dire pour chaque article : balise `accessPermission` des flux faits pour les applications (Politis : `free` ou `editorSubscribers`), ou message d'accès réservé qui termine le résumé (« Article réservé aux abonnés, connectez-vous »), retiré de l'extrait mais retenu comme statut. Le 28 décembre 2026, la formule « Cet article est payant. Pour le lire… » (Le Tangue) s'y ajoute, dans le résumé ou à la fin du texte, même suivie de quelques phrases du site ; un résumé coupé juste après « Cet article est… » perd ce morceau. Le mot « payant » dans une phrase ne compte pas.
3. **Statut déclaré par le flux.** L'équipe peut donner un statut par défaut à un flux d'un média mixte (`feeds.default_paywalled`) : « réservé » pour le flux des articles payants, « libre » pour un flux de brèves ou de podcasts libres. Il vaut pour les articles qui arrivent ou réapparaissent ensuite dans ce flux, sur le modèle du genre d'un flux de rubrique (ADR 029). Ce qu'un élément déclare passe avant ce que déclare son flux ; un statut déjà posé ne change pas.
4. **Mention dans l'extrait.** Une formule entière d'accès réservé dans l'extrait (« disponible pour les abonné·es », liste `payant_extrait` du dictionnaire) donne « payant ». Jamais le mot « abonnés » seul.
5. **Ordre de lecture** pour un média mixte : catégorie d'accès réservé, puis catégorie d'accès libre, puis statut déclaré (élément, sinon flux), puis mention dans l'extrait ; sinon « inconnu ».

La lecture de la page de l'article n'est pas retenue pour l'instant : elle pourra compléter cette règle plus tard, par une nouvelle décision.

## Conséquences

- Les lecteurs « sans payant » perdent les articles libres des médias mixtes tant que rien ne les désigne. L'équipe règle les flux concernés (MCP `update-feed paywalled`, administration du suivi) ; « La règle » le dit.
- Un média dont le statut payant n'est pas rempli donne aussi « inconnu » : ses articles ne vont pas aux lecteurs « sans payant ». Tous les médias suivis ont un statut.
- Nouvelles colonnes `feeds.default_paywalled` et `articles.declared_paywalled` (« yes », « no » ou vide). Aucune donnée personnelle.
