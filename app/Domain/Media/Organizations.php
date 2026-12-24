<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Domain\Admin\AdminJournal;
use App\Models\Media;
use App\Models\Organization;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Organisations dont les médias sont membres (ADR 050) : retrouver, créer, modifier, rattacher.
 * Partagé par l'administration, le serveur MCP et l'import. Un nom se reconnaît à son slug :
 * « coop-medias » et « Coop-médias » désignent la même organisation.
 */
final class Organizations
{
    /** Organisations par média, au plus. */
    public const MAX = 20;

    /** Sépare les noms dans la colonne « reseau » de medias.csv ; interdit dans un nom. */
    public const SEPARATOR = ';';

    public function __construct(private readonly AdminJournal $journal) {}

    /** @return array<string, string> slug => nom, par ordre alphabétique */
    public function labels(): array
    {
        return Organization::query()->get(['slug', 'name'])
            ->sortBy(fn (Organization $o): string => Str::slug($o->name))
            ->mapWithKeys(fn (Organization $o): array => [$o->slug => $o->name])->all();
    }

    /** Par slug ou par nom, sans tenir compte de la casse ni des accents. */
    public function find(string $value): ?Organization
    {
        $value = trim($value);
        $slug = self::slug($value);

        return Organization::query()->where('slug', $value)->first()
            ?? Organization::query()->orderBy('id')->get()->first(fn (Organization $o): bool => self::slug($o->name) === $slug)
            ?? Organization::query()->where('slug', $slug)->first();
    }

    /**
     * Identifiants des organisations nommées ; une organisation inconnue est refusée, pour ne pas
     * créer de doublon par une faute de frappe.
     *
     * @param  array<array-key, mixed>  $values  slugs ou noms
     * @return list<int>
     */
    public function resolve(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            $organization = is_string($value) && trim($value) !== '' ? $this->find($value) : null;
            if ($organization === null) {
                throw ValidationException::withMessages(['organizations' => 'Organisation inconnue : « '.(is_scalar($value) ? $value : '').' ». Créez-la d’abord. Organisations connues : '.(implode(', ', $this->labels()) ?: 'aucune').'.']);
            }
            $ids[$organization->id] = $organization->id;
        }

        return array_values($ids);
    }

    /**
     * Rattache le média à ces organisations, et à elles seules.
     *
     * @param  list<int>  $ids
     */
    public function sync(Media $media, array $ids): void
    {
        $media->organizations()->sync($ids);
        $media->unsetRelation('organizations');
        MediaDirectory::forgetCache();
    }

    /**
     * Import du fichier : les organisations absentes de la base sont créées, sans passer par le journal,
     * comme les médias importés.
     *
     * @param  list<string>  $names
     */
    public function attachByName(Media $media, array $names): void
    {
        $this->sync($media, array_values(array_unique(array_map(fn (string $name): int => ($this->find($name) ?? $this->insert($this->validate(['name' => $name], null)))->id, $names))));
    }

    /** @param  array<string, mixed>  $data  name, website_url */
    public function create(array $data): Organization
    {
        $organization = $this->insert($this->validate($data, null));
        $this->journal->record('organization.create', 'organization', $organization->id, $organization->name, [], $this->snapshot($organization));

        return $organization;
    }

    /**
     * Le slug ne change pas avec le nom : les adresses filtrées de l'annuaire restent valables.
     *
     * @param  array<string, mixed>  $changes  name, website_url ; seuls les champs donnés changent
     */
    public function update(Organization $organization, array $changes): Organization
    {
        $valid = $this->validate($changes, $organization);
        $before = $this->snapshot($organization);
        $organization->fill($valid)->save();
        $this->journal->record('organization.update', 'organization', $organization->id, $organization->name, $before, $this->snapshot($organization));

        return $organization;
    }

    /**
     * Noms contenus dans une cellule de la colonne « reseau » : « Coop-médias ; Spiil ».
     *
     * @return list<string>
     */
    public static function split(string $cell): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(self::SEPARATOR, $cell)), static fn (string $n): bool => $n !== '')));
    }

    /** @param  array<string, mixed>  $valid  sortie de validate() */
    private function insert(array $valid): Organization
    {
        $slug = $base = self::slug((string) $valid['name']);
        // Le slug d'une organisation renommée peut occuper la place : on numérote.
        for ($i = 2; Organization::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return Organization::create(['slug' => $slug, ...$valid]);
    }

    private static function slug(string $name): string
    {
        return Str::slug($name) ?: 'organisation-'.substr(hash('sha256', $name), 0, 8);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data, ?Organization $current): array
    {
        $data = array_map(static fn (mixed $v): mixed => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, array_intersect_key($data, ['name' => true, 'website_url' => true]));
        $valid = Validator::make($data, [
            'name' => [...($current === null ? [] : ['sometimes']), 'required', 'string', 'max:100', 'not_regex:/'.self::SEPARATOR.'/'],
            'website_url' => ['nullable', 'url:http,https', 'max:2048'],
        ], [
            'name.required' => 'Le nom de l’organisation est obligatoire.',
            'name.max' => 'Le nom de l’organisation tient en 100 caractères au plus.',
            'name.not_regex' => 'Le nom de l’organisation ne peut pas contenir de point-virgule.',
            'website_url.url' => 'Le site de l’organisation doit être une adresse http:// ou https://.',
        ])->validate();

        if (isset($valid['name'])) {
            $slug = self::slug((string) $valid['name']);
            $taken = Organization::query()->when($current !== null, fn ($q) => $q->whereKeyNot($current?->id))->get()
                ->contains(fn (Organization $o): bool => self::slug($o->name) === $slug);
            if ($taken) {
                throw ValidationException::withMessages(['name' => 'Cette organisation existe déjà.']);
            }
        }

        return $valid;
    }

    /** @return array<string, mixed> */
    private function snapshot(Organization $organization): array
    {
        return ['name' => $organization->name, 'website_url' => $organization->website_url];
    }
}
