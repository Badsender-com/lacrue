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

## Passage en public

Fait le 28 novembre 2026.

- Historique de travail relu avec gitleaks (180 commits, aucune fuite), puis gardé dans un dépôt privé, `Badsender-com/lacrue-archive` : il contient des notes internes, des liens vers des documents privés et des identifiants d'hébergement. Le dépôt public part d'un seul commit, scanné avant publication. Les empreintes de commit citées dans la documentation antérieure (registre de `docs/vie-privee.md`, `TASKS.md`) renvoient à cette archive.
- Licence AGPL-3.0-or-later (`LICENSE`) ; polices sous OFL avec leur texte (`public/fonts`) ; nom et logo La Crue réservés (`public/img/NOTICE.md`).
- Signalement : contact@lacrue.media, accusé de réception sous 5 jours ouvrés ; signalement privé GitHub activé.
- Secret scanning et push protection activés.
- Liste des médias de Communivers republiée avec leur accord.
- Clever Cloud : le premier déploiement depuis le nouveau dépôt se fait en forçant (`clever deploy --force`), l'historique n'ayant aucun lien avec l'ancien.

Reste à faire :

- [ ] Recréer le secret `CLAUDE_API_KEY` dans le dépôt public (revue Claude des PR).
- [ ] Protéger `main` : PR obligatoire, CI et Sécurité au vert avant fusion (change la façon de travailler : plus de push direct).
