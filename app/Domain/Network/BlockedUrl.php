<?php

declare(strict_types=1);

namespace App\Domain\Network;

use RuntimeException;

/** Adresse refusée par le garde-fou des requêtes sortantes ; le message est montrable tel quel. */
final class BlockedUrl extends RuntimeException {}
