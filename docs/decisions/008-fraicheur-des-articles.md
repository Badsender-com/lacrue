# 008 · Fraîcheur des articles

Statut : décidé (21 novembre 2026). Remplace « les articles publiés depuis le dernier envoi » (concept, architecture).

## Contexte

Le premier envoi de test contenait des articles de septembre. À la première lecture d'un flux, tous ses articles étaient « vus pour la première fois » le jour même, et la composition prenait les articles de la période par date de collecte : 2 289 des 3 144 articles collectés le premier jour avaient plus de 7 jours. Le même problème reviendrait avec chaque nouveau média ou chaque flux qui republie ses archives. À l'inverse, un média qui publie peu (23 médias publient 4 articles ou moins par mois) ne doit pas disparaître parce que son article est sorti l'avant-veille.

## Décision

1. **Première lecture d'un flux** : chaque article prend sa date de publication comme date de collecte, si elle est plausible (présente, passée, pas partagée par 3 articles ou plus, signe d'un import en lot). Les archives d'un flux qu'on découvre n'entrent pas dans les envois.
2. **Date effective** d'un article : sa date de publication, sauf si elle est absente ou postérieure de plus d'une heure à sa collecte (date dans le futur) ; alors sa date de collecte.
3. **Fenêtre de fraîcheur** selon le rythme du lecteur : 3 jours (quotidien et biquotidien), 10 jours (hebdomadaire). Un article est candidat tant que sa date effective est dans la fenêtre, et peut donc paraître dans plusieurs éditions successives : un média qui publie peu garde sa chance.
4. **Tirage pondéré** : dans un média, l'article est tiré au sort avec un poids qui diminue de moitié toutes les 24 heures ; le plus récent a plus de chances, les autres en gardent.
5. **Pas de répétition, sans regarder le lecteur** : un article déjà paru dans une rubrique, pour un rythme, lors d'une édition antérieure passe derrière les autres (table `article_exposures`) ; un média qui n'a plus que des articles déjà parus passe derrière ceux qui ont du neuf. Ce suivi est global, comme celui des médias : deux lecteurs aux mêmes réglages et à la même édition ont toujours la même sélection.

Les quatre nombres (fenêtres, demi-vie) sont réglables dans `config/lacrue.php` et seront affichés sur la page « La règle » (T32). Ce sont des points de départ, à ajuster pendant le test (T27).

## Conséquences

- La période d'une édition (`editions.period_start`) devient le début de sa fenêtre de fraîcheur.
- L'envoi (T22) enregistre les articles parus (`ArticleExposures::record`), comme il enregistre les médias exposés.
- `lacrue:fix-first-seen` a redaté une fois les articles collectés avant cette règle (3 062 articles).
- Sur les articles réels, l'article le plus ancien d'une édition quotidienne a 54 heures (au lieu de 3 mois), et l'édition réunit 19 médias au lieu de 11.
