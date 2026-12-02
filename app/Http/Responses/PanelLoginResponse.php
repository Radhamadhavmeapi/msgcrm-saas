<?php

namespace App\Http\Responses;

use App\Support\Panels\Panels;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Symfony\Component\HttpFoundation\Response;

/** After login: the page the user was trying to open, else the panel they were last in. */
class PanelLoginResponse implements LoginResponse, TwoFactorLoginResponse
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        return redirect()->intended(Panels::home($request->user()));
    }
}
