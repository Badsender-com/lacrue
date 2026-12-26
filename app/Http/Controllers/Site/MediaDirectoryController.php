<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Classification\Dictionary;
use App\Domain\Feeds\Diagnostic\Diagnostic;
use App\Domain\Feeds\Diagnostic\DiagnosticLevel;
use App\Domain\Feeds\Diagnostic\DiagnosticPresenter;
use App\Domain\Feeds\Diagnostic\MediaDiagnostic;
use App\Domain\Feeds\Diagnostic\QualityScore;
use App\Domain\Images\ImageLibrary;
use App\Domain\Images\ImagePurpose;
use App\Domain\Media\DirectoryEntry;
use App\Domain\Media\DirectoryFilters;
use App\Domain\Media\DirectoryQuestions;
use App\Domain\Media\DirectoryStructuredData;
use App\Domain\Media\MediaDirectory;
use App\Domain\Media\MediaName;
use App\Domain\Media\MediaStructuredData;
use App\Domain\Media\SocialLinks;
use App\Domain\Media\Subdivisions;
use App\Domain\Reports\MediaReports;
use App\Enums\ContentFormat;
use App\Enums\FollowStatus;
use App\Enums\MappingStatus;
use App\Http\Controllers\Controller;
use App\Models\CategoryMapping;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Pages publiques : la liste des médias et la fiche de chacun (T31). */
final class MediaDirectoryController extends Controller
{
    public function index(Request $request, MediaDirectory $directory, Dictionary $dictionary): View
    {
        $themes = $dictionary->themeLabels();
        $regions = (array) config('lacrue.regions');

        // Les entrées coûtent cher : elles sont gardées en cache, vidé après chaque collecte et à chaque
        // fiche modifiée (MediaDirectory::forgetCache). Seuls les médias repris y sont (ADR 051).
        // Rangées en tableaux : le cache ne désérialise aucun objet (config cache.serializable_classes).
        /** @var list<array<string, mixed>> $cached */
        $cached = Cache::remember(MediaDirectory::CACHE_KEY, MediaDirectory::CACHE_SECONDS, static fn (): array => array_map(
            static fn (DirectoryEntry $e): array => $e->toArray(),
            $directory->entries($directory->all(), $themes, $regions),
        ));
        $entries = array_map(DirectoryEntry::fromArray(...), $cached);
        // Organisations qui ont au moins un média dans la liste (ADR 050), par ordre alphabétique.
        $organizations = [];
        foreach ($entries as $entry) {
            $organizations += $entry->organizations;
        }
        uasort($organizations, static fn (string $a, string $b): int => strcmp(DirectoryEntry::fold($a), DirectoryEntry::fold($b)));
        // Seuls les thèmes, formats et zones présents dans la liste sont proposés au filtre.
        $usedThemes = $usedFormats = $usedAreas = [];
        foreach ($entries as $entry) {
            $usedThemes += array_fill_keys(array_keys($entry->themes), true);
            $usedFormats += array_fill_keys(array_keys($entry->formats), true);
            $usedAreas += array_fill_keys($entry->areas(), true);
        }
        $areaOptions = self::areaOptions($usedAreas);

        $filters = DirectoryFilters::fromInput(
            $request->query(),
            array_keys($themes),
            array_keys(MediaDirectory::FORMAT_LABELS),
            array_merge([], ...array_map(static fn (array $group): array => array_map(strval(...), array_keys($group)), array_values($areaOptions))),
            array_map(strval(...), array_keys($organizations)),
        );

        $visible = array_filter($entries, $filters->matches(...));
        $included = count($entries);

        // Référencement (T44) : une seule adresse pour la page, quels que soient les filtres.
        $siteUrl = rtrim((string) config('app.url'), '/');
        $canonical = $siteUrl.'/medias';
        $title = 'Annuaire des médias indépendants et alternatifs';
        $description = 'Liste de '.$included.' médias indépendants et alternatifs francophones : presse locale, enquête, écologie, social. Pour chacun, sa fiche, son infolettre et son flux RSS.';
        $questions = DirectoryQuestions::all();

        return view('public.medias.index', [
            'seo' => ['title' => $title, 'description' => $description, 'canonical' => $canonical],
            'questions' => $questions,
            'structuredData' => DirectoryStructuredData::build($entries, $questions, $canonical, $title, $description, (string) config('lacrue.instance_name'), $siteUrl.'/'),
            'entries' => $entries,
            'visible' => array_fill_keys(array_map(static fn ($e): int => $e->id, $visible), true),
            'filters' => $filters,
            'themeOptions' => array_intersect_key($themes, $usedThemes),
            'formatOptions' => array_intersect_key(MediaDirectory::FORMAT_LABELS, $usedFormats),
            'areaOptions' => $areaOptions,
            'organizationOptions' => $organizations,
            'counts' => [
                'included' => $included,
                'visible' => count($visible),
            ],
        ]);
    }

    /**
     * Zones proposées au filtre, rangées par pays (ordre alphabétique des pays, ADR 048), puis par nom :
     * régions françaises, provinces, cantons, régions du Québec. Seulement celles d'un média de la liste.
     *
     * @param  array<string, true>  $used  zones des médias de la liste
     * @return array<string, array<string, string>> pays => (zone => nom)
     */
    private static function areaOptions(array $used): array
    {
        $labels = (array) config('lacrue.country_labels');
        $groups = [];
        foreach (app(Subdivisions::class)->areasByCountry() as $country => $areas) {
            $options = array_intersect_key(array_map(static fn (array $a): string => $a['label'], $areas), $used);
            if ($options !== []) {
                asort($options, SORT_LOCALE_STRING);
                $groups[(string) ($labels[$country] ?? $country)] = $options;
            }
        }
        uksort($groups, strcoll(...));

        return $groups;
    }

    public function show(Media $media, MediaDiagnostic $mediaDiagnostic, DiagnosticPresenter $presenter, Dictionary $dictionary, QualityScore $quality, MediaReports $reports, ImageLibrary $images): View
    {
        // Un média écarté par l'équipe n'a pas de fiche publique (ADR 041).
        abort_if($media->follow_status === FollowStatus::Excluded, 404);

        $media->load(['feeds', 'organizations', 'themes' => fn ($q) => $q->orderBy('rank')]);
        $themeLabels = $dictionary->themeLabels();

        // Chaque flux a son diagnostic ; le média prend celui de son meilleur flux (MediaDiagnostic).
        $perFeed = $mediaDiagnostic->perFeed($media);
        $best = $mediaDiagnostic->best($perFeed, $media);
        $diagnostic = $best['diagnostic'];
        $score = $quality->score($diagnostic);

        $feedBlocks = [];
        foreach ($perFeed as $row) {
            $feed = $row['feed'];
            $label = self::feedLabel($feed->default_format, $feed->url);
            $feedScore = $quality->score($row['diagnostic']);
            $feedBlocks[] = [
                'id' => $feed->id,
                'url' => $feed->url,
                'webUrl' => DirectoryEntry::webUrl($feed->url),
                'label' => $label,
                'active' => (bool) $feed->is_active,
                'isBest' => $best['feed']?->id === $feed->id,
                'status' => $presenter->status($row['diagnostic']),
                'statusKey' => $row['diagnostic']->status->value,
                'score' => $feedScore,
                'criteria' => $this->groupCriteria($row['diagnostic'], $presenter),
            ];
        }

        $grid = [];
        foreach (QualityScore::WEIGHTS as $key => $points) {
            $grid[] = ['label' => (string) __("diagnostic.criteria.{$key}.label"), 'points' => $points];
        }

        // Logo servi par l'instance (ADR 019) : sans copie, pas de logo, jamais l'adresse du média.
        $logoPath = $images->pagePath($media->logo_url, ImagePurpose::Logo);
        $socials = SocialLinks::forDisplay($media->mastodon_url, $media->social_links);
        $siteUrl = rtrim((string) config('app.url'), '/');

        return view('public.medias.show', [
            'media' => $media,
            'logoPath' => $logoPath,
            'socials' => $socials,
            'nameOf' => MediaName::of($media->name),
            'nameTo' => MediaName::to($media->name),
            'structuredData' => MediaStructuredData::build(
                $media->name,
                $siteUrl.'/medias/'.$media->slug,
                $media->website_url,
                $media->description,
                $logoPath === null ? null : $siteUrl.$logoPath,
                array_column($socials, 'url'),
                (string) config('lacrue.instance_name'),
                $siteUrl.'/',
            ),
            'score' => $score,
            'scoreLabel' => $quality->label($score),
            'grid' => $grid,
            'improveShare' => (int) round(QualityScore::IMPROVE_SHARE * 100),
            'blockingCap' => QualityScore::BLOCKING_CAP,
            'feeds' => MediaDirectory::publicFeeds($media)->map(fn ($f): array => [
                'url' => $f->url,
                'label' => self::feedLabel($f->default_format ?? ($f->outside_letters ? ContentFormat::Podcast : null), $f->url),
                'inactiveSince' => MediaDirectory::inactiveSince($f),
            ])->all(),
            'feedBlocks' => $feedBlocks,
            // Flux hors lettres (ADR 035) : listés pour suivre le média, mais pas notés.
            'outsideLetters' => $media->feeds->filter(fn ($f): bool => $f->is_active && $f->outside_letters)->count(),
            'diagnostic' => $diagnostic,
            'status' => $presenter->status($diagnostic),
            'criteria' => $this->groupCriteria($diagnostic, $presenter),
            'levels' => [DiagnosticLevel::Blocking, DiagnosticLevel::Improve, DiagnosticLevel::Info, DiagnosticLevel::Good],
            'themes' => $media->themes->map(fn ($t) => $themeLabels[$t->theme] ?? $t->theme)->all(),
            'region' => $media->region === null ? null : ((array) config('lacrue.regions'))[$media->region] ?? null,
            'zones' => app(Subdivisions::class)->labels($media->subdivisions),
            'recentCount' => $media->articles()->where('first_seen_at', '>=', now()->subDays(30))->whereNull('withdrawn_at')->count(),
            'mappings' => $this->mappings($media, $themeLabels),
            'contact' => (string) config('lacrue.contact_email'),
            // Rapport mensuel (T38) : seulement pour un média repris dans les lettres.
            'monthlyReport' => $media->follow_status === FollowStatus::Included ? $reports->forMedia($media->id, now()) : null,
        ]);
    }

    /** @return Collection<array-key, Collection<int, array{key: string, level: string, level_label: string, label: string, text: string, advice: string}>> critères par niveau, les plus graves d’abord */
    private function groupCriteria(Diagnostic $diagnostic, DiagnosticPresenter $presenter): Collection
    {
        return collect($diagnostic->criteria)
            ->sortBy(fn ($c) => $c->level->rank())
            ->map(fn ($c) => $presenter->criterion($c))
            ->groupBy('level');
    }

    /**
     * Règles de rangement par catégorie de ce média, publiques (sans le nom de qui les a décidées) :
     * validées d'abord, puis hors sélection (ADR 027), puis ignorées, puis en attente ; les plus fréquentes d'abord.
     *
     * @param  array<string, string>  $themeLabels
     * @return list<array{value: string, state: string, theme: ?string, articles: int}>
     */
    private function mappings(Media $media, array $themeLabels): array
    {
        $order = [MappingStatus::Validated->value => 0, MappingStatus::Excluded->value => 1, MappingStatus::Rejected->value => 2, MappingStatus::Proposed->value => 3];

        return CategoryMapping::query()
            ->where('media_id', $media->id)
            ->get(['value', 'normalized_value', 'theme', 'status', 'articles_count'])
            ->sortBy([fn ($a, $b) => $order[$a->status->value] <=> $order[$b->status->value], ['articles_count', 'desc']])
            ->map(fn (CategoryMapping $m): array => [
                'value' => $m->value ?? $m->normalized_value,
                'state' => $m->status->value,
                'theme' => $m->status === MappingStatus::Validated && $m->theme !== null ? ($themeLabels[$m->theme] ?? $m->theme) : null,
                'articles' => $m->articles_count,
            ])
            ->values()
            ->all();
    }

    /** « Articles », « Podcast », « Vidéo · YouTube »… : la sorte du flux, et la plateforme quand elle est connue. */
    private static function feedLabel(?ContentFormat $format, string $url): string
    {
        $label = MediaDirectory::FORMAT_LABELS[($format ?? ContentFormat::Article)->value];
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $platform = match (true) {
            $host === 'youtube.com' || str_ends_with($host, '.youtube.com') => 'YouTube',
            str_ends_with($host, 'substack.com') => 'Substack',
            default => null,
        };

        return $platform === null ? $label : "{$label} · {$platform}";
    }
}
