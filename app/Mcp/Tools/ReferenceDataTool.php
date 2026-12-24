<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Classification\Dictionary;
use App\Domain\Media\MediaDirectory;
use App\Domain\Media\MediaSettings;
use App\Domain\Media\Subdivisions;
use App\Enums\PaywallStatus;
use App\Models\Organization;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('reference-data')]
#[Description('Valeurs permises : thèmes (identifiant et libellé), régions, zones des médias locaux par pays (départements, provinces, cantons), pays, organisations dont des médias sont membres, formats de flux, statuts payants, nombre de thèmes par défaut par média. À lire avant de créer ou de régler un média.')]
#[IsReadOnly]
final class ReferenceDataTool extends AdminTool
{
    public function handle(Request $request, Dictionary $dictionary): Response
    {
        return $this->json([
            'themes' => $dictionary->themeLabels(),
            'max_default_themes' => MediaSettings::MAX_THEMES,
            'regions' => (array) config('lacrue.regions'),
            // Zones des médias locaux (ADR 037), par pays : code ISO 3166-2 => nom.
            'subdivisions' => collect(app(Subdivisions::class)->all())->groupBy('country', preserveKeys: true)->map(fn ($zones) => $zones->map(fn (array $z): string => str_ends_with($z['label'], '('.$z['type'].')') ? $z['label'] : $z['label'].' ('.$z['type'].')')->all())->all(),
            'countries' => (array) config('lacrue.country_labels'),
            // Organisations dont des médias sont membres (ADR 050), avec le nombre de médias de chacune.
            'organizations' => Organization::query()->withCount('media')->orderBy('name')->get()->map(fn (Organization $o): array => ['slug' => $o->slug, 'name' => $o->name, 'website_url' => $o->website_url, 'media' => (int) $o->getAttribute('media_count')])->all(),
            'feed_formats' => MediaDirectory::FORMAT_LABELS,
            'paywall_statuses' => array_map(fn (PaywallStatus $s): string => $s->value, PaywallStatus::cases()),
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
