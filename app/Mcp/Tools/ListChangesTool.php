<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\AdminChange;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-changes')]
#[Description('Dernières modifications du journal (administration, serveur MCP, commandes) : date, personne, action, avant et après. Utile pour vérifier ce qui vient d’être fait.')]
#[IsReadOnly]
final class ListChangesTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'source' => ['nullable', 'in:admin,mcp,commande'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->json(['changes' => AdminChange::query()->with('user:id,name')
            ->when($data['source'] ?? null, fn ($q, string $s) => $q->where('source', $s))
            ->latest('id')->limit((int) ($data['limit'] ?? 20))->get()
            ->map(fn (AdminChange $c): array => [
                'at' => $c->created_at->toAtomString(),
                'by' => $c->user?->name,
                'source' => $c->source,
                'action' => $c->action,
                'subject' => $c->subject_label,
                'before' => $c->before,
                'after' => $c->after,
            ])->all()]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->enum(['admin', 'mcp', 'commande']),
            'limit' => $schema->integer()->default(20),
        ];
    }
}
