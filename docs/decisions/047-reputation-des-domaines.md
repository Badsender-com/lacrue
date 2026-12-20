# 047 · Réputation des domaines vers lesquels renvoient les lettres

Statut : décidé (20 décembre 2026, T37).

## Contexte

Une lettre renvoie vers des centaines de domaines : articles, sites, infolettres et flux des médias. Qu'un seul soit inscrit sur une liste de domaines de spam, et les messageries peuvent classer toute la lettre en indésirable, ou l'abonné cliquer vers un site piraté qui sert de l'hameçonnage. Une telle inscription vient le plus souvent d'un piratage du site du média, rarement du média lui-même.

La tâche demandait des listes interrogées par DNS, sans service payant ni clé. Essai du 20 décembre 2026 depuis Clever Cloud (résolveur interne `10.2.0.1`, puis `1.1.1.1` en secours) :

- **Spamhaus DBL** (`dbl.spamhaus.org`) : le domaine de test `dbltest.com` répond `127.0.1.2`. Spamhaus refuse les résolveurs publics (réponse `127.255.255.254`) : le résolveur interne de Clever Cloud passe, `1.1.1.1` ne passerait pas.
- **SURBL** (`multi.surbl.org`) : le point de test permanent répond `127.0.0.254`.
- **URIBL** (`multi.uribl.com`) : `test.uribl.com` répond `127.0.0.14`.
- NordSpam (`dbl.nordspam.com`) ne répond pas : écarté.

## Décision

- **Trois listes par défaut** (`LACRUE_REPUTATION_LISTS=spamhaus-dbl,surbl,uribl`), réglables par instance ; vide : aucune vérification. Les réponses de refus (Spamhaus `127.255.255.x` et `127.0.1.255`, SURBL et URIBL `127.0.0.1`) et toute réponse hors de `127.0.0.0/8` valent « on ne sait pas », jamais « inscrit ». La liste grise d'URIBL (bit 4 : expéditeurs en masse, pas du spam) ne compte pas : elle attraperait des infolettres de médias.
- **Vérification à l'avance** : `lacrue:check-domains`, toutes les heures, relève les domaines des articles collectés depuis 10 jours, des sites, des infolettres et des flux actifs des médias non écartés, et interroge pour chacun l'hôte (sans `www.`), son parent et le domaine à deux niveaux. Résultat gardé dans `domain_checks` 6 heures (`LACRUE_REPUTATION_TTL_HOURS`) ; 300 domaines et 4 minutes au plus par passe. Domaine vers lequel plus rien ne renvoie depuis 30 jours : oublié.
- **La composition ne fait aucune requête DNS** : elle lit la table. Un article dont le domaine est inscrit n'entre pas dans la sélection (comme un article retiré : même réglages, même édition) ; un média dont l'infolettre est sur un domaine inscrit n'est pas proposé à la découverte ; dans la lettre, ni l'infolettre ni le flux d'un domaine inscrit ne sont proposés.
- **Panne d'une liste** : la lettre part. Un domaine jamais vérifié n'est pas retenu ; un domaine inscrit le reste tant que la liste qui l'inscrivait n'a pas répondu. Réessai après une heure, une ligne dans les journaux.
- **Signalement** : un email à chaque compte d'administration quand un domaine entre sur une liste ou en sort (un seul par passe, texte seul, sans pixel : domaine, listes, nom et site du média, lien vers sa fiche dans l'administration, pages où le média peut demander sa sortie) ; ligne `warning` dans les journaux à l'inscription (et `info` à la sortie) ; encadré en tête de « État des flux » et de la fiche du média dans l'administration ; champ `listed_domains` de `get-media` (MCP). Un domaine qui reste inscrit ne redonne pas d'email. Rien sur la fiche publique : l'inscription vient le plus souvent d'un piratage, l'équipe prévient le média.

## Conséquences

- Ce que voient les listes : seulement des noms de domaines de médias, par le résolveur DNS de l'hébergeur ; aucune donnée sur les personnes inscrites. Le registre vie privée note l'alerte envoyée aux comptes d'administration (fiche 6).
- Conditions d'usage : les trois listes sont gratuites sous conditions (faible volume ; Spamhaus réserve l'accès gratuit à un usage non commercial, au-delà il faut un abonnement Data Query Service). L'instance La Crue est non commerciale (confirmé par l'équipe le 20 décembre 2026) et compte quelques milliers de requêtes toutes les 6 heures : elle garde les trois listes. Chaque autre instance vérifie ces conditions pour elle-même, et peut retirer une liste par `LACRUE_REPUTATION_LISTS`.
- Une instance dont le résolveur est public (`1.1.1.1`, `8.8.8.8`) n'aura pas de réponse de Spamhaus : la vérification continue avec les autres listes, et les journaux le disent.
- Les images ne sont pas vérifiées : depuis l'ADR 019, la lettre ne contient que des images servies par l'instance.
