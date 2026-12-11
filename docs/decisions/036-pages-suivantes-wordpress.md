# 036 · Pages suivantes d'un flux WordPress trop court

Statut : décidé (11 décembre 2026).

## Contexte

Le Café pédagogique publie 11 à 13 articles chaque matin, presque tous datés entre 4 h 26 et 5 h, et son flux WordPress n'en montre que 10 (réglage par défaut). Sur cinq jours, 5 articles manquaient, toujours parmi les plus anciens de la matinée. Lire plus souvent n'y change rien : aucune lecture n'a jamais trouvé que des articles nouveaux. Des articles mis en ligne avec une date antérieure arrivent directement sous les dix premiers et n'apparaissent jamais dans le flux.

Le diagnostic ne le voyait pas : son critère « perd des articles » suppose une lecture où tout est nouveau (`fetch_pace = loss`), et le conseil propre à WordPress ne s'affichait jamais (`feeds.cms` vaut « WordPress », la clé de traduction attendait « wordpress »).

## Décision

- **Pages suivantes** : quand une lecture d'un flux WordPress trouve du nouveau et que sa première page couvre moins de 48 heures (date de son article le plus ancien), la collecte lit `?paged=2`, puis les pages suivantes tant qu'elles restent dans cette fenêtre, 3 pages de plus au maximum. Arrêt à la première erreur, page vide ou page identique à la précédente. La relève (ADR 021) ne juge que la première page.
- Seulement WordPress : la pagination du flux y est standard. Les autres outils n'ont pas d'équivalent sûr.
- **Diagnostic** : « Nombre d'articles » est aussi à améliorer quand le média a publié, au moins deux jours sur les 30 derniers, plus d'articles que son flux n'en montre (cas `busy_day`) : un seul jour exceptionnel ne suffit pas. Le conseil dit le réglage WordPress à changer.
- Le conseil propre à l'outil de publication se cherche sur le nom de l'outil en minuscules.

## Conséquences

- Une à trois requêtes de plus par lecture qui trouve du nouveau, pour les flux WordPress qui couvrent moins de deux jours. Le Café pédagogique : quelques lectures par matinée.
- Les fiches des médias concernés affichent un conseil « à améliorer » de plus ; leur score peut baisser.
- La page « La règle » le dit, avec les chiffres tirés du code (`RuleFacts`).
