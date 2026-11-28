# 018 · Reconfirmation tous les 60 jours

Statut : décidé (25 novembre 2026), pour T36. Réutilise la page à bouton de l'ADR 007.

## Contexte

La lettre ne mesure pas son ouverture (pas de pixel). Elle ne peut donc pas savoir si une adresse est encore lue, ni retirer d'elle-même les abonnés qui ne lisent plus : c'est pourtant ce qui protège la réputation d'envoi et respecte la limitation de la conservation. Le 24 novembre 2026, l'équipe a fixé le principe : un bandeau « Vous lisez toujours ? » 60 jours après la dernière confirmation, une pause sans clic 30 jours plus tard avec un dernier message, et l'effacement de l'adresse 6 mois après le début de la pause si rien ne bouge.

Restaient à trancher : d'où part le délai de 30 jours, ce qui compte comme réponse, et ce qui se passe pendant une pause volontaire.

## Décision

1. **Calendrier pur** (`App\Domain\Subscriptions\ReconfirmationCalendar`), sans base ni horloge. Les délais se comptent en **jours du calendrier de l'instance** (heure de Paris) : le jour de la dernière confirmation est le jour 0, le bandeau s'affiche à partir de minuit le jour 60, quelle que soit l'heure de la confirmation. Un changement d'heure ne décale rien. Délais dans `config/lacrue.php` (`reconfirm`).
2. **Le délai de pause part de la première lettre qui a vraiment porté le bandeau** (`subscribers.reconfirmation_asked_at`), pas du jour 60 théorique. Un abonné hebdomadaire, en pause volontaire ou dont les lettres sont vides ne peut donc pas être mis en pause sans avoir vu la question pendant 30 jours. Cette date dit ce que l'instance a envoyé, jamais ce que le lecteur a fait. Une lettre vide (non envoyée) ne pose pas la question.
3. **Pause pour non-réponse distincte de la pause volontaire** : colonne `reconfirmation_paused_at`, à côté de `paused_until`. Elle arrête les envois (`receivingEditions`, revérifiée au moment de l'envoi) et c'est d'elle que part l'effacement.
4. **Pendant une pause volontaire, le calendrier ne court pas** : aucune lettre ne part, donc aucune question n'est posée, et la commande quotidienne ne met jamais en pause un abonné en pause volontaire. Choisir une pause est d'ailleurs un clic déclaré qui vaut reconfirmation. Au retour, si 60 jours sont passés, le bandeau apparaît dans la première lettre et les 30 jours partent de là. C'est la règle la plus simple qui ne surprend personne.
5. **Ce qui vaut réponse** : seul un clic déclaré de l'abonné, sur un bouton (POST). Le bouton « Oui, je lis toujours » de la page ouverte par le bandeau ; le bouton « Reprendre mes lettres » de la page ouverte par le dernier message (il reprend et reconfirme) ; toute action enregistrée par un bouton du centre de préférences (réglages, choix d'un média, pause, reprise), puisqu'elle prouve autant que le bandeau que l'adresse est lue. Ce point, qui élargit la décision du 24 novembre 2026, a été validé par l'équipe le 25 novembre 2026. Jamais l'ouverture d'une lettre, la visite d'un lien ou un clic sur un article. Une inscription en attente ne se reconfirme pas : elle se confirme (ADR 007).
6. **Une page à bouton, un lien signé** (`/je-lis-toujours/{abonné}`), sans date limite comme le lien de désinscription, lié à la clé de l'abonné : après un effacement ou une nouvelle inscription, l'ancien lien répond 410. Signature invalide : 403. Sans session ni cookie (ADR 009). Le même lien sert au bandeau et au dernier message ; la page s'adapte (« Je lis toujours » ou « Reprendre mes lettres »).
7. **Commande quotidienne** `lacrue:reconfirmations` (5 h, heure de Paris, avant les premiers envois, `onOneServer`) : pause et dernier message (par la file, qui ne contient que le numéro de l'abonné), puis effacement. Toutes les comparaisons sont « à partir de » : une passe manquée est rattrapée. Chaque changement est revérifié sous verrou : relancée, la commande ne fait rien deux fois ; le dernier message ne part qu'au passage en pause, et pas si l'abonné a repris entre-temps.
8. **Le bandeau ne touche pas à la sélection** : même réglages, même édition, mêmes liens d'articles. Il n'apparaît ni dans la lettre de bienvenue ni dans une lettre de test (`lacrue:preview`). Les en-têtes des lettres ne changent pas ; le dernier message a ses propres étiquettes (`x-campaign-id: reconfirmation`).
9. **Compteurs par jour** dans `signup_stats`, sans rien d'individuel : réponses, mises en pause, adresses effacées, affichés dans `/admin/inscriptions`.

## Conséquences

- Deux colonnes sur `subscribers` (`reconfirmation_asked_at`, `reconfirmation_paused_at`) et trois compteurs sur `signup_stats` (migration `2026_11_25_000022`). `last_reconfirmed_at` existait déjà.
- Le registre vie privée (`docs/vie-privee.md`) et « La règle » affichent les délais lus dans la configuration.
- Un abonné mis en pause dont le dernier message échoue (trois essais) reste en pause et sera effacé au terme : le message n'est pas renvoyé, pour ne jamais écrire deux fois à une adresse qui ne répond pas.
- Une nouvelle inscription d'une adresse en pause faute de réponse ne la reprend pas (le formulaire ne prouve pas que la demande vient de la personne) : la reprise passe par le lien du dernier message ou le centre de préférences.
