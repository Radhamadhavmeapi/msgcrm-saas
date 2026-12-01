<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('msgsaas.locales')))],
        ]);

        $request->user()?->forceFill(['locale' => $data['locale']])->save();

        return back()->withCookie(cookie()->forever('locale', $data['locale']));
    }
}
