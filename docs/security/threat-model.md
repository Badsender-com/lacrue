# Modèle de menaces · LaCrue

État au 28 novembre 2026, avant le passage du dépôt en public. Une page : ce qu'on protège, contre qui, où sont les points d'entrée, ce qui est fait, ce qui reste ouvert. À relire à chaque tâche qui ajoute une entrée.

## Ce qu'on protège

| Bien | Pourquoi |
|---|---|
| Adresses email des abonnés et leurs réglages | seule donnée personnelle ; une fuite trahit la promesse du produit |
| Réputation d'envoi (domaine `lacrue.media`, compte Sweego) | un formulaire détourné ou un envoi massif non sollicité nous fait bloquer |
| Confiance des lecteurs et des médias | aucun pistage, liens propres, sélection identique pour tous (`docs/concept.md`) |
| Secrets : `APP_KEY`, accès SMTP, `CLAUDE_API_KEY` ; mots de passe et seconds facteurs de l'équipe | `APP_KEY` signe les liens de confirmation et de désinscription |
| Données de l'équipe en base : thèmes, correspondances, notes de suivi | travail manuel, non recréable depuis `data/` |

## Acteurs

- **Lecteur ou visiteur** : pages publiques sans session ni cookie (`/`, `/medias`, fiches).
- **Média tiers** : contrôle le contenu de son flux RSS, donc du texte, des liens et des images qui entrent chez nous. Pas forcément malveillant, mais jamais fiable.
- **Robot** : remplit le formulaire d'inscription avec des adresses de tiers (« mail bombing »), devine le mot de passe d'administration.
- **Membre de l'équipe** : accès à `/admin` et au serveur MCP par un compte individuel avec second facteur (ADR 010).
- **Relais SMTP (Sweego)** : envoie les événements de remise (rebonds, plaintes) par webhook.
- **Contributeur externe** (dépôt public) : propose des PR, éventuellement piégées.

## Points d'entrée et parades

| Entrée | Menace | En place | Ouvert |
|---|---|---|---|
| Flux RSS (collecte) | XML piégé, HTML et scripts dans les textes, liens `javascript:`/`data:`, flux énorme | SimplePie sans téléchargement propre ; texte réduit à du brut (`strip_tags`) ; liens et images limités à http(s) ; corps limité à 10 Mo, délais, 5 redirections ; échappement Blade partout | garde-fou réseau (ADR 014) : http(s), ports 80 et 443, adresses publiques seulement, redirections vérifiées une à une, IP épinglée à la connexion |
| Pages publiques | XSS, fuite de données | pas de session ni de cookie ; contenus échappés ; aucune donnée d'abonné ; en-têtes de sécurité sur tout le site (CSP sans script tiers, HSTS, `X-Frame-Options: DENY`, `Referrer-Policy`) | |
| Administration `/admin` | mot de passe deviné, volé ou partagé | comptes individuels, second facteur obligatoire (TOTP, codes de secours), 5 essais par minute, mot de passe de 12 caractères, Fortify (ADR 010), HTTPS Clever Cloud | journal des modifications par compte (ADR 014), effacé après 365 jours |
| Serveur MCP `/mcp/admin` (ADR 015) | client OAuth malveillant, jeton volé, instructions cachées dans le contenu d'un média (injection), lecture du réseau interne | OAuth 2.1 avec PKCE (Passport), autorisation par un compte avec second facteur sur un écran en français, adresses de retour limitées à claude.ai, claude.com et au poste local, enregistrement limité à 10 par minute, jetons d'une heure (30 jours de renouvellement), retrait dans « Sécurité », 60 appels par minute ; aucun outil sur les abonnés ni les envois, aucune suppression ; écritures à blanc par défaut, notées au journal ; contenu tiers marqué comme données ; garde-fou réseau pour toute adresse lue | une personne qui valide sans lire peut enregistrer une erreur (le journal permet de la retrouver et de la défaire) |
| Inscription (T18) | inscription de tiers, envoi massif | la lettre de bienvenue confirme ; rien d'autre avant confirmation ; pas de seconde bienvenue en 24 h ; suppression après 7 jours ; compteur « je n'ai rien demandé » (ADR 007) ; formulaire sans cookie ni jeton CSRF, même réponse qu'une adresse soit inscrite ou non, IP non gardée (ADR 009) ; contre les robots (T19) : champ piège, délai minimum signé, 10 envois par minute et 50 par jour et par IP, domaines jetables, vérification MX | la liste des domaines jetables est courte, à enrichir ; un tiers peut renvoyer une lettre de bienvenue à la même adresse une fois toutes les 24 h |
| Liens des emails (confirmation, réglages, désinscription) | lien deviné, rejoué ou transmis | centre de préférences : clé aléatoire de 256 bits, changée à la désinscription, page sans cache, sans référent ni indexation, actions par POST uniquement ; confirmation et « je n'ai rien demandé » : URL signées (APP_KEY), valables jusqu'à l'effacement de l'inscription (7 jours), page puis bouton (POST), jamais d'action à la visite | désinscription en un clic des éditions : POST signé sans confirmation (RFC 8058), lien lié à la clé de l'abonné ; un lien transmis à un tiers permet de désinscrire, pas de lire les réglages ; désinscription par email : adresse personnelle avec empreinte HMAC, boîte relevée en IMAP chiffré (ADR 011) |
| Images des lettres (ADR 019) | image piégée, lecture du réseau interne, pistage par le média | copie allégée téléchargée et servie par l'instance (jamais l'adresse du média dans la lettre) ; garde-fou réseau ; image servie avec `Content-Security-Policy: default-src 'none'; sandbox` et sans référent | |
| Webhooks Sweego (T35) | faux événement qui efface des abonnés, rejeu | signature HMAC-SHA256 vérifiée avant toute lecture ; horodatage à 5 minutes près ; chaque événement traité une fois ; corps de 64 Ko au plus ; route absente sans secret ; compteurs par jour sans rien d'individuel | |
| Mesure des clics (T25) | identification d'un lecteur, gonflement des chiffres | code partagé par article et par jour, comptage par média et par jour, ni IP ni cookie ; seulement avec le consentement ; robots et préchargements écartés ; destination lue en base (pas de redirection ouverte) | les robots qui se font passer pour un navigateur sont comptés |
| Dépôt et CI | secret commité, action compromise, PR malveillante | gitleaks (pre-commit et CI), Semgrep, CodeQL (workflows), Dependabot, actions épinglées par SHA, revue Claude limitée aux branches internes | protection de branche et revue obligatoire à activer |
| Hébergement (Clever Cloud) | secret dans un journal, base perdue | secrets en variables d'environnement, `APP_DEBUG=false`, journaux sur stderr | vérifier sauvegardes et restauration de l'add-on PostgreSQL |

## Questions ouvertes

1. **Sauvegardes** : l'add-on PostgreSQL fait des sauvegardes quotidiennes ; une restauration complète n'a pas encore été essayée.
2. **Protection de `main`** : PR obligatoire et CI au vert avant fusion, à activer au passage en public (indisponible sur un dépôt privé avec l'offre actuelle).
3. **Robots déguisés en navigateur** : ils sont comptés dans les clics ; sans conséquence sur la sélection, qui n'en dépend pas.

Questions tranchées depuis la première version : filtrage des adresses internes (garde-fou réseau, ADR 014) ; comptes individuels avec second facteur (ADR 010) ; durées de conservation (adresse effacée dès la désinscription, éditions envoyées après 90 jours, `docs/vie-privee.md`) ; en-têtes HTTP (posés) ; signalement des vulnérabilités (`SECURITY.md`).
