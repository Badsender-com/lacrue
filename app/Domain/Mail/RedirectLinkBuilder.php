<?php

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Enums\LinkKind;
use App\Models\Link;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Liens comptés (T25) : /r/{code}, un code partagé par article (ou par infolettre de média) et
 * par jour, jamais par abonné. Le clic est compté par média et par jour, puis la redirection
 * mène au média avec les paramètres UTM. Utilisé seulement pour les abonnés qui ont accepté le
 * comptage ; les autres reçoivent des liens directs (UtmLinkBuilder).
 */
final class RedirectLinkBuilder implements LinkBuilder
{
    /** @var array<string, string> */
    private array $memo = [];

    public function __construct(private readonly UtmLinkBuilder $utm) {}

    public function article(int $articleId, int $mediaId, string $url): string
    {
        return $this->link(LinkKind::Article, $mediaId, $articleId, $this->utm->article($articleId, $mediaId, $url));
    }

    public function newsletter(int $mediaId, string $url): string
    {
        return $this->link(LinkKind::Newsletter, $mediaId, null, $this->utm->newsletter($mediaId, $url));
    }

    private function link(LinkKind $kind, int $mediaId, ?int $articleId, string $target): string
    {
        $day = Carbon::now((string) config('lacrue.timezone'))->toDateString();
        $key = "{$kind->value}|{$mediaId}|{$articleId}|{$day}";

        // whereDate : SQLite garde la date avec une heure (« 2026-11-22 00:00:00 »), qu'une égalité
        // avec « 2026-11-22 » ne retrouverait pas ; chaque processus créerait alors son propre code.
        return $this->memo[$key] ??= rtrim((string) config('app.url'), '/').'/r/'.(
            Link::query()->where(['kind' => $kind, 'media_id' => $mediaId, 'article_id' => $articleId])->whereDate('valid_on', $day)->value('code')
            ?? Link::query()->create(['kind' => $kind, 'media_id' => $mediaId, 'article_id' => $articleId, 'valid_on' => $day, 'code' => Str::random(12), 'target_url' => $target])->code
        );
    }
}
