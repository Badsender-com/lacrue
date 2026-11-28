<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Selection\RuleFacts;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/** Page « La règle » (T32) : comment les articles sont choisis, chiffres tirés du code. */
final class RuleController extends Controller
{
    public function __invoke(RuleFacts $facts): View
    {
        return view('public.rule', ['f' => $facts->all()]);
    }
}
