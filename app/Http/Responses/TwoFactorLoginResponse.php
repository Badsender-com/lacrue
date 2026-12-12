<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Domain\Admin\TrustedBrowsers;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Http\Responses\TwoFactorLoginResponse as FortifyResponse;
use Symfony\Component\HttpFoundation\Response;

/** Second facteur réussi : si la case est cochée, ce navigateur devient de confiance (ADR 039). */
final class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function __construct(private readonly TrustedBrowsers $browsers) {}

    /** @param  Request  $request */
    public function toResponse($request): Response
    {
        $response = (new FortifyResponse)->toResponse($request);
        $user = $request->user();
        if ($user instanceof User && $this->browsers->enabled() && $request->boolean('trust_browser')) {
            $response->headers->setCookie($this->browsers->trust($user, $request->userAgent()));
        }

        return $response;
    }
}
