<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Classification\Dictionary;
use App\Domain\Feeds\Diagnostic\DiagnosticPresenter;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Domain\Feeds\Diagnostic\QualityScore;
use App\Domain\Media\MediaDirectory;
use App\Domain\Media\MediaEditor;
use App\Enums\FollowStatus;
use App\Enums\IndependenceStatus;
use App\Http\Controllers\Controller;
use App\Models\Feed;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Suivi des médias (T30) : à suivre, repris, écartés ; note et contacts de l'équipe. */
final class FollowUpController extends Controller
{
    public function index(Request $request, MediaDiagnostic $diagnostic, DiagnosticPresenter $presenter, QualityScore $quality): View
    {
        // Indépendance (suivi interne) : « à surveiller » ou « alerte », tous statuts de suivi confondus.
        $independence = IndependenceStatus::tryFrom((string) $request->query('independance'));
        if ($independence === IndependenceStatus::Ok) {
            $independence = null;
        }
        $filter = $independence === null ? (string) $request->query('statut', FollowStatus::ToFollow->value) : 'tous';

        $media = Media::query()->with(['feeds', 'organizations'])
            ->when($filter !== 'tous', fn ($q) => $q->where('follow_status', $filter))
            ->when($independence !== null, fn ($q) => $q->where('independence_status', $independence))
            ->orderBy('name')->get();

        $reasons = [];
        $scores = [];
        foreach ($media as $item) {
            $result = $diagnostic->diagnose($item);
            $reasons[$item->id] = $result->mainReason === null ? null : $presenter->criterion($result->mainReason);
            $scores[$item->id] = $quality->score($result);
        }

        return view('admin.follow-up', [
            'media' => $media,
            'reasons' => $reasons,
            'scores' => $scores,
            'filter' => $filter,
            'independence' => $independence,
            'independenceLabels' => collect(IndependenceStatus::cases())->mapWithKeys(fn (IndependenceStatus $s): array => [$s->value => $s->label()])->all(),
            'independenceCounts' => Media::query()->whereNotNull('independence_status')->selectRaw('independence_status, count(*) as n')->groupBy('independence_status')->pluck('n', 'independence_status'),
            'formats' => ['' => 'Selon les articles'] + MediaDirectory::FORMAT_LABELS,
            'genres' => ['' => 'Aucun : d’après chaque article'] + Feed::GENRES,
            'feedThemes' => ['' => 'Aucun : le thème principal du média'] + app(Dictionary::class)->themeLabels(),
            'counts' => Media::query()->selectRaw('follow_status, count(*) as n')->groupBy('follow_status')->pluck('n', 'follow_status'),
        ]);
    }

    /**
     * Export pour la campagne de contact : un média par ligne, sa fiche publique et ce qu'il
     * faudrait améliorer. Séparateur « ; » et BOM UTF-8, pour s'ouvrir tel quel dans un tableur.
     */
    public function export(MediaDiagnostic $diagnostic, DiagnosticPresenter $presenter, QualityScore $quality): StreamedResponse
    {
        $media = Media::query()->with('feeds')->orderBy('name')->get();

        return response()->streamDownload(function () use ($media, $diagnostic, $presenter, $quality): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Média', 'Site', 'Statut de suivi', 'Diagnostic', 'Score qualité', 'Raison principale', 'Points à améliorer', 'Fiche publique', 'Infolettre', 'Dernier contact', 'Note de l’équipe', 'Contact', 'À leur dire'], ';', '"', '');

            foreach ($media as $item) {
                $result = $diagnostic->diagnose($item);
                $main = $result->mainReason === null ? null : $presenter->criterion($result->mainReason);
                $issues = array_map(fn ($c): string => $presenter->criterion($c)['label'], $result->issues());

                fputcsv($out, array_map($this->cell(...), [
                    $item->name,
                    $item->website_url,
                    $item->follow_status?->label() ?? '',
                    $presenter->status($result),
                    (string) $quality->score($result),
                    $main === null ? '' : $main['label'].' : '.$main['text'],
                    implode(' ; ', array_unique($issues)),
                    route('media.show', $item),
                    $item->newsletter_url ?? ($item->has_newsletter ? 'oui' : 'non'),
                    $item->last_contacted_at?->format('d/m/Y') ?? '',
                    (string) $item->team_note,
                    (string) $item->contact_url,
                    (string) $item->outreach_note,
                ]), ';', '"', '');
            }
            fclose($out);
        }, 'medias-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Une cellule qui commence par = + - @ serait lue comme une formule par le tableur : on la neutralise. */
    private function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    public function update(Request $request, Media $media, MediaEditor $editor): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:300'],
            'mastodon_url' => ['nullable', 'url:https', 'max:2048'],
            'social_links' => ['nullable', 'string', 'max:25000'],
            'donation_url' => ['nullable', 'url:http,https', 'max:2048'],
            'subscription_url' => ['nullable', 'url:http,https', 'max:2048'],
            'logo_url' => ['nullable', 'url:http,https', 'max:2048'],
            'favicon_url' => ['nullable', 'url:http,https', 'max:2048'],
            'newsletter_url' => ['nullable', 'url:http,https', 'max:2048'],
            'team_note' => ['nullable', 'string', 'max:5000'],
            'outreach_note' => ['nullable', 'string', 'max:5000'],
            'contact_url' => ['nullable', 'string', 'max:2048'],
            'last_contacted_at' => ['nullable', 'date', 'before_or_equal:today'],
            'independence_status' => ['nullable', Rule::enum(IndependenceStatus::class)],
            'independence_checked_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reviewed_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'subdivisions' => ['nullable', 'string', 'max:500'],
            'exclude' => ['nullable', 'boolean'],
            'excluded_reason' => ['nullable', 'required_if:exclude,1', 'string', 'max:1000'],
        ], [
            'excluded_reason.required_if' => 'Indiquez pourquoi ce média est écarté : la raison est affichée sur sa fiche.',
            'last_contacted_at.before_or_equal' => 'La date du dernier contact ne peut pas être dans le futur.',
            'independence_status.enum' => 'Choisissez un résultat de la liste pour l’indépendance.',
            'independence_checked_at.before_or_equal' => 'La date de vérification de l’indépendance ne peut pas être dans le futur.',
            'reviewed_at.before_or_equal' => 'La date de la dernière revue ne peut pas être dans le futur.',
            'description.max' => 'La description tient en 300 caractères au plus.',
            'mastodon_url.url' => 'Le compte Mastodon doit être une adresse https://…',
            'logo_url.url' => 'Le logo doit être une adresse d’image http:// ou https://.',
            'favicon_url.url' => 'Le favicon doit être une adresse d’image http:// ou https://.',
            'donation_url.url' => 'La page de don doit être une adresse http:// ou https://.',
            'subscription_url.url' => 'La page d’abonnement doit être une adresse http:// ou https://.',
            'newsletter_url.url' => 'L’adresse d’inscription à l’infolettre doit commencer par http:// ou https://.',
        ]);

        // Même chemin que le serveur MCP : règles communes et journal des modifications (ADR 014).
        $editor->update($media, [
            'description' => $data['description'] ?? null,
            'mastodon_url' => $data['mastodon_url'] ?? null,
            // Une adresse par ligne ; MediaEditor vérifie chacune et retire les doublons.
            'social_links' => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ($data['social_links'] ?? '')) ?: []), static fn (string $l): bool => $l !== '')),
            'donation_url' => $data['donation_url'] ?? null,
            'subscription_url' => $data['subscription_url'] ?? null,
            'logo_url' => $data['logo_url'] ?? null,
            'favicon_url' => $data['favicon_url'] ?? null,
            'newsletter_url' => $data['newsletter_url'] ?? null,
            'team_note' => $data['team_note'] ?? null,
            'outreach_note' => $data['outreach_note'] ?? null,
            'contact_url' => $data['contact_url'] ?? null,
            'last_contacted_at' => $data['last_contacted_at'] ?? null,
            'independence_status' => $data['independence_status'] ?? null,
            'independence_checked_at' => $data['independence_checked_at'] ?? null,
            'reviewed_at' => $data['reviewed_at'] ?? null,
            // Codes séparés par des virgules, des espaces ou des retours à la ligne ; MediaEditor vérifie chacun (ADR 037).
            'subdivisions' => preg_split('/[\s,;]+/u', (string) ($data['subdivisions'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        ]);
        if ($request->boolean('exclude')) {
            $editor->exclude($media, (string) $data['excluded_reason']);
        } else {
            $editor->reinstate($media);
        }

        return redirect()->to(url()->previous().'#media-'.$media->id)->with('status', "{$media->name} : enregistré.");
    }

    /** Ajoute un média à la main : il entre « pas encore repris » jusqu'à ce que son flux soit lu. */
    public function store(Request $request, MediaEditor $editor): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'website_url' => ['required', 'string', 'max:2048'],
            'country' => ['required', 'string', 'max:3'],
            'feed_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $media = $editor->create([
            'name' => $data['name'],
            'website_url' => $data['website_url'],
            'country' => $data['country'],
            'feeds' => ($data['feed_url'] ?? '') === '' ? [] : [['url' => $data['feed_url']]],
        ]);

        return redirect()->to(route('admin.follow-up', ['statut' => 'tous']).'#media-'.$media->id)
            ->with('status', "{$media->name} : ajouté. Réglez ses thèmes et sa région dans « Médias ».");
    }
}
