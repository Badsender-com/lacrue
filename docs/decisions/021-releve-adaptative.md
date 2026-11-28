# 021 · Relève adaptative : paliers, palier cible sur 7 jours, hystérésis

Statut : décidé (25 novembre 2026), T40.

## Contexte

Jusqu'ici (T07), l'intervalle de lecture d'un flux valait la moitié de l'écart entre son plus ancien et son plus récent article, entre 15 minutes et 6 heures, divisé par deux quand aucun article lu n'était déjà connu. Cette règle suivait la dernière lecture seule : un flux qui publie dix articles d'un coup une fois par semaine était lu toutes les 15 minutes, un flux qui ralentit la nuit pouvait sauter d'un extrême à l'autre, et la valeur exacte (par exemple 47 minutes) ne se laissait pas expliquer simplement sur « La règle ». T40 demande un intervalle ajusté au rythme observé, dans des bornes de la configuration, sans perdre d'articles sur un flux rapide.

## Décision

- **Paliers** : 15 min, 30 min, 1 h, 2 h, 4 h, 6 h, 12 h et 24 h (`fetch.interval.steps`), dont seuls servent ceux compris entre la borne basse (15 min par défaut, jamais sous 5 min, `FetchPolicy::FLOOR_MINUTES`) et la borne haute (12 h par défaut). Les bornes sont toujours des paliers. Une configuration incohérente est remise en ordre par `FetchPolicy`, jamais au détriment du serveur du média.
- **Palier cible** : sur l'historique (7 jours, `history_days`), le plus long palier pendant lequel il n'a jamais paru plus de la moitié des articles que le flux affiche. Entre deux lectures, le flux garde donc au moins la moitié d'articles déjà vus. Le moment de parution d'un article est sa date de publication, ou son heure de collecte si la date manque ou tombe plus d'une heure après (dates dans le futur vues à l'audit). Une rafale (articles parus dans la durée du plus petit palier) relève le plafond : la lire plus souvent ne la verrait pas mieux, et sans cette règle une lettre hebdomadaire publiée d'un coup serait lue toutes les 15 minutes.
- **Hystérésis** :
  - perte possible (lecture complète dont aucun article n'était déjà connu) : droit au palier cible, et au moins un palier plus bas ;
  - palier cible plus court, ou plus de la moitié du flux renouvelée depuis la lecture précédente : un palier plus bas par lecture ;
  - première lecture d'un flux : droit au palier cible s'il est plus court que l'intervalle de départ (6 h, `initial_minutes`), qui n'a rien d'observé ;
  - palier cible plus long : un palier plus haut seulement après 3 lectures de suite qui le permettent (`slower_after_reads`, compteur `feeds.slower_reads`).
  Accélérer tout de suite et ralentir lentement : un flux qui hésite entre deux paliers reste sur le plus court, sans changer à chaque lecture.
- **Calcul pur** : `FetchInterval::decide(FetchHistory)` rend un `FetchDecision` (intervalle, état `FetchPace`, compteur). Aucune base ni configuration dans la classe ; `FeedCollector` lui passe les moments des articles du flux collectés sur l'historique, la taille du flux (lecture complète, ou `feeds.observation` après un 304) et les nouveaux et déjà connus de la lecture.
- **Erreurs** : la logique de reprise ne change pas (attente doublée à chaque échec, jusqu'à 6 h, `error_max_minutes`), sauf qu'elle ne relit jamais plus souvent que l'intervalle normal d'un flux lent. L'intervalle normal et le compteur d'hystérésis ne bougent pas pendant les erreurs. L'en-tête `Retry-After` d'une réponse en erreur (429, 503 ; en secondes ou en date HTTP) est respecté jusqu'à 24 h (`retry_after_max_minutes`).
- **`ttl` et `sy:updatePeriod`** des flux ne sont pas lus : le code ne les lisait pas, et le rythme observé dit mieux ce que publie le média que ce qu'il déclare. Suite possible si un média le demande.
- **Déploiement** : la migration `2026_11_25_000025` ajoute `feeds.fetch_pace` et `feeds.slower_reads`, ramène l'intervalle de chaque flux au palier le plus proche (le plus court en cas d'égalité) et garde sa prochaine lecture : aucun changement brutal.
- **Visible** : intervalle et état dans `/admin/flux` et l'outil MCP `feed-health` ; bornes, paliers, historique, nombre de lectures pour espacer et plafonds de reprise sur « La règle », lus dans la configuration (`RuleFacts`).

## Conséquences

- Les flux lents sont lus jusqu'à toutes les 12 h (6 h avant) : un article d'un média qui publie peu peut entrer dans les lettres jusqu'à 12 h après sa parution, sans effet sur la fenêtre de fraîcheur (3 jours au moins, ADR 008).
- Un flux rapide reste lu souvent la nuit, même quand il ne publie pas : le palier cible regarde les 7 derniers jours, pas l'heure. C'est le prix de « aucun article perdu » ; les réponses 304 rendent ces lectures légères. Semaine simulée (flux de 15 articles, une quarantaine par jour, une rafale de 6 chaque matin) : 470 lectures, aucun article perdu.
- Un flux qui n'affiche qu'un seul article est vu en perte à chaque nouvel article (on ne peut pas savoir s'il en a manqué un autre) : il se rapproche, puis s'espace de nouveau d'un palier toutes les 3 lectures calmes.
- L'historique compte les articles par flux (`articles.feed_id`) : un article déjà collecté par un autre flux du même média ne compte pas pour le second. Sans effet tant que les médias ont un flux principal.
- Aucune donnée personnelle : rien ne change au registre vie privée.
