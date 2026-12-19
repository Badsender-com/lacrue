<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Feed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('feed-health')]
#[Description('Flux à surveiller : en erreur, muets (rien publié depuis 60 jours), désactivés, ou qui ont déménagé (redirection permanente : test-feed donne la nouvelle adresse, à poser par update-feed url). Au plus 50, les plus en difficulté d’abord.')]
#[IsReadOnly]
final class FeedHealthTool extends AdminTool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'problem' => ['nullable', 'in:errors,dormant,inactive,moved'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $problem = $data['problem'] ?? 'errors';

        $feeds = Feed::query()->with('media:id,name,slug,follow_status')
            ->when($problem === 'errors', fn ($q) => $q->where('is_active', true)->where('consecutive_errors', '>', 0)->orderByDesc('consecutive_errors'))
            ->when($problem === 'dormant', fn ($q) => $q->where('is_active', true)->where(fn ($w) => $w->whereNull('last_published_at')->orWhere('last_published_at', '<', now()->subDays(60)))->orderBy('last_published_at'))
            ->when($problem === 'inactive', fn ($q) => $q->where('is_active', false)->orderBy('id'))
            // Flux qui répondent par une redirection permanente : leur adresse est à mettre à jour (test-feed donne la nouvelle).
            ->when($problem === 'moved', fn ($q) => $q->where('is_active', true)->orderBy('id'))
            ->get()
            ->when($problem === 'moved', fn ($c) => $c->filter(fn (Feed $f): bool => (bool) ($f->observation['movedPermanently'] ?? false))->values())
            ->take((int) ($data['limit'] ?? 30));

        return $this->json([
            'problem' => $problem,
            'feeds' => $feeds->map(fn (Feed $f): array => [
                'feed_id' => $f->id,
                'media_id' => $f->media_id,
                'media' => $f->media?->name,
                'url' => $f->url,
                'consecutive_errors' => $f->consecutive_errors,
                'last_http_status' => $f->last_http_status,
                'last_error' => $f->fetches()->latest('fetched_at')->value('error'),
                'last_published_at' => $f->last_published_at?->format('Y-m-d'),
                'is_active' => (bool) $f->is_active,
                // Relève adaptative (T40) : intervalle courant, où il en est, prochaine lecture (UTC).
                'interval_minutes' => $f->interval_minutes,
                'fetch_pace' => $f->fetch_pace?->value,
                'next_fetch_at' => $f->next_fetch_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'problem' => $schema->string()->enum(['errors', 'dormant', 'inactive', 'moved'])->description('errors : lectures en échec ; dormant : rien de neuf depuis 60 jours ; inactive : flux désactivés ; moved : redirection permanente.')->default('errors'),
            'limit' => $schema->integer()->default(30),
        ];
    }
}
