# 007 · La lettre de bienvenue confirme l'inscription

Statut : décidé (21 novembre 2026). Remplace « pas de double opt-in » (docs/architecture.md, version initiale).

Complété par l'ADR 012 (contenu de la lettre de bienvenue).

## Contexte

Le concept voulait que la première lettre parte tout de suite, pour que le lecteur juge sur pièce. Sans aucune confirmation, n'importe qui peut inscrire l'adresse d'un tiers : la personne reçoit alors des lettres qu'elle n'a pas demandées, ce qui expose le domaine d'envoi aux plaintes, aux pièges à spam et aux inscriptions en masse malveillantes. Un double opt-in strict protège mieux, mais retarde la découverte de la lettre au clic sur un email de confirmation.

## Décision

**La lettre de bienvenue sert aussi de confirmation.**

1. À l'inscription, l'abonné est créé « en attente » (`pending`). Une seule lettre part tout de suite : la lettre de bienvenue, composée selon ses choix, avec en tête un bloc de confirmation : un bouton principal « Confirmer mon inscription » et un lien secondaire « Je n'ai rien demandé : me désinscrire ».
2. **Aucune autre lettre ne part tant que l'inscription n'est pas confirmée** : ni les envois planifiés, ni le mot de La Crue, ni rappel. Une personne inscrite à son insu ne reçoit donc qu'un seul email.
3. La confirmation se fait **par un clic sur un bouton d'une page du site** (requête POST), jamais à l'ouverture de l'email ni à la simple visite du lien : les robots de sécurité des messageries ouvrent les liens des emails. Le lien de la lettre mène à cette page, signée et propre à l'abonné. Aucun pixel ne mesure quoi que ce soit.
4. **La désinscription depuis le bloc de confirmation** suit la même règle (page, puis bouton) et supprime aussitôt l'abonné et ses préférences. Elle est comptée à part : **« désinscriptions depuis la lettre de bienvenue »**, un nombre par jour, sans rien d'individuel. C'est le signal d'une utilisation abusive du formulaire (adresses de tiers inscrites en masse) ; un pic doit alerter l'équipe.
5. **Sans confirmation sous 7 jours** (réglable), l'abonné et ses préférences sont supprimés. Rien n'est gardé, pas même l'adresse.
6. Une nouvelle inscription d'une adresse « en attente » ne renvoie pas une deuxième lettre de bienvenue avant 24 heures (limite contre l'envoi répété vers un tiers).
7. Le centre de préférences reste accessible à un abonné en attente (pour corriger ses choix ou se désinscrire) ; confirmer est proposé en tête de page.

## Conséquences

- Nouveau statut d'abonné `pending` et colonne `confirmed_at` ; la reconfirmation tous les 60 jours (v1) réutilisera le même mécanisme de page à bouton.
- La lettre de bienvenue a son propre gabarit (encadré de confirmation en tête), en plus de l'introduction de bienvenue.
- Trois mesures globales par jour, sans rien rattacher à une personne ni à un comportement de lecture : inscriptions confirmées, inscriptions expirées sans confirmation, désinscriptions depuis la lettre de bienvenue. Les deux dernières, rapportées aux inscriptions du jour, signalent un formulaire utilisé contre des tiers.
- Envois planifiés, mot de La Crue et comptage des abonnés ne concernent que les abonnés confirmés.
