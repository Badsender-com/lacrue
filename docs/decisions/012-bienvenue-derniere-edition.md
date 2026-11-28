# 012 · La lettre de bienvenue reprend la dernière édition

Statut : décidé (22 novembre 2026), révisé le même jour après revue. Complète l'ADR 007.

## Contexte

La lettre de bienvenue (ADR 007) était composée à l'instant de l'inscription, sans rien enregistrer dans les articles parus (`article_exposures`). La première lettre planifiée après la confirmation puisait donc dans les mêmes articles frais, avec les mêmes poids : inscrit à 6 h 50 pour une lettre à 7 h, un lecteur recevait deux fois une bonne partie des mêmes articles.

Retirer de sa lettre les articles « déjà vus par ce lecteur » est exclu : la sélection dépendrait du lecteur, ce que la règle interdit (mêmes réglages, même édition, même sélection).

## Décision

1. La lettre de bienvenue reprend **l'édition du dernier créneau d'envoi** des réglages choisis (`NextSend::before`, `WelcomeEdition`). Les articles collectés depuis ce créneau attendent la lettre suivante. Si cette édition est vide (instance neuve, réglages très étroits, aucun créneau passé), la lettre est composée à l'instant.
2. **Rien n'est enregistré à l'envoi.** Une inscription jamais confirmée, ou faite par un robot, ne doit pas peser sur la sélection des abonnés.
3. **À la confirmation**, l'édition de ce créneau est recomposée et ses articles sont enregistrés comme parus pour ce créneau et ce rythme (`article_exposures`). La lettre suivante fait passer les articles nouveaux devant (ADR 008) : elle ne reprend ceux de la bienvenue que s'il n'y en a pas assez.
4. La **rotation des médias** (`media_exposures`) n'est jamais alimentée par la bienvenue : elle ne reflète que les éditions planifiées réellement envoyées.

## Conséquences

- La sélection reste indépendante du lecteur : la bienvenue est une édition partagée, et ce qui est enregistré ne dépend que des réglages, du créneau et du fait qu'un abonné confirmé existe, comme pour les éditions planifiées.
- L'édition est recomposée à partir de la base au moment de la confirmation : si, entre-temps, un flux nouveau a été lu (articles antidatés à leur date de publication), un média reclassé ou écarté, elle peut différer un peu de la lettre reçue, et de ce qu'a reçu un abonné à ce créneau. Les articles enregistrés en trop ne sont que repoussés derrière les nouveaux, jamais retirés.
- Si le lecteur change ses réglages avant de confirmer, ce sont les réglages du moment de la confirmation qui servent.
- Pour l'hebdomadaire, la bienvenue est la lettre de la semaine passée ; ses articles peuvent dater de plus d'une semaine.
- La page « La règle » l'explique (dernier point de « Comment une lettre est composée »).
