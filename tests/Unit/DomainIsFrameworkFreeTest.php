<?php

declare(strict_types=1);

arch('le cœur métier ne dépend pas des contrôleurs')
    ->expect('App\Domain')
    ->not->toUse('App\Http');
