<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Retour anonyme d'un testeur (T27) : ni adresse email, ni adresse IP, ni lien avec un abonné.
 *
 * @property string|null $relevance yes, partly, no
 * @property string|null $misfiled
 * @property string|null $comment
 * @property Carbon $created_at
 */
class Feedback extends Model
{
    public const RELEVANCE = ['yes' => 'Oui', 'partly' => 'En partie', 'no' => 'Non'];

    public const UPDATED_AT = null;

    protected $table = 'feedback';

    protected $guarded = ['id'];
}
