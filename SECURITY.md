# Sécurité

## Outils en place

### CodeGuard (règles de code sûr pour Claude Code)

| | |
|---|---|
| Emplacement | `.claude/skills/codeguard/` |
| Source | [cosai-oasis/project-codeguard](https://github.com/cosai-oasis/project-codeguard), successeur officiel annoncé par `project-codeguard/rules` |
| Version | 1.5.0 (étiquette `v1.5.0`) |
| Commit | `5bfe8f937bf0a60bc567403a09280412007bc9cc` |
| Licence | CC BY 4.0 (`.claude/skills/codeguard/LICENSE.md`) |
| Contenu | `SKILL.md` et 23 règles en Markdown, sans script ni appel réseau |

Copie non modifiée du dossier `skills/codeguard` de la version publiée. Mise à jour : remplacer le dossier par celui d'une nouvelle version publiée, noter ici la version et le commit.

### Plugins Trail of Bits (revue de sécurité assistée)

Déclarés dans `.claude/settings.json` : Claude Code propose la marketplace `trailofbits/skills` et les plugins à l'ouverture du projet (confirmation demandée à chacun). Licence CC BY-SA 4.0 : utilisés tels quels, ni modifiés ni redistribués dans ce dépôt.

| Plugin | Version lue | Usage | Ce qu'il exécute |
|---|---|---|---|
| `differential-review` | 1.1.4 | revue de sécurité d'une branche avant une PR | uniquement du Markdown ; pas de script, pas d'appel réseau |
| `insecure-defaults` | 2.0.3 | recherche de réglages par défaut dangereux (secrets de repli, debug, accès permissifs) | un script de workflow (`workflows/audit.js`) qui lance des sous-agents et lit le dépôt ; références en JSON ; pas d'appel réseau, pas d'écriture hors du projet |
| `static-analysis` | 1.5.1 | **non activé** | `run-scans.sh` télécharge des règles Semgrep (registre et `git clone` de dépôts tiers), écrit dans un dossier temporaire (`$TMPDIR` ou `/tmp`), et le workflow cherche ses scripts dans `$HOME` ; Semgrep tourne déjà en CI |

Contenu lu au commit `149d7b21f4067765b82e67029730b42d228ef4b4` de `trailofbits/skills`. La marketplace suit la branche principale : relire le changelog des plugins avant d'accepter une mise à jour.

Sans le fichier de réglages (ou pour une installation personnelle), les commandes équivalentes :

```
/plugin marketplace add trailofbits/skills
/plugin install differential-review@trailofbits
/plugin install insecure-defaults@trailofbits
```

### Secrets : gitleaks

- **Avant chaque commit** : `.githooks/pre-commit` analyse les fichiers indexés (binaire `gitleaks` s'il est installé, sinon image `ghcr.io/gitleaks/gitleaks:v8.30.1@sha256:c00b6bd0…bbb7f`, lancée sans réseau). Activation, une fois par clone :

  ```bash
  git config core.hooksPath .githooks
  ```

- **En CI** (`.github/workflows/security.yml`) : tout l'historique, binaire 8.30.1 vérifié par SHA-256.
- Faux positif avéré : ajouter son empreinte (`Fingerprint` du rapport) dans `.gitleaksignore`.

### Intégration continue

| Workflow | Contrôle | Quand |
|---|---|---|
| `ci.yml` | Pint, Larastan, tests SQLite et PostgreSQL | push sur `main`, PR |
| `security.yml` · gitleaks | secrets dans l'historique | push, PR, chaque lundi |
| `security.yml` · Semgrep | image `semgrep/semgrep:1.186.0` épinglée, règles `p/php`, `p/secrets`, `p/github-actions`, `p/dockerfile`, `--metrics=off` | push, PR, chaque lundi |
| `security.yml` · CodeQL | langage `actions` (CodeQL n'analyse pas le PHP) | dépôt public uniquement |
| `claude-security-review.yml` | revue des changements par `anthropics/claude-code-security-review` (commit `0c6a49f`) | PR ouvertes depuis une branche du dépôt, jamais depuis un fork |
| `dependabot.yml` | Composer, actions, image Docker | chaque lundi |

Toutes les actions sont épinglées par SHA (Dependabot propose les mises à jour). Les rapports SARIF de gitleaks et Semgrep partent vers code scanning seulement quand le dépôt est public (gratuit dans ce cas) ; tant qu'il est privé, les résultats restent dans les journaux de la CI.

**Secret à créer** (Settings › Secrets and variables › Actions) : `CLAUDE_API_KEY`, une clé de l'API Anthropic dédiée à ce dépôt, avec un plafond de dépense. Sans elle, la revue Claude échoue ; le reste de la CI n'en dépend pas.

### Modèle de menaces

`docs/security/threat-model.md` : biens, acteurs, points d'entrée, parades et questions ouvertes.

## Au quotidien

- Serveur MCP d'administration (ADR 015) : OAuth 2.1 (Passport), autorisation par un compte avec second facteur, retours limités à claude.ai, claude.com et au poste local, jetons d'une heure, aucun outil sur les abonnés, écritures à blanc par défaut et notées au journal ; toute adresse lue passe le garde-fou réseau (ADR 014). Retirer un accès : page « Sécurité ».
- Administration : un compte par personne, second facteur obligatoire (ADR 010). Créer, réinitialiser ou retirer un compte : `php artisan lacrue:admin-user {email}` (`--reset-2fa`, `--delete`). Retirer le compte d'une personne qui quitte l'équipe le jour même.

- Les secrets passent par des variables d'environnement : `.env` en local (jamais versionné), console Clever Cloud en production, secrets GitHub en CI. `.env.example` ne contient aucune vraie valeur.
- `/security-review` dans Claude Code avant un commit important (authentification, inscription, envoi, collecte, CI).
- `differential-review` (plugin Trail of Bits) avant d'ouvrir une PR.
- Une nouvelle dépendance se justifie dans le message de commit.

## Signaler une vulnérabilité

Merci de ne pas ouvrir de ticket public. Utilisez le signalement privé de GitHub (onglet « Security » › « Report a vulnerability ») ou écrivez à contact@lacrue.media (pour une autre instance, à son adresse de contact). Nous accusons réception sous 5 jours ouvrés et vous tenons au courant jusqu'à la correction. Seule la dernière version de la branche `main` est maintenue.

## Avant de rendre le dépôt public

- [x] Historique complet analysé avec gitleaks : aucune fuite (21 novembre 2026, 31 commits) ; aucun `.env` n'a jamais été commité.
- [x] Actions épinglées par SHA, permissions de CI limitées.
- [x] Historique relu le 28 novembre 2026 (180 commits, gitleaks : aucune fuite). Le dépôt public part d'un nouveau dépôt avec un seul commit : l'historique de travail (notes internes, liens privés, identifiants d'hébergement) reste dans le dépôt privé actuel, gardé comme archive.
- [ ] Relancer gitleaks sur l'arbre juste avant le commit initial du dépôt public.
- [x] Licence AGPL-3.0-or-later (`LICENSE`), polices sous OFL avec leur texte (`public/fonts`), nom et logo La Crue réservés (`public/img/NOTICE.md`) (28 novembre 2026).
- [x] Adresse de contact et délai de réponse confirmés : contact@lacrue.media, 5 jours ouvrés (28 novembre 2026).
- [x] Liste des médias de Communivers : accord pour la republier (28 novembre 2026).
- [x] Créer le secret `CLAUDE_API_KEY` (21 novembre 2026).
- [ ] Publier, le jour venu (rien n'est fait tant que l'équipe ne l'a pas décidé) :

  1. Renommer le dépôt privé, qui devient l'archive : `gh repo rename lacrue-archive --repo Badsender-com/lacrue`.
  2. Dans le clone local, à jour et propre, créer le commit initial sans historique : `git checkout --orphan public`, `git add -A`, `git commit -m "LaCrue, première version publique"`, puis gitleaks sur l'arbre (voir plus haut).
  3. Créer le dépôt public et y pousser ce commit :

     ```bash
     gh repo create Badsender-com/lacrue --public --description "Logiciel libre de méta-infolettre des médias indépendants"
     git remote set-url origin https://github.com/Badsender-com/lacrue.git
     git push -u origin public:main
     ```

  4. Recréer le secret `CLAUDE_API_KEY` dans le nouveau dépôt, puis activer secret scanning, push protection et le signalement privé :

     ```bash
     gh api -X PATCH repos/Badsender-com/lacrue -f 'security_and_analysis[secret_scanning][status]=enabled' -f 'security_and_analysis[secret_scanning_push_protection][status]=enabled'
     gh api -X PUT repos/Badsender-com/lacrue/private-vulnerability-reporting
     ```

  5. Clever Cloud : le prochain déploiement part d'un historique sans lien avec l'ancien, il se fait donc une fois en forçant (`clever deploy --force`).

  Les empreintes de commit citées dans la documentation antérieure (registre de `docs/vie-privee.md`, `TASKS.md`) renvoient à l'archive privée.

- [ ] Protéger `main` : PR obligatoire, CI et Sécurité au vert avant fusion.
