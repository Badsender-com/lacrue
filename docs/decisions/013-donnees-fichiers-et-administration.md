# 013 · Qui fait foi : les fichiers de `data/` ou l'administration

Statut : décidé (22 novembre 2026). Remplacé en partie par l’ADR 014 (la base fait foi pour les médias et leurs flux).

## Contexte

Les fichiers de `data/` (relevé des médias, dictionnaire, lieux) sont la source de vérité initiale (CLAUDE.md). Depuis la mise en production, l'équipe règle aussi des médias dans l'administration : thèmes par défaut, région, statut payant, adresse de l'infolettre, compte Mastodon, suivi, notes. Relancer `lacrue:import-medias` sur la base de production ne doit pas défaire ce travail, ni laisser croire qu'une correction du fichier a été appliquée quand elle ne l'a pas été.

## Décision

Chaque champ d'un média a un propriétaire.

| Champ | Fait foi | À l'import |
|---|---|---|
| nom, site, pays, réseau, « a une infolettre » | le fichier | remplacé par la valeur du fichier |
| flux : adresse, format, CMS, état d'audit, actif | le fichier | remplacé (un flux par média, retrouvé par son adresse ou parce que c'est le seul) |
| région, adresse de l'infolettre, compte Mastodon, statut payant | l'administration | rempli seulement s'il est vide ; un désaccord avec le fichier est affiché, la valeur de l'administration est gardée |
| thèmes par défaut | l'administration | posés seulement si le média n'en a aucun |
| suivi (statut, raison d'écartement), description, note de l'équipe, date de contact | l'administration | jamais touchés |
| état de collecte des flux (intervalle, erreurs, dates) | la collecte | jamais touché |

Pour changer en production un champ que l'administration possède, on passe par l'administration (ou par une commande dédiée, voir `docs/operations-de-masse.md`), pas par le fichier.

Toute opération de masse sur la base de production suit `docs/operations-de-masse.md` : commande versionnée, essai à blanc (`--dry-run`), répétition sur une copie, sauvegarde, puis exécution.

## Conséquences

- `MediaImporter` applique ce tableau ; `lacrue:import-medias --dry-run` montre l'effet sans rien enregistrer.
- Une correction du relevé sur un champ de l'administration n'est pas appliquée en silence : l'avertissement de l'import la signale, à reporter à la main si elle est juste. Faute de savoir qui a rempli un champ, une valeur posée par un import précédent est traitée comme une valeur de l'administration.
- Un champ que l'équipe vide volontairement dans l'administration (une adresse d'infolettre fausse, par exemple) est rempli de nouveau par l'import suivant si le fichier en a une : corriger aussi le fichier.
- Le dictionnaire et les lieux restent lus depuis les fichiers : les correspondances de catégories validées dans l'administration vivent en base et ne sont pas touchées par un changement des fichiers.
