<?php

declare(strict_types=1);

namespace App\Domain\Feeds;

use RuntimeException;

/** Le corps reçu n'est pas un flux lisible (page HTML, corps vide, XML cassé). */
final class InvalidFeedException extends RuntimeException {}
