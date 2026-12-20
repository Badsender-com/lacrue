<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Models\AdminChange;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;

/**
 * Journal des modifications (ADR 014) : qui, d'où (administration, serveur MCP, commande), quoi,
 * l'avant et l'après. Aucune donnée d'abonné n'y entre : seulement médias, flux, thèmes, mots.
 *
 * Garde aussi en mémoire les changements de l'opération en cours, pour qu'un essai à blanc
 * (AdminOperation) puisse dire ce qui aurait changé après avoir tout annulé.
 */
final class AdminJournal
{
    public const SOURCE_CONTEXT = 'admin_source';

    /** @var list<array{action: string, subject: ?string, before: array<string, mixed>, after: array<string, mixed>}> */
    private array $captured = [];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(string $action, ?string $subjectType, ?int $subjectId, ?string $label, array $before, array $after): void
    {
        // Seuls les champs qui changent : l'avant et l'après restent lisibles.
        $keys = array_unique([...array_keys($before), ...array_keys($after)]);
        $diffBefore = $diffAfter = [];
        $changed = false;
        foreach ($keys as $key) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $changed = true;
                $diffBefore[$key] = $before[$key] ?? null;
                $diffAfter[$key] = $after[$key] ?? null;
            }
        }
        if (! $changed && $before !== [] && $after !== []) {
            return;
        }

        $user = Auth::user();
        AdminChange::create([
            'user_id' => $user instanceof User ? $user->id : null,
            'source' => $this->source(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => $label === null ? null : mb_substr($label, 0, 200),
            'before' => $diffBefore === [] ? null : $diffBefore,
            'after' => $diffAfter === [] ? null : $diffAfter,
        ]);
        $this->captured[] = ['action' => $action, 'subject' => $label, 'before' => $diffBefore, 'after' => $diffAfter];
    }

    public function source(): string
    {
        $source = Context::get(self::SOURCE_CONTEXT);
        if (is_string($source)) {
            return $source;
        }

        return app()->runningInConsole() && ! app()->runningUnitTests() ? 'commande' : 'admin';
    }

    /**
     * Les changements notés depuis $mark (voir mark()).
     *
     * @return list<array{action: string, subject: ?string, before: array<string, mixed>, after: array<string, mixed>}>
     */
    public function since(int $mark): array
    {
        return array_slice($this->captured, $mark);
    }

    public function mark(): int
    {
        return count($this->captured);
    }
}
