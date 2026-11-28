# 001 · Une application sur mesure, envoi par SMTP

Statut : décidé (11 novembre 2026)

## Contexte

Chaque abonné reçoit un envoi composé pour lui, à l'heure qu'il a choisie, à partir de ses thèmes, régions, formats et médias. Les gestionnaires de listes libres (listmonk, Mautic…) sont pensés pour envoyer une même campagne à une liste. Les utiliser obligerait à composer ailleurs et à passer par leur API transactionnelle, avec deux applications à installer et à synchroniser.

## Décision

Une seule application gère les abonnés, la composition et l'envoi, et passe par n'importe quel serveur SMTP.

## Conséquences

- Une seule chose à installer, ce qui sert la contrainte « serveur de base ».
- On doit écrire nous-mêmes ce qu'un gestionnaire de listes donne d'origine : désinscription en un clic, en-têtes, file d'envoi avec limite de débit, gestion des rebonds (hors POC, à prévoir).
