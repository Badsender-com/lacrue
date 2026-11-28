# 002 · PHP et Laravel

Statut : décidé (Laravel 13 retenu à l'initialisation, 21 novembre 2026)

## Contexte

PHP a été choisi parce qu'il s'héberge partout, y compris sur un mutualisé, et qu'il est très répandu chez les petites structures qui pourraient monter leur propre instance.

## Décision proposée

Laravel, dans sa dernière version stable, avec PHP 8.3 minimum.

Ce qu'il apporte sans rien ajouter : migrations, planificateur (une ligne de cron), files d'attente sur la base de données, envoi d'emails (Symfony Mailer), gabarits Blade, URL signées, limitation de débit, tests.

## Alternatives écartées

- **Symfony** : aussi solide, mais plus de configuration pour le même résultat sur un projet de cette taille.
- **Micro-framework (Slim) + bibliothèques** : plus léger, mais il faudrait assembler et maintenir soi-même files, planificateur et migrations.

## Conséquences

- Les contributeurs trouvent une structure qu'ils connaissent.
- Le cœur métier reste dans `app/Domain`, en PHP simple, pour ne pas dépendre du cadre plus que nécessaire.
