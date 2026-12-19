# 040 · Auteurs des articles et dépêches d'agence

Statut : décidé (12 décembre 2026).

## Contexte

Certains médias repris publient dans leur flux des dépêches d'agence (AFP surtout) à côté de leur propre travail. La revue de Guyaweb en a trouvé 2 sur 15 articles, signées « Agence France Presse (AFP) » dans `dc:creator`. Altermidi en publie aussi, signées « Redaction », mais qui commencent par une ligne de dépêche (« Madrid (AFP) – »). Ces dépêches entraient dans les lettres comme des articles du média, et recevaient sa région (de l'actualité nationale rangée en Guyane).

La collecte ne lisait pas l'auteur déclaré par les flux : c'est pourtant le seul indice fiable d'une dépêche. Le texte n'en donne presque pas : sur les 14 586 articles de production, les mentions de l'AFP dans les extraits sont surtout des crédits photo (« Thomas Samson / AFP ») ou des articles sur l'AFP elle-même.

## Décision

1. **La collecte lit l'auteur.** `FeedParser` prend les noms des balises `dc:creator`, `author` (RSS et Atom) et `itunes:author`, séparés par des virgules, 255 caractères au plus, dans `articles.author`. Jamais d'adresse email : en RSS, `author` contient souvent « adresse (Nom) », dont on ne garde que le nom ; une adresse seule n'est pas gardée. Un article déjà collecté sans auteur le reçoit à la lecture suivante du flux, tant qu'il y figure. Au-delà des dépêches, l'auteur sert à voir ce que les flux déclarent (rédaction, signatures, invités), et à repérer d'autres usages.
2. **Une liste `agences` dans `data/dictionnaire.json`** : AFP, Agence France Presse, Reuters, Associated Press, AP, Belga, ATS, Keystone-ATS, ANSA, DPA, EFE. Comme `sponsorise`, elle vit dans le fichier (ADR 016 ne met en base que les mots des thèmes). Les noms se comparent **mot pour mot**, sans racine : « ap » ne doit pas attraper « Apolline ».
3. **Une dépêche est repérée au classement** (`DictionaryMatcher::isWire`, résultat `articles.is_wire`) quand :
   - un des auteurs déclarés est une agence, ou que le nom d'une agence est entre parenthèses dans l'auteur (« Agence France Presse (AFP) », « Camille Martin, AFP ») ;
   - ou que l'extrait commence par une ligne de dépêche : un lieu, l'agence entre parenthèses, puis un tiret (« Madrid (AFP) – », « Paris (AFP/Reuters) - ») ;
   - ou, depuis le 19 décembre 2026, que l'auteur est « La rédaction avec » une agence, sans autre signature (L'Humanité : 38 articles en 60 jours). Une personne nommée « avec AFP » signe son propre travail, complété par l'agence : ce n'est pas une dépêche.
4. **Une dépêche n'entre dans aucune lettre** (`InstanceRules::admits`, comme les contenus sponsorisés, ADR 027) : La Crue renvoie vers le travail propre des médias, et une dépêche se lit partout. Elle reste en base, marquée, avec ses thèmes et ses régions.

## Conséquences

- « La règle » le dit, avec la liste des agences lue dans le dictionnaire.
- Le nom des auteurs est une donnée personnelle (publiée par le média lui-même) : fiche 9 du registre de `docs/vie-privee.md`. Il n'apparaît ni dans les lettres ni sur les pages publiques ; l'équipe le voit par le serveur MCP (`media-articles`, champs `author` et `wire`).
- `lacrue:classify --all --dry-run` dit combien d'articles seraient marqués comme dépêches, avec des exemples de titres.
- Après le déploiement : `php artisan migrate`, puis `lacrue:classify --all`. Les auteurs des articles déjà collectés arrivent au fil des lectures, pour les articles encore présents dans les flux.
- Recommandation pour les médias (benchmark des flux de janvier 2027) : signer les dépêches de l'agence dans l'auteur, ou les ranger dans une catégorie « Dépêche ».

## Pour plus tard : un fil de dépêches

Le marquage permettrait un jour de regrouper les dépêches dans un fil à part (dans une application, par exemple), toujours avec un lien vers la page du média. **À confirmer avant tout usage** : les droits de reprise. Les dépêches sont sous licence de l'agence, accordée au média ; même sans jamais montrer le texte complet (titre, extrait d'environ 200 caractères, lien vers le média), il faut vérifier auprès de l'AFP et des médias concernés que les présenter comme un ensemble est permis.
