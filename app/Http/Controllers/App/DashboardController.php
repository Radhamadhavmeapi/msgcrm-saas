<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\KeywordRule;
use App\Models\MessageTemplate;
use App\Models\NumberAutomation;
use App\Models\WaNumber;
use App\Support\AppVersion;
use App\Support\Branding\Brand;
use App\Support\DashboardStats;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current): Response
    {
        $workspace = $current->get();
        $stats = DashboardStats::for($workspace);

        return Inertia::render('dashboard', [
            ...$stats,
            // Onboarding checklist from real data; hidden once done or dismissed.
            'checklist' => ($request->user()->onboarding['checklist_hidden'] ?? false) ? [] : [
                ['key' => 'connect_number', 'done' => WaNumber::exists(), 'href' => '/numbers?connect=1'],
                ['key' => 'import_contacts', 'done' => Contact::exists(), 'href' => '/contacts/import'],
                ['key' => 'create_template', 'done' => MessageTemplate::exists(), 'href' => '/templates/create'],
                ['key' => 'first_campaign', 'done' => Campaign::exists(), 'href' => '/campaigns/create'],
                ['key' => 'auto_reply', 'done' => KeywordRule::exists() || NumberAutomation::exists(), 'href' => '/automation'],
                ['key' => 'invite_team', 'done' => $workspace->users()->count() > 1, 'href' => '/settings/members'],
            ],
            'downNumbers' => WaNumber::downBanner(),
            'tourDone' => (bool) ($request->user()->onboarding['tour_done'] ?? false),
            'getApp' => $this->getApp($request),
        ]);
    }

    /**
     * "Get the app" card: null inside the Android app or once dismissed. The APK is MsgCRM-branded, so white-label
     * brands only offer the home-screen app (their own name and icon).
     *
     * @return array{android: array{url: string, version: string, size: int|null}|null, pageUrl: string}|null
     */
    private function getApp(Request $request): ?array
    {
        if (AppVersion::fromRequest($request) || in_array('get-app', (array) ($request->user()->onboarding['dismissed_banners'] ?? []), true)) {
            return null;
        }
        $release = app(Brand::class)->isPlatform() ? AppRelease::latestPublished() : null;

        return [
            'android' => $release ? ['url' => $release->downloadUrl(), 'version' => $release->version_name, 'size' => $release->apk_size] : null,
            'pageUrl' => url('/app'),
        ];
    }
}
