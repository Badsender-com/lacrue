# 052 · Articles réservés de Substack : lus dans la fin du texte

Statut : accepté (28 décembre 2026). Complète l'ADR 042.

## Contexte

Le flux d'un média Substack ne marque pas ses articles réservés : ni balise, ni catégorie. Pour un média mixte (Rue Haute), tous les articles restaient « inconnus » et aucun, même libre, n'allait aux lecteurs qui ne veulent pas d'articles réservés aux abonnés (ADR 042).

Le flux donne pourtant un signe : le texte des articles réservés est coupé et finit par un lien « Read more » vers l'article ; celui des articles libres est entier. Le 28 décembre 2026, le signe a été comparé au statut réel de 87 articles de huit publications Substack : les 30 articles réservés portaient le lien final, aucun des 57 libres ne le portait. Cinq articles libres contenaient « Read more » ailleurs dans leur texte : seul le lien final compte.

## Décision

Pour un flux dont le logiciel déclaré (`<generator>`) est Substack, `SubstackAccess` donne le statut déclaré par l'élément :

- le texte finit par un lien « Read more » vers l'article lui-même : réservé ;
- il a un texte sans ce lien final : libre (un bouton « Partager » en fin de texte ne compte pas) ;
- il n'a pas de texte, il est illisible, ou son lien final ressemble au signe sans l'être (autre page, autre libellé) : rien n'est déclaré.

Un message d'accès réservé en fin de résumé (« Article réservé aux abonnés ») l'emporte sur « libre », d'où qu'il vienne.

La balise `accessPermission`, si elle existe, passe avant. L'ordre de lecture de l'ADR 042 ne change pas : ce statut ne sert que pour un média mixte, et passe avant celui du flux. Le texte n'est lu qu'à la collecte ; il n'est pas gardé.

## Conséquences

- Les articles réservés aux inscrits gratuits (« only_subscribers ») sont coupés de la même façon : ils comptent comme réservés.
- Un article déjà collecté sans statut déclaré le reçoit à la lecture suivante de son flux, s'il y figure encore.
- Si Substack change la fin de ses textes coupés, des articles réservés passeraient pour libres : le signe est à revérifier si un lecteur le signale.
