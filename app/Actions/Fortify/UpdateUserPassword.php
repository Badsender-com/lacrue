<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * Changement de mot de passe depuis /admin/securite : l'actuel, puis un nouveau de 12 caractères
 * au moins. Pas de vérification auprès d'un service de fuites (aucun service externe, CLAUDE.md).
 */
final class UpdateUserPassword implements UpdatesUserPasswords
{
    /** @param  array<string, string>  $input */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::min(12), 'confirmed'],
        ], [
            'current_password.current_password' => 'Le mot de passe actuel ne correspond pas.',
            'password.confirmed' => 'Les deux nouveaux mots de passe ne correspondent pas.',
            'password.min' => 'Le nouveau mot de passe doit faire 12 caractères au moins.',
        ])->validateWithBag('updatePassword');

        $user->forceFill(['password' => Hash::make($input['password'])])->save();
    }
}
