# 003 · Pas d'IA dans le logiciel

Statut : décidé

## Contexte

L'audit des flux montre que les catégories des médias ne rangent qu'un article sur deux. Un modèle de langage classerait mieux, mais il ajouterait une dépendance (service payant ou modèle lourd), un coût énergétique et une part d'arbitraire difficile à expliquer aux lecteurs et aux médias.

## Décision

Le logiciel classe uniquement avec des listes : thème par défaut du média, table de correspondance des catégories, dictionnaire de mots par thème (titres et adresses), dictionnaire de lieux. Aucun appel à un modèle de langage, aucun classifieur entraîné embarqué.

Une analyse IA peut être lancée de temps en temps, hors du logiciel, sur le corpus d'articles collectés, pour proposer des mots à ajouter au dictionnaire. Ses propositions sont relues par un humain avant d'entrer dans `data/dictionnaire.json`.

## Conséquences

- Le classement est prévisible, explicable (« classé Écologie parce que la catégorie “climat” du média est rattachée à Écologie ») et corrigeable à la main.
- Il faut un outil d'administration simple pour valider les correspondances proposées.

## Précision (26 novembre 2026)

La décision porte sur le fonctionnement du logiciel : la collecte, le classement et la composition des lettres n'appellent aucun modèle d'IA, et c'est toujours le cas. Elle ne couvre pas la préparation des données ni l'écriture du code, faites en partie avec un assistant d'IA (Claude, d'Anthropic) :

- les thèmes des médias, la table de correspondance des catégories, la liste de départ des mots et les réglages de certains flux ont été préparés avec l'assistant (en grande partie par le serveur MCP, ADR 015), puis validés par l'équipe ; une fois une correspondance enregistrée, plus aucune IA n'intervient pour ranger un article ;
- le code est écrit avec l'aide d'un assistant de programmation, relu et testé par l'équipe ;
- la liste des médias a été établie par l'équipe.

Les pages publiques le disent (« La règle », section « Ce que fait l'intelligence artificielle, et ce qu'elle ne fait pas » ; les mots du classement ; la fiche de chaque média).
