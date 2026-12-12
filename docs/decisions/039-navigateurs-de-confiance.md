# 039 · Navigateurs de confiance pour l'administration

Statut : décidé (12 décembre 2026). Complète l'ADR 010.

## Contexte

Depuis l'ADR 010, chaque connexion à l'administration demande le mot de passe puis le code du second facteur. L'équipe se connecte plusieurs fois par jour depuis les mêmes ordinateurs : le code à chaque fois est pénible et pousse à garder des sessions ouvertes longtemps. On veut alléger la connexion sur un poste de confiance sans affaiblir le reste.

## Décision

1. **Une case après le second facteur** : « Faire confiance à ce navigateur pendant N jours ». Cochée, elle pose un cookie ; aux connexions suivantes depuis ce navigateur, le mot de passe suffit. Le **mot de passe reste toujours demandé**, et la limite d'essais de la connexion (5 par minute pour une adresse et une IP, ADR 010) s'applique avant tout.
2. **Durée réglable** : `LACRUE_ADMIN_TRUSTED_BROWSER_DAYS` (`lacrue.admin_trusted_browsers.days`), 30 jours par défaut, comptés depuis la case cochée et non prolongés à l'usage. 0 retire la case et ignore les cookies déjà posés.
3. **Jeton** : 32 octets de `random_bytes` (256 bits), en base64url, précédés du numéro de la ligne (`numéro|secret`). La base (`trusted_browsers`) ne garde que l'empreinte SHA-256 du secret, liée au compte (`user_id`), avec une date d'expiration ; la comparaison se fait à temps constant (`hash_equals`). Un hachage lent n'apporte rien pour un secret de 256 bits tiré au hasard. Le cookie est en plus chiffré et authentifié par Laravel (`EncryptCookies`, `APP_KEY`) : un cookie modifié ou fabriqué hors de l'instance est ignoré.
4. **Cookie** `lacrue_admin_browser` : `HttpOnly`, `Secure`, `SameSite=Strict`, chemin `/admin`, expiration égale à celle du jeton. Il ne contient aucune donnée personnelle.
5. **Lié au compte** : le cookie d'un autre compte, expiré, révoqué ou falsifié est ignoré et le second facteur est demandé, comme sans cookie.
6. **Révocations** :
   - dans « Sécurité », la liste des navigateurs de confiance du compte (libellé grossier comme « Firefox · Linux », dates de création, de dernière connexion et d'expiration, « ce navigateur ») avec « Oublier » pour chacun et « Oublier tous les navigateurs » ;
   - tous les navigateurs du compte sont oubliés quand le mot de passe change, quand le second facteur est activé, confirmé ou désactivé (`ForgetTrustedBrowsersOnCredentialChange`), et à chaque réinitialisation ou suppression par `lacrue:admin-user` ;
   - au plus 10 navigateurs par compte : au-delà, les plus anciens sont oubliés ; les lignes expirées sont effacées à chaque nouvelle confiance.
7. **Implémentation par Fortify** : on remplace seulement l'étape `RedirectsIfTwoFactorAuthenticatable` de la connexion (`App\Actions\Fortify\RedirectIfTwoFactorAuthenticatable`, qui vérifie d'abord le mot de passe comme celle de Fortify) et la réponse au second facteur réussi (`App\Http\Responses\TwoFactorLoginResponse`, qui pose le cookie). La logique est dans `App\Domain\Admin\TrustedBrowsers`.

## Conséquences

- Qui obtient le mot de passe **et** un accès au navigateur de confiance (ordinateur non verrouillé, cookie volé) entre sans second facteur jusqu'à l'expiration ou la révocation : la case rappelle de ne pas la cocher sur un ordinateur partagé, et la page « Sécurité » permet de tout oublier.
- L'accès MCP (ADR 015) passe par la même connexion : l'autoriser depuis un navigateur de confiance ne demande pas le code.
- Nouvelle donnée de l'équipe (libellé du navigateur, dates) et nouveau cookie de l'administration : décrits dans `docs/vie-privee.md` (traitement « Administration »).
