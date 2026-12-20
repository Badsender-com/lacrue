<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Admin\OAuthAccess;
use App\Domain\Admin\TrustedBrowsers;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Comptes d'administration (ADR 010) : crée un compte ou réinitialise son mot de passe, avec un
 * mot de passe provisoire affiché une seule fois, à changer depuis /admin/securite. Le second
 * facteur s'active à la première connexion. --reset-2fa l'efface (téléphone perdu, sans code de
 * secours) et donne un nouveau mot de passe provisoire ; --delete retire le compte. Les sessions
 * ouvertes du compte sont fermées et ses navigateurs de confiance oubliés (ADR 039) à chaque
 * réinitialisation.
 */
final class AdminUser extends Command
{
    protected $signature = 'lacrue:admin-user
        {email : Adresse du membre de l’équipe}
        {--name= : Nom affiché}
        {--reset-2fa : Efface le second facteur ; il faudra le réactiver à la connexion}
        {--delete : Supprime le compte}';

    protected $description = 'Crée ou réinitialise un compte d’administration (mot de passe provisoire, second facteur obligatoire)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Adresse invalide.');

            return self::FAILURE;
        }
        $user = User::query()->where('email', $email)->first();

        if ($this->option('delete')) {
            if ($user !== null) {
                $this->closeSessions($user, 'compte supprimé');
            }
            $user?->delete();
            $this->info($user ? "Compte {$email} supprimé." : "Aucun compte {$email}.");

            return self::SUCCESS;
        }

        if ($this->option('reset-2fa')) {
            if ($user === null) {
                $this->error("Aucun compte {$email}.");

                return self::FAILURE;
            }
            // Le mot de passe change aussi : sinon, quelqu'un qui connaîtrait l'ancien pourrait
            // enrôler son propre second facteur avant la personne.
            $password = Str::password(20, symbols: false);
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'password' => Hash::make($password),
            ])->save();
            $this->closeSessions($user, 'second facteur réinitialisé');
            $this->info("Second facteur effacé pour {$email}, sessions, navigateurs de confiance et accès MCP fermés.");
            $this->line("Nouveau mot de passe provisoire (affiché une seule fois) : {$password}");
            $this->line('À la connexion : réactiver le second facteur, puis changer ce mot de passe.');

            return self::SUCCESS;
        }

        $password = Str::password(20, symbols: false);
        $user ??= new User(['email' => $email]);
        $user->forceFill([
            'name' => (string) ($this->option('name') ?: $user->name ?: Str::before($email, '@')),
            'password' => Hash::make($password),
        ])->save();

        if (! $user->wasRecentlyCreated) {
            $this->closeSessions($user, 'mot de passe réinitialisé');
        }
        $this->info(($user->wasRecentlyCreated ? 'Compte créé' : 'Mot de passe réinitialisé, sessions, navigateurs de confiance et accès MCP fermés')." pour {$email}.");
        $this->line("Mot de passe provisoire (affiché une seule fois) : {$password}");
        $this->line('À la connexion sur /admin : activer le second facteur, puis changer ce mot de passe.');

        return self::SUCCESS;
    }

    /**
     * Ferme les sessions ouvertes du compte (sessions en base, SESSION_DRIVER=database), oublie ses navigateurs
     * de confiance et retire ses accès MCP (jetons et renouvellements) : reprendre la main sur un compte
     * compromis ne laisse rien à la personne qui l'a pris.
     */
    private function closeSessions(User $user, string $label): void
    {
        app(TrustedBrowsers::class)->revokeAll($user);
        app(OAuthAccess::class)->revoke($user, reason: 'mcp.revoke_all', label: $label);
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
