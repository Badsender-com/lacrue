# 004 · SQLite par défaut

Statut : décidé

## Contexte

Une instance doit pouvoir tourner sans serveur de base de données. Les volumes sont faibles : environ 400 articles par jour, quelques milliers d'abonnés au début.

## Décision

SQLite par défaut (mode WAL), PostgreSQL ou MySQL en option par simple configuration.

## Conséquences

- Pas de requête propre à un moteur dans le code métier.
- Sauvegarde = copie d'un fichier.
- À surveiller : écritures concurrentes entre collecte, envoi et clics. Le mode WAL et des transactions courtes suffisent à cette échelle.
