<?php

declare(strict_types=1);

namespace App\Domain\Feeds\Diagnostic;

use App\Domain\Feeds\FeedObservation;
use App\Models\Feed;
use Carbon\CarbonInterface;

/**
 * Relevé technique d'un flux, en texte brut : les faits mesurés à la dernière lecture, sans
 * interprétation, pour qu'un média puisse le copier et le transmettre à qui gère son site.
 * Le diagnostic (FeedDiagnostic) dit ce que ces chiffres veulent dire ; le relevé les donne.
 */
final class FeedReport
{
    private const TIMEZONE = 'Europe/Paris';

    public function text(Feed $feed, string $kind): string
    {
        $lines = [
            "Flux : {$feed->url}",
            "Sorte : {$kind}",
            'État : '.($feed->is_active ? 'lu par '.config('lacrue.instance_name') : 'désactivé, plus lu'),
        ];

        if ($feed->last_fetched_at === null) {
            $lines[] = 'Dernière lecture : pas encore lu';
        } else {
            $read = 'Dernière lecture : '.$this->date($feed->last_fetched_at, true);
            $read .= $feed->last_http_status === null ? ', sans réponse du serveur' : ", réponse HTTP {$feed->last_http_status}";
            $lines[] = $read;
        }
        $errors = (int) $feed->consecutive_errors;
        $error = $errors > 0 ? $feed->fetches()->latest('id')->value('error') : null;
        $lines[] = $errors === 0
            ? 'Erreurs : aucune à la dernière lecture'
            : 'Erreurs : '.$errors.' lecture'.($errors > 1 ? 's' : '').' de suite en échec'
                .(is_string($error) && $error !== '' ? ' ; dernière : '.$error : '');
        $lines[] = 'Dernier article : '.($feed->last_published_at === null ? 'inconnu' : $this->date($feed->last_published_at, false));

        $obs = $feed->observation === null ? null : FeedObservation::fromArray($feed->observation);
        if ($obs === null) {
            $lines[] = 'Contenu : pas encore observé (il le sera à la prochaine lecture complète)';

            return implode("\n", $lines);
        }

        $n = $obs->items;
        $of = static fn (int $count): string => "{$count} sur {$n}";
        $lines[] = 'Lectures conditionnelles : ETag '.($obs->hasEtag ? 'oui' : 'non').', Last-Modified '.($obs->hasLastModified ? 'oui' : 'non');
        $lines[] = "Articles dans le flux : {$n}";
        if ($n > 0) {
            $lines[] = 'Identifiant (guid) : '.$of($obs->withGuid);
            $lines[] = 'Résumé vide : '.$of($obs->emptyExcerpts).' · texte complet : '.$of($obs->fullTexts);
            $lines[] = 'Catégories : '.$of($obs->withCategories).', '.$obs->distinctCategories.' différentes';
            $lines[] = 'Image : '.$of($obs->withImage).' · son : '.$obs->audio.' · vidéo : '.$obs->video;
            $lines[] = 'Dates absentes : '.$obs->missingDates.' · dans le futur : '.$obs->futureDates.' · hors ordre : '.$obs->outOfOrder
                .' · au plus '.$obs->largestSameDate.' à la même date';
            $lines[] = 'Liens avec paramètres de suivi : '.$obs->trackingLinks;
            $lines[] = 'Marqués réservés aux abonnés : '.$obs->paywallMarked.' · marqués gratuits : '.$obs->freeMarked;
        }
        $lines[] = 'Logo du flux : '.($obs->hasLogo ? 'oui' : 'non');

        return implode("\n", $lines);
    }

    private function date(CarbonInterface $date, bool $withTime): string
    {
        return $date->copy()->setTimezone(self::TIMEZONE)->format($withTime ? 'd/m/Y H:i' : 'd/m/Y');
    }
}
