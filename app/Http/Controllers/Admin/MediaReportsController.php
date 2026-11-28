<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Reports\MediaReports;
use App\Domain\Reports\ReportMonth;
use App\Enums\FollowStatus;
use App\Http\Controllers\Controller;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Rapports mensuels aux médias (T38) : pour un mois (le dernier mois complet par défaut), les
 * chiffres que chaque média repris voit sur sa fiche, déjà passés au seuil, et le lien à lui
 * envoyer. Aucune adresse de média n'est gardée : l'équipe envoie le lien à la main.
 */
final class MediaReportsController extends Controller
{
    public function __invoke(Request $request, MediaReports $reports): View
    {
        $now = now();
        $available = $reports->availableMonths($now);
        $current = $reports->currentMonth($now);

        // Mois demandé, seulement parmi ceux de la fiche publique ; sinon le dernier mois complet.
        $asked = $request->query('mois');
        $month = null;
        foreach ($available as $candidate) {
            if (is_string($asked) && $candidate->key() === $asked) {
                $month = $candidate;
            }
        }
        $month ??= $this->defaultMonth($available, $current);

        $media = Media::query()->where('follow_status', FollowStatus::Included)->orderBy('name')->get(['id', 'name', 'slug']);
        $rows = $reports->forMonth($month, $media->modelKeys(), $now);

        return view('admin.reports', [
            'month' => $month,
            'available' => $available,
            'threshold' => $reports->threshold(),
            'lines' => $media->map(fn (Media $m): array => [
                'name' => $m->name,
                'url' => route('media.show', $m->slug).'#rapport',
                'row' => $rows[$m->id],
            ])->all(),
        ]);
    }

    /** @param list<ReportMonth> $available */
    private function defaultMonth(array $available, ReportMonth $current): ReportMonth
    {
        foreach ($available as $candidate) {
            if (! $candidate->equals($current)) {
                return $candidate; // le plus récent des mois terminés
            }
        }

        return $current;
    }
}
