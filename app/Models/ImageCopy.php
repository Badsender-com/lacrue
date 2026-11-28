<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Images\ImageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Copie allégée d'une image d'article ou d'un logo de média (T39, ADR 019). Clé : SHA-256 de
 * l'adresse d'origine. Sans contenu : essai en échec (raison dans failure).
 *
 * @property string $hash
 * @property string $source_url
 * @property string|null $mime_type
 * @property int|null $width
 * @property int|null $height
 * @property int|null $size
 * @property string|null $content base64
 * @property int $attempts
 * @property string|null $failure
 * @property Carbon|null $attempted_at
 * @property Carbon|null $last_used_at
 */
class ImageCopy extends Model
{
    protected $table = 'image_copies';

    protected $primaryKey = 'hash';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /** Le contenu n'apparaît jamais dans une sérialisation (journal, réponse JSON). */
    protected $hidden = ['content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size' => 'integer',
            'attempts' => 'integer',
            'attempted_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function type(): ?ImageType
    {
        return $this->mime_type === null ? null : ImageType::tryFrom($this->mime_type);
    }

    public function isCopied(): bool
    {
        return $this->content !== null && $this->type() !== null;
    }

    public function bytes(): string
    {
        return (string) base64_decode((string) $this->content, true);
    }
}
