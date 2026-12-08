<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Dismiss (×) on any banner, for this user only. Banner ids carry the incident ("numdown:12:<since>",
 * "pa:<alert id>", …), so a new incident of the same issue shows again; resolved issues clear themselves.
 * Dismissing never turns off notices (Settings → Notifications does).
 */
class BannerController extends Controller
{
    public const KEY = 'dismissed_banners';

    public function dismiss(Request $request): RedirectResponse
    {
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9:_\-.+]+$/']])['id'];
        $u = $request->user();
        $o = (array) ($u->onboarding ?? []);
        $o[self::KEY] = array_slice(array_values(array_unique([...(array) ($o[self::KEY] ?? []), $id])), -200);
        $u->forceFill(['onboarding' => $o])->save();

        return back();
    }

    /** @return list<string> */
    public static function dismissed(?User $u): array
    {
        return $u ? array_values((array) (($u->onboarding ?? [])[self::KEY] ?? [])) : [];
    }
}
