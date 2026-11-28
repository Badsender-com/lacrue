<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Exécute une modification d'administration, pour de vrai ou à blanc : le même code tourne dans une
 * transaction, annulée en essai. Le résultat liste ce qui a changé (ou aurait changé).
 */
final class AdminOperation
{
    public function __construct(private readonly AdminJournal $journal) {}

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return array{applied: bool, result: T, changes: list<array{action: string, subject: ?string, before: array<string, mixed>, after: array<string, mixed>}>}
     */
    public function run(callable $operation, bool $apply): array
    {
        $mark = $this->journal->mark();
        DB::beginTransaction();
        try {
            $result = $operation();
            $apply ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        } finally {
            // Un dictionnaire relu pendant l'opération peut porter des mots annulés : on le relira.
            app()->forgetInstance(Dictionary::class);
            app()->forgetInstance(DictionaryMatcher::class);
        }

        return ['applied' => $apply, 'result' => $result, 'changes' => $this->journal->since($mark)];
    }
}
