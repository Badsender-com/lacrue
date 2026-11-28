# 014 · La base fait foi, et chaque modification est notée

Statut : décidé (24 novembre 2026). Remplace en partie l'ADR 013.

## Contexte

Avec l'administration, puis le serveur MCP d'administration (ADR 015), l'équipe ajoute des médias, règle leurs flux, leurs thèmes, leurs régions, et corrige le dictionnaire. Garder `data/medias.csv` comme référence obligerait à reporter chaque changement dans le fichier, et un import pourrait défaire en silence ce qui a été fait en ligne. Le disque de Clever Cloud n'étant pas persistant, rien de ce qui est fait en production ne peut non plus être écrit dans `data/`.

## Décision

1. **Une fois en base, c'est la base qui fait foi** pour les médias et leurs flux. `data/medias.csv` sert à amorcer une instance : `lacrue:import-medias` crée les médias absents avec tout ce que dit le fichier. Pour un média déjà en base, il ne remplit qu'un champ vide (région, infolettre, Mastodon, statut payant, description, réseau, thèmes s'il n'en a aucun) ; il ne change ni le nom, ni le site, ni le pays, ni les flux, et signale chaque désaccord.
2. **Export** : `lacrue:export-medias [fichier]` écrit les médias de la base au même format (avec les colonnes `region`, `themes`, `format_contenu`, `autres_flux`, `description`, `raison_ecart`). Relu par l'import sur une base vide, il redonne les mêmes médias. Il n'exporte ni la note de l'équipe, ni la date de contact, ni l'état de collecte. Sert de sauvegarde lisible, d'amorce pour une autre instance, ou à remettre à jour `data/medias.csv` dans le dépôt quand on le souhaite.
3. **Un même chemin pour modifier** : l'administration et le serveur MCP passent par les mêmes services (`MediaEditor`, `MediaSettings`, `FeedEditor`), avec les mêmes règles de saisie.
4. **Journal des modifications** (`admin_changes`) : chaque changement est noté avec la date, le compte, la source (`admin`, `mcp`, `commande`), l'action, et l'avant et l'après des seuls champs modifiés. Page « Journal » de l'administration ; effacé après 365 jours (`LACRUE_ADMIN_JOURNAL_RETENTION_DAYS`). Aucune donnée d'abonné n'y entre.
5. **Essai à blanc** : `AdminOperation::run($operation, apply: false)` exécute le même code dans une transaction annulée et renvoie ce qui aurait changé. Le serveur MCP s'en sert pour chaque écriture.
6. **Plusieurs flux par média** : un média peut avoir, en plus de son flux principal, un flux de podcast ou de vidéo. Le format par défaut d'un flux étiquette les articles dont les fichiers joints ne disent pas le format. Un flux se désactive, il ne se supprime pas (ses articles partiraient avec lui).
7. **Requêtes sortantes** : toute adresse lue (collecte, test d'un flux) passe le garde-fou `OutboundUrlGuard` : http ou https, ports 80 et 443, nom d'hôte ASCII simple ou IP littérale (un nom encodé ou accentué serait décodé par cURL après la vérification), adresses publiques seulement (les adresses non publiques que publie un DNS à côté d'une adresse publique sont écartées, et la connexion est épinglée sur une adresse publique ; un hôte sans aucune adresse publique est refusé), redirections vérifiées une à une, IP épinglée à la connexion, cURL limité à http et https, et adresse réellement jointe vérifiée après coup.
8. **Export lisible par un tableur sans danger** : une valeur qui commence par `=`, `+`, `-` ou `@` est préfixée d'une apostrophe, retirée à la relecture.

## Conséquences

- L'ADR 013 reste valable pour ce qui n'est pas en base (lieux) ; le tableau « qui fait foi » est remplacé par le point 1.
- Le dictionnaire suit le même mouvement pour ses mots (ADR 016).
- Corriger le fichier ne corrige plus la production : on corrige dans l'administration ou par le serveur MCP, puis on exporte si l'on veut mettre le dépôt à jour.
- `docs/vie-privee.md` : fiche « Administration de l'instance », journal des modifications.
