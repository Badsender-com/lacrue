<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Domain\Classification\Dictionary;
use App\Domain\Media\MediaDirectory;
use App\Domain\Media\MediaSettings;
use App\Enums\PaywallStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('reference-data')]
#[Description('Valeurs permises : thèmes (identifiant et libellé), régions, pays, formats de flux, statuts payants, nombre de thèmes par défaut par média. À lire avant de créer ou de régler un média.')]
#[IsReadOnly]
final class ReferenceDataTool extends AdminTool
{
    public function handle(Request $request, Dictionary $dictionary): Response
    {
        return $this->json([
            'themes' => $dictionary->themeLabels(),
            'max_default_themes' => MediaSettings::MAX_THEMES,
            'regions' => (array) config('lacrue.regions'),
            'countries' => (array) config('lacrue.country_labels'),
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
