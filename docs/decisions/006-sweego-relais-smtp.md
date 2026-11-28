# 006 · Envoi par Sweego, en relais SMTP

Statut : décidé (21 novembre 2026)

## Contexte

L'instance La Crue envoie ses lettres par [Sweego](https://www.sweego.io), service d'envoi français. Sweego propose une API et un relais SMTP. L'ADR 001 veut que le logiciel passe par n'importe quel SMTP. Le concept interdit tout pixel d'ouverture et tout identifiant d'abonné dans les liens.

Documentation lue le 21 novembre 2026 : envoi SMTP (`learn.sweego.io/docs/sending/how_to_send_email_by_smtp`), suivi (`/docs/tracking/email_tracking`), en-têtes (`/docs/emails/headers/*`).

## Décision

- **Relais SMTP**, pas l'API : le mailer SMTP de Laravel suffit, aucun paquet propre à Sweego, et une autre instance peut prendre un autre SMTP sans toucher au code.
- Connexion **STARTTLS sur le port 587** (ou 2525). Hôte et identifiants : ceux de l'accès SMTP créé dans Sweego, en variables d'environnement.
- **Sous-domaine d'envoi dédié**, obligatoire chez Sweego et déjà prévu : il doit être vérifié dans Sweego (SPF, DKIM et domaine de rebond) avant le premier envoi.
- **Suivi Sweego désactivé.** Le suivi des ouvertures et des clics se règle par domaine dans Sweego et n'est pas actif par défaut : il ne faut jamais l'activer (il réécrit les liens par `t.<domaine>` et injecte un pixel). En plus, chaque message porte `x-swg-dis-t-o: yes`, qui coupe le pixel message par message. Il n'existe pas d'en-tête équivalent pour les clics : la protection repose sur le réglage du domaine, à vérifier au déploiement.
- **Nos propres en-têtes de désinscription** : `List-Unsubscribe` (URL signée et mailto) et `List-Unsubscribe-Post: List-Unsubscribe=One-Click`. Sweego les laisse tels quels. Son en-tête automatique (mailto seul, sans un clic) n'est pas utilisé, et les désinscriptions sont enregistrées par l'application, pas par Sweego.
- **`Expires`** posé par l'application, transmis tel quel par Sweego.
- En-têtes de classement Sweego autorisés s'ils ne portent rien qui identifie l'abonné : `x-campaign-type: newsletter`, `x-campaign-tags` et `x-campaign-id` au type de lettre (`edition` ou `bienvenue`) ; Sweego reprend `x-campaign-id` dans le premier champ du `Feedback-ID`, que lit la boucle de plainte de Gmail (ajout du 24 novembre 2026). Jamais d'identifiant d'abonné ni d'édition dans `x-campaign-id` ou les en-têtes `X-`.
- En développement : Mailpit. Pour un test réel sans destinataire, l'en-tête `x-swg-dry-run: yes` peut servir.

## Conséquences

- Rien de propre à Sweego dans le code, sauf des en-têtes facultatifs ajoutés par configuration (`config/lacrue.php`), ignorés par un autre SMTP.
- Les rebonds et les plaintes viennent des webhooks Sweego (T35, 24 novembre 2026) : route `/webhooks/sweego`, signature HMAC-SHA256 vérifiée avant toute lecture (secret `SWEEGO_WEBHOOK_SECRET`, route absente sans lui), horodatage de moins de 5 minutes, un événement traité une seule fois. Adresse morte ou plainte : effacement ; refus passagers sur 5 jours différents en 30 jours : effacement ; refus dû à l'expéditeur (codes x.7.x, blocage) : rien. C'est la seule partie propre à Sweego : un autre relais demandera son propre contrôleur.
- Point de contrôle à T26 : envoyer un message réel et vérifier qu'aucun lien n'est réécrit et qu'aucun pixel n'est injecté.
