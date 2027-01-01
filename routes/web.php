<?php

use App\Http\Controllers\App\Ai\AiController;
use App\Http\Controllers\App\Automation\AutomationController;
use App\Http\Controllers\App\Automation\FlowController;
use App\Http\Controllers\App\BillingController;
use App\Http\Controllers\App\Channels\ChannelController;
use App\Http\Controllers\App\Contacts\ContactActivityController;
use App\Http\Controllers\App\Contacts\ContactController;
use App\Http\Controllers\App\Contacts\ContactImportController;
use App\Http\Controllers\App\Contacts\ContactSettingsController;
use App\Http\Controllers\App\Contacts\SegmentController;
use App\Http\Controllers\App\Crm\CompanyController;
use App\Http\Controllers\App\Crm\ContactDealController;
use App\Http\Controllers\App\Crm\DealController;
use App\Http\Controllers\App\Crm\PipelineController;
use App\Http\Controllers\App\Crm\PipelineSettingsController;
use App\Http\Controllers\App\Crm\ProductController;
use App\Http\Controllers\App\Crm\SavedViewController;
use App\Http\Controllers\App\Crm\TaskController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\DeveloperController;
use App\Http\Controllers\App\DeveloperToolsController;
use App\Http\Controllers\App\Groups\GroupController;
use App\Http\Controllers\App\IntegrationController;
use App\Http\Controllers\App\Library\GalleryController;
use App\Http\Controllers\App\Library\MediaController;
use App\Http\Controllers\App\Library\TemplateController;
use App\Http\Controllers\App\Links\LinkController;
use App\Http\Controllers\App\Messaging\CampaignController;
use App\Http\Controllers\App\Messaging\InboxController;
use App\Http\Controllers\App\Messaging\MessageHelperController;
use App\Http\Controllers\App\Messaging\QuickSendController;
use App\Http\Controllers\App\Messaging\StickerController;
use App\Http\Controllers\App\NumberController;
use App\Http\Controllers\App\NumberToolsController;
use App\Http\Controllers\App\ReportController;
use App\Http\Controllers\App\SupportController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\Auth\AccountCheckController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\JourneyUnsubscribeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PartnerFallbackController;
use App\Http\Controllers\PublicDocsController;
use App\Http\Controllers\PublicLinkController;
use App\Http\Controllers\Settings\BusinessDetailsController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\Settings\SafetySettingsController;
use App\Http\Controllers\Settings\SendingSafetyController;
use App\Http\Controllers\Settings\WhatsAppSettingsController;
use App\Http\Controllers\Settings\WorkspaceSettingsController;
use App\Http\Controllers\WhatsNewController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('manifest.webmanifest', ManifestController::class)->name('manifest');

Route::redirect('/', '/dashboard')->name('home');

Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

// Invitation links work for guests too (they log in or sign up, then come back).
Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');

// Public click-to-chat, widget script and chat forms (work order §13): no login.
// Public docs (no login): help centre + API reference, English / Hindi (?lang=hi).
// Partner fallback login on the platform domain (custom domain sleeping): /p/<slug> remembers the partner's brand.
Route::get('p/-/clear', [PartnerFallbackController::class, 'clear'])->name('partner.fallback.clear');
Route::get('p/{slug}', [PartnerFallbackController::class, 'show'])->where('slug', '[a-z0-9-]{1,63}')->middleware('throttle:60,1')->name('partner.fallback');
Route::get('docs', [PublicDocsController::class, 'index'])->name('docs');
Route::get('docs/api', [PublicDocsController::class, 'api'])->name('docs.api');
Route::get('docs/search', [PublicDocsController::class, 'search'])->middleware('throttle:60,1')->name('docs.search');
Route::post('docs/feedback', [PublicDocsController::class, 'feedback'])->middleware('throttle:20,1')->name('docs.feedback');
Route::get('docs/{article}', [PublicDocsController::class, 'article'])->where('article', '[a-z0-9-]{2,60}')->name('docs.article');
// Android app: download page + APK (public).
Route::get('app', [AppDownloadController::class, 'page'])->name('app.download');
Route::get('app/download/{code?}', [AppDownloadController::class, 'apk'])->where('code', '[0-9]{1,10}(\.apk)?')->middleware('throttle:30,1')->name('app.apk');
Route::get('sitemap.xml', [PublicDocsController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [PublicDocsController::class, 'robots'])->name('robots');

Route::get('c/{slug}', [PublicLinkController::class, 'redirect'])->where('slug', '[a-z0-9-]{3,40}')->middleware('throttle:120,1')->name('public.link');
Route::get('w/{key}.js', [PublicLinkController::class, 'widget'])->where('key', '[a-z0-9]{20}')->middleware('throttle:300,1')->name('public.widget');
Route::get('f/{slug}', [PublicLinkController::class, 'form'])->where('slug', '[a-z0-9-]{3,40}')->middleware('throttle:120,1')->name('public.form');
Route::post('f/{slug}', [PublicLinkController::class, 'submit'])->where('slug', '[a-z0-9-]{3,40}')->middleware('throttle:10,1')->name('public.form.submit');

// Customer-journey e-mail unsubscribe (signed link in every journey e-mail; GET asks, POST unsubscribes).
Route::get('u/journey/{person}', [JourneyUnsubscribeController::class, 'show'])->whereNumber('person')->middleware(['signed', 'throttle:30,1'])->name('journey.unsubscribe');
Route::post('u/journey/{person}', [JourneyUnsubscribeController::class, 'store'])->whereNumber('person')->middleware(['signed', 'throttle:30,1'])->name('journey.unsubscribe.store');

// Engine media download: signed, expiring URL; no session (work order §4).
Route::get('internal/media/{media}', [MediaController::class, 'engine'])->whereNumber('media')->middleware(['signed', 'throttle:120,1'])->name('media.engine');

// Email verification needs a real click: the emailed link (GET) only shows a confirm page; its POST verifies.
// Registered here, after Fortify, so these replace Fortify's GET-verifies route of the same name.
Route::middleware(['auth', 'signed', 'throttle:6,1'])->group(function () {
    Route::get('email/verify/{id}/{hash}', [AccountCheckController::class, 'showConfirm'])->name('verification.verify');
    Route::post('email/verify/{id}/{hash}', [AccountCheckController::class, 'confirm'])->name('verification.confirm');
});
// The human check (Turnstile) for accounts that have not passed it yet: needed to connect numbers, send and use the API.
Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::get('security-check', [AccountCheckController::class, 'showCheck'])->name('security-check.show');
    Route::post('security-check', [AccountCheckController::class, 'check'])->name('security-check.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->name('invitations.accept');

    Route::get('workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('workspaces/{workspace}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
    Route::post('workspaces/{workspace}/leave', [WorkspaceController::class, 'leave'])->name('workspaces.leave');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('exports', [ExportController::class, 'index'])->name('exports.index');
    Route::get('whats-new', WhatsNewController::class)->name('whats-new');
    Route::get('exports/{export}/download', [ExportController::class, 'download'])->whereNumber('export')->name('exports.download');
    Route::post('notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read-one');
    Route::delete('notifications/{id}', [NotificationController::class, 'destroy'])->whereUuid('id')->name('notifications.destroy');
    Route::delete('notifications', [NotificationController::class, 'clear'])->name('notifications.clear');
    Route::post('banners/dismiss', [BannerController::class, 'dismiss'])->name('banners.dismiss');

    // Customer app: needs an active current workspace.
    Route::middleware('workspace')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('settings/workspace', [WorkspaceSettingsController::class, 'edit'])->name('workspace.edit');
        Route::patch('settings/workspace', [WorkspaceSettingsController::class, 'update'])->name('workspace.update');

        Route::get('settings/business', [BusinessDetailsController::class, 'edit'])->name('business.edit');
        Route::patch('settings/business', [BusinessDetailsController::class, 'update'])->name('business.update');
        Route::get('settings/whatsapp', [WhatsAppSettingsController::class, 'edit'])->name('whatsapp-settings.edit');
        Route::put('settings/whatsapp', [WhatsAppSettingsController::class, 'update'])->name('whatsapp-settings.update');
        Route::get('settings/safety', [SafetySettingsController::class, 'edit'])->name('safety-settings.edit');
        Route::put('settings/safety', [SafetySettingsController::class, 'update'])->name('safety-settings.update');
        Route::put('settings/sending-safety', [SendingSafetyController::class, 'update'])->name('sending-safety.update');
        Route::put('numbers/{number}/sending-safety', [SendingSafetyController::class, 'updateNumber'])->whereNumber('number')->name('numbers.sending-safety');

        // Shared message box: variables, preview, sample contacts (never sends).
        Route::get('messaging/variables', [MessageHelperController::class, 'catalog'])->name('messaging.variables');
        Route::post('messaging/preview', [MessageHelperController::class, 'preview'])->middleware('throttle:120,1')->name('messaging.preview');
        Route::get('messaging/sample-contacts', [MessageHelperController::class, 'contacts'])->name('messaging.sample-contacts');

        Route::get('settings/members', [MemberController::class, 'index'])->name('members.index');
        Route::patch('settings/members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('settings/members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::put('settings/roles', [MemberController::class, 'roles'])->name('roles.update');
        Route::put('settings/members/{member}/access', [MemberController::class, 'access'])->name('members.access');
        Route::put('settings/team', [MemberController::class, 'team'])->name('team.update');
        Route::post('settings/branches', [MemberController::class, 'storeBranch'])->name('branches.store');
        Route::put('settings/branches/{branch}', [MemberController::class, 'updateBranch'])->whereNumber('branch')->name('branches.update');
        Route::delete('settings/branches/{branch}', [MemberController::class, 'destroyBranch'])->whereNumber('branch')->name('branches.destroy');
        Route::post('settings/invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:20,1')->name('invitations.store');
        Route::delete('settings/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

        Route::get('numbers', [NumberController::class, 'index'])->name('numbers.index');
        Route::post('numbers', [NumberController::class, 'store'])->middleware('throttle:20,1')->name('numbers.store');
        Route::get('numbers/{number}', [NumberController::class, 'show'])->whereNumber('number')->name('numbers.show');
        Route::patch('numbers/{number}', [NumberController::class, 'update'])->whereNumber('number')->name('numbers.update');
        Route::put('numbers/{number}/routing', [NumberController::class, 'routing'])->whereNumber('number')->name('numbers.routing');
        Route::post('numbers/{number}/connect', [NumberController::class, 'connect'])->whereNumber('number')->middleware('throttle:20,1')->name('numbers.connect');
        Route::post('numbers/{number}/pause', [NumberController::class, 'pause'])->whereNumber('number')->middleware('throttle:20,1')->name('numbers.pause');
        Route::post('numbers/{number}/safety-resume', [NumberController::class, 'safetyResume'])->whereNumber('number')->middleware('throttle:20,1')->name('numbers.safety-resume');
        Route::post('numbers/{number}/reconnect', [NumberController::class, 'reconnect'])->whereNumber('number')->name('numbers.reconnect');
        Route::post('numbers/{number}/logout', [NumberController::class, 'logout'])->whereNumber('number')->name('numbers.logout');
        Route::delete('numbers/{number}', [NumberController::class, 'destroy'])->whereNumber('number')->name('numbers.destroy');
        Route::get('numbers/{number}/tools', [NumberToolsController::class, 'show'])->whereNumber('number')->name('numbers.tools');
        Route::post('numbers/{number}/profile', [NumberToolsController::class, 'updateProfile'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.profile');
        Route::post('numbers/{number}/status-posts', [NumberToolsController::class, 'storeStatus'])->whereNumber('number')->middleware('throttle:20,1')->name('numbers.status-posts');
        Route::post('numbers/{number}/status-posts/{post}/cancel', [NumberToolsController::class, 'cancelStatus'])->whereNumber(['number', 'post'])->name('numbers.status-posts.cancel');
        Route::post('numbers/{number}/block', [NumberToolsController::class, 'block'])->whereNumber('number')->middleware('throttle:30,1')->name('numbers.block');
        Route::get('numbers/{number}/export', [NumberToolsController::class, 'export'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.export');
        Route::post('warmups', [NumberToolsController::class, 'startWarmup'])->name('warmups.store');
        Route::post('warmups/{warmup}/toggle', [NumberToolsController::class, 'toggleWarmup'])->whereNumber('warmup')->name('warmups.toggle');
        Route::post('numbers/{number}/test-message', [NumberController::class, 'testMessage'])->whereNumber('number')->middleware('throttle:10,1')->name('numbers.test-message');

        // Contacts CRM (work order §3)
        // CRM: pipelines & deals (plan feature "CRM pipeline"), products, reports.
        Route::middleware('plan-feature:crm_pipeline')->group(function () {
            Route::get('pipeline', [PipelineController::class, 'board'])->name('pipeline');
            Route::get('pipeline/list', [PipelineController::class, 'list'])->name('pipeline.list');
            Route::get('pipeline/export', [PipelineController::class, 'export'])->middleware('throttle:10,1')->name('pipeline.export');
            Route::get('pipeline/reports', [PipelineController::class, 'reports'])->name('pipeline.reports');
            Route::get('pipeline/products', [ProductController::class, 'index'])->name('products.index');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::put('products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('products.destroy');
            Route::get('pipeline/settings', [PipelineSettingsController::class, 'show'])->name('pipelines.settings');
            Route::post('pipelines', [PipelineSettingsController::class, 'store'])->name('pipelines.store');
            Route::put('pipelines/{pipeline}', [PipelineSettingsController::class, 'update'])->whereNumber('pipeline')->name('pipelines.update');
            Route::delete('pipelines/{pipeline}', [PipelineSettingsController::class, 'destroy'])->whereNumber('pipeline')->name('pipelines.destroy');
            Route::put('crm/settings', [PipelineSettingsController::class, 'settings'])->name('crm.settings');

            Route::post('deals', [DealController::class, 'store'])->middleware('throttle:120,1')->name('deals.store');
            Route::post('deals/bulk', [PipelineController::class, 'bulk'])->name('deals.bulk');
            Route::get('deals/add', [ContactDealController::class, 'options'])->name('deals.add.options');
            Route::post('deals/add', [ContactDealController::class, 'store'])->middleware('throttle:60,1')->name('deals.add');
            Route::get('deals/{deal}/panel', [DealController::class, 'panel'])->whereNumber('deal')->name('deals.panel');
            Route::get('deals/{deal}', [DealController::class, 'show'])->whereNumber('deal')->name('deals.show');
            Route::patch('deals/{deal}', [DealController::class, 'update'])->whereNumber('deal')->name('deals.update');
            Route::delete('deals/{deal}', [DealController::class, 'destroy'])->whereNumber('deal')->name('deals.destroy');
            Route::post('deals/{deal}/move', [DealController::class, 'move'])->whereNumber('deal')->name('deals.move');
            Route::put('deals/{deal}/items', [DealController::class, 'items'])->whereNumber('deal')->name('deals.items');
            Route::post('deals/{deal}/notes', [DealController::class, 'note'])->whereNumber('deal')->name('deals.notes');
            Route::post('deals/{deal}/tasks', [DealController::class, 'task'])->whereNumber('deal')->name('deals.tasks');
            Route::post('deals/{deal}/files', [DealController::class, 'file'])->whereNumber('deal')->name('deals.files');
            Route::delete('deals/{deal}/files/{file}', [DealController::class, 'removeFile'])->whereNumber(['deal', 'file'])->name('deals.files.destroy');
            Route::post('deals/{deal}/payments', [DealController::class, 'payment'])->whereNumber('deal')->name('deals.payments');
            Route::get('deals/{deal}/quotation', [DealController::class, 'quotation'])->whereNumber('deal')->name('deals.quotation');
            Route::post('deals/{deal}/quotation/send', [DealController::class, 'sendQuotation'])->whereNumber('deal')->middleware('throttle:20,1')->name('deals.quotation.send');
        });

        // CRM: tasks ("My tasks"), companies, saved views.
        Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
        Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->whereNumber('task')->name('tasks.update');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->whereNumber('task')->name('tasks.destroy');
        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::post('companies/link', [CompanyController::class, 'link'])->name('companies.link');
        Route::put('companies/{company}', [CompanyController::class, 'update'])->whereNumber('company')->name('companies.update');
        Route::delete('companies/{company}', [CompanyController::class, 'destroy'])->whereNumber('company')->name('companies.destroy');
        Route::post('saved-views', [SavedViewController::class, 'store'])->name('saved-views.store');
        Route::delete('saved-views/{view}', [SavedViewController::class, 'destroy'])->whereNumber('view')->name('saved-views.destroy');

        Route::prefix('contacts')->name('contacts.')->group(function () {
            Route::get('/', [ContactController::class, 'index'])->name('index');
            Route::post('/', [ContactController::class, 'store'])->middleware('throttle:120,1')->name('store');
            Route::get('pipeline', [ContactController::class, 'pipeline'])->name('pipeline');
            Route::get('panel', [ContactController::class, 'panel'])->name('panel');
            Route::post('bulk', [ContactController::class, 'bulk'])->middleware('throttle:60,1')->name('bulk');
            Route::get('duplicates', [ContactController::class, 'duplicates'])->name('duplicates');
            Route::post('merge', [ContactController::class, 'merge'])->name('merge');
            Route::get('export', [ContactController::class, 'export'])->middleware('throttle:10,1')->name('export');

            Route::get('import', [ContactImportController::class, 'index'])->name('import');
            Route::get('import/sample', [ContactImportController::class, 'sample'])->name('import.sample');
            Route::post('import', [ContactImportController::class, 'upload'])->middleware('throttle:20,1')->name('import.upload');
            Route::get('import/{import}', [ContactImportController::class, 'show'])->whereNumber('import')->name('import.show');
            Route::post('import/{import}/start', [ContactImportController::class, 'start'])->whereNumber('import')->name('import.start');
            Route::get('import/{import}/errors', [ContactImportController::class, 'errors'])->whereNumber('import')->name('import.errors');

            Route::get('segments', [SegmentController::class, 'index'])->name('segments');
            Route::post('segments', [SegmentController::class, 'store'])->name('segments.store');
            Route::patch('segments/{segment}', [SegmentController::class, 'update'])->whereNumber('segment')->name('segments.update');
            Route::delete('segments/{segment}', [SegmentController::class, 'destroy'])->whereNumber('segment')->name('segments.destroy');
            Route::post('segments/{segment}/remove', [SegmentController::class, 'detach'])->whereNumber('segment')->name('segments.detach');

            Route::get('settings/{tab?}', [ContactSettingsController::class, 'show'])->name('settings');
            Route::post('fields', [ContactSettingsController::class, 'storeField'])->name('fields.store');
            Route::patch('fields/{field}', [ContactSettingsController::class, 'updateField'])->whereNumber('field')->name('fields.update');
            Route::delete('fields/{field}', [ContactSettingsController::class, 'destroyField'])->whereNumber('field')->name('fields.destroy');
            Route::post('tags', [ContactSettingsController::class, 'storeTag'])->name('tags.store');
            Route::patch('tags/{tag}', [ContactSettingsController::class, 'updateTag'])->whereNumber('tag')->name('tags.update');
            Route::delete('tags/{tag}', [ContactSettingsController::class, 'destroyTag'])->whereNumber('tag')->name('tags.destroy');
            Route::put('stages', [ContactSettingsController::class, 'saveStages'])->name('stages.save');

            Route::get('{contact}', [ContactController::class, 'show'])->whereNumber('contact')->name('show');
            Route::patch('{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('update');
            Route::delete('{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->name('destroy');
            Route::patch('{contact}/crm', [ContactController::class, 'inline'])->whereNumber('contact')->name('inline');
            Route::post('{contact}/stage', [ContactController::class, 'stage'])->whereNumber('contact')->name('stage');
            Route::post('{contact}/opt', [ContactController::class, 'opt'])->whereNumber('contact')->name('opt');
            Route::post('{contact}/notes', [ContactActivityController::class, 'storeNote'])->whereNumber('contact')->name('notes.store');
            Route::delete('{contact}/notes/{note}', [ContactActivityController::class, 'destroyNote'])->whereNumber(['contact', 'note'])->name('notes.destroy');
            Route::post('{contact}/tasks', [ContactActivityController::class, 'storeTask'])->whereNumber('contact')->name('tasks.store');
            Route::patch('{contact}/tasks/{task}', [ContactActivityController::class, 'toggleTask'])->whereNumber(['contact', 'task'])->name('tasks.toggle');
            Route::delete('{contact}/tasks/{task}', [ContactActivityController::class, 'destroyTask'])->whereNumber(['contact', 'task'])->name('tasks.destroy');
        });

        // Templates & media (work order §4)
        Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::get('templates/create', [TemplateController::class, 'create'])->name('templates.create');
        Route::get('templates/gallery', [GalleryController::class, 'index'])->name('templates.gallery');
        Route::post('templates/gallery/{item}/use', [GalleryController::class, 'useTemplate'])->whereNumber('item')->name('templates.gallery.use');
        Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::get('templates/{template}/edit', [TemplateController::class, 'edit'])->whereNumber('template')->name('templates.edit');
        Route::patch('templates/{template}', [TemplateController::class, 'update'])->whereNumber('template')->name('templates.update');
        Route::post('templates/{template}/duplicate', [TemplateController::class, 'duplicate'])->whereNumber('template')->name('templates.duplicate');
        Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->whereNumber('template')->name('templates.destroy');

        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::get('media/picker', [MediaController::class, 'picker'])->name('media.picker');
        Route::post('media', [MediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');
        Route::get('media/{media}/file', [MediaController::class, 'file'])->whereNumber('media')->name('media.file');
        Route::patch('media/{media}', [MediaController::class, 'update'])->whereNumber('media')->name('media.update');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->whereNumber('media')->name('media.destroy');
        Route::post('media/folders', [MediaController::class, 'storeFolder'])->name('media.folders.store');
        Route::delete('media/folders/{folder}', [MediaController::class, 'destroyFolder'])->whereNumber('folder')->name('media.folders.destroy');

        // Quick Send + Campaigns (work order §5, §6)
        Route::get('quick-send', [QuickSendController::class, 'index'])->name('quick-send');
        Route::get('quick-send/contacts', [QuickSendController::class, 'contacts'])->name('quick-send.contacts');
        Route::post('quick-send', [QuickSendController::class, 'store'])->middleware('throttle:20,1')->name('quick-send.store');

        Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
        Route::get('campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
        Route::post('campaigns/estimate', [CampaignController::class, 'estimate'])->middleware('throttle:120,1')->name('campaigns.estimate');
        Route::post('campaigns', [CampaignController::class, 'store'])->middleware('throttle:20,1')->name('campaigns.store');
        Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->whereNumber('campaign')->name('campaigns.show');
        Route::post('campaigns/{campaign}/{action}', [CampaignController::class, 'action'])->whereNumber('campaign')->whereIn('action', ['pause', 'resume', 'cancel', 'retry'])->name('campaigns.action');
        Route::post('campaigns/{campaign}/resend-attachment', [CampaignController::class, 'resendAttachment'])->whereNumber('campaign')->name('campaigns.resend-attachment');
        Route::get('campaigns/{campaign}/export', [CampaignController::class, 'export'])->whereNumber('campaign')->name('campaigns.export');
        Route::delete('campaigns/{campaign}', [CampaignController::class, 'destroy'])->whereNumber('campaign')->name('campaigns.destroy');

        // Live Chat (work order §7)
        // Help → Contact support
        Route::get('support', [SupportController::class, 'index'])->name('support.index');
        Route::post('support', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
        Route::get('support/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
        Route::post('support/{ticket}/reply', [SupportController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:30,1')->name('support.reply');
        Route::post('support/{ticket}/close', [SupportController::class, 'close'])->whereNumber('ticket')->name('support.close');
        Route::get('support/{ticket}/messages/{message}/files/{index}', [SupportController::class, 'file'])->whereNumber(['ticket', 'message', 'index'])->name('support.file');

        Route::get('live-chat', [InboxController::class, 'index'])->name('inbox');
        Route::get('live-chat/stats', [InboxController::class, 'stats'])->name('inbox.stats');
        Route::get('live-chat/{conversation}/transcript', [InboxController::class, 'transcript'])->whereNumber('conversation')->middleware('throttle:20,1')->name('inbox.transcript');
        Route::get('live-chat/unread', [InboxController::class, 'unread'])->name('inbox.unread');
        Route::post('live-chat/bulk', [InboxController::class, 'bulk'])->name('inbox.bulk');
        Route::patch('live-chat/availability', [InboxController::class, 'availability'])->name('inbox.availability');
        Route::put('live-chat/members/{user}/hours', [InboxController::class, 'hours'])->whereNumber('user')->name('inbox.hours');
        Route::put('live-chat/settings', [InboxController::class, 'settings'])->name('inbox.settings');
        Route::post('live-chat/{conversation}/ai-suggest', [InboxController::class, 'aiSuggest'])->whereNumber('conversation')->middleware('throttle:30,1')->name('inbox.ai-suggest');
        Route::post('live-chat/{conversation}/translate', [InboxController::class, 'translate'])->whereNumber('conversation')->middleware('throttle:60,1')->name('inbox.translate');
        Route::get('live-chat/{conversation}/messages', [InboxController::class, 'messages'])->whereNumber('conversation')->name('inbox.messages');
        Route::post('live-chat/{conversation}/messages', [InboxController::class, 'send'])->whereNumber('conversation')->middleware('throttle:60,1')->name('inbox.send');
        Route::post('live-chat/{conversation}/read', [InboxController::class, 'read'])->whereNumber('conversation')->name('inbox.read');
        Route::get('live-chat/stickers', [StickerController::class, 'index'])->name('inbox.stickers.index');
        Route::post('live-chat/stickers', [StickerController::class, 'store'])->middleware('throttle:20,1')->name('inbox.stickers.store');
        Route::patch('live-chat/stickers/{sticker}', [StickerController::class, 'update'])->whereNumber('sticker')->name('inbox.stickers.update');
        Route::delete('live-chat/stickers/{sticker}', [StickerController::class, 'destroy'])->whereNumber('sticker')->name('inbox.stickers.destroy');
        Route::post('live-chat/{conversation}/messages/{message}/react', [InboxController::class, 'react'])->whereNumber(['conversation', 'message'])->middleware('throttle:60,1')->name('inbox.react');
        Route::post('live-chat/{conversation}/messages/{message}/star', [InboxController::class, 'star'])->whereNumber(['conversation', 'message'])->name('inbox.star');
        Route::post('live-chat/{conversation}/messages/{message}/hide', [InboxController::class, 'hide'])->whereNumber(['conversation', 'message'])->name('inbox.hide');
        Route::post('live-chat/{conversation}/messages/{message}/forward', [InboxController::class, 'forward'])->whereNumber(['conversation', 'message'])->middleware('throttle:20,1')->name('inbox.forward');
        Route::post('live-chat/{conversation}/typing', [InboxController::class, 'typing'])->whereNumber('conversation')->middleware('throttle:30,1')->name('inbox.typing');
        Route::patch('live-chat/{conversation}', [InboxController::class, 'update'])->whereNumber('conversation')->name('inbox.update');
        Route::post('live-chat/{conversation}/notes', [InboxController::class, 'note'])->whereNumber('conversation')->name('inbox.note');
        Route::post('live-chat/identity', [InboxController::class, 'identity'])->middleware('throttle:60,1')->name('inbox.identity');
        Route::get('live-chat/contacts/{contact}/photo', [InboxController::class, 'contactPhoto'])->whereNumber('contact')->name('inbox.contact-photo');
        Route::get('live-chat/contact/{contact}', [InboxController::class, 'forContact'])->whereNumber('contact')->name('inbox.contact');
        Route::post('live-chat/start/{contact}', [InboxController::class, 'start'])->whereNumber('contact')->name('inbox.start');
        Route::post('live-chat/labels', [InboxController::class, 'storeLabel'])->name('inbox.labels.store');
        Route::delete('live-chat/labels/{label}', [InboxController::class, 'destroyLabel'])->whereNumber('label')->name('inbox.labels.destroy');
        Route::post('live-chat/quick-replies', [InboxController::class, 'storeQuickReply'])->name('inbox.quick-replies.store');
        Route::delete('live-chat/quick-replies/{reply}', [InboxController::class, 'destroyQuickReply'])->whereNumber('reply')->name('inbox.quick-replies.destroy');

        // Automation (work order §8)
        Route::get('automation/{tab?}', [AutomationController::class, 'index'])->whereIn('tab', ['keywords', 'welcome', 'schedules', 'flows', 'recipes', 'replies', 'scheduled', 'greetings'])->name('automation');
        Route::post('automation/rules/reorder', [AutomationController::class, 'reorderRules'])->name('automation.rules.reorder');
        Route::post('automation/rules/{rule}/duplicate', [AutomationController::class, 'duplicateRule'])->whereNumber('rule')->name('automation.rules.duplicate');
        Route::post('automation/test', [AutomationController::class, 'test'])->middleware('throttle:60,1')->name('automation.test');
        Route::post('automation/rules', [AutomationController::class, 'saveRule'])->name('automation.rules.store');
        Route::put('automation/rules/{rule}', [AutomationController::class, 'saveRule'])->whereNumber('rule')->name('automation.rules.update');
        Route::post('automation/rules/{rule}/toggle', [AutomationController::class, 'toggleRule'])->whereNumber('rule')->name('automation.rules.toggle');
        Route::delete('automation/rules/{rule}', [AutomationController::class, 'destroyRule'])->whereNumber('rule')->name('automation.rules.destroy');
        Route::put('automation/numbers/{number}', [AutomationController::class, 'saveNumber'])->whereNumber('number')->name('automation.numbers.save');
        Route::post('automation/scheduled', [AutomationController::class, 'saveScheduled'])->name('automation.scheduled.store');
        Route::put('automation/scheduled/{scheduled}', [AutomationController::class, 'saveScheduled'])->whereNumber('scheduled')->name('automation.scheduled.update');
        Route::post('automation/scheduled/{scheduled}/toggle', [AutomationController::class, 'scheduledStatus'])->whereNumber('scheduled')->name('automation.scheduled.toggle');
        Route::delete('automation/scheduled/{scheduled}', [AutomationController::class, 'destroyScheduled'])->whereNumber('scheduled')->name('automation.scheduled.destroy');
        Route::post('automation/greetings', [AutomationController::class, 'saveGreeting'])->name('automation.greetings.store');
        Route::put('automation/greetings/{greeting}', [AutomationController::class, 'saveGreeting'])->whereNumber('greeting')->name('automation.greetings.update');
        Route::delete('automation/greetings/{greeting}', [AutomationController::class, 'destroyGreeting'])->whereNumber('greeting')->name('automation.greetings.destroy');

        // Chatbot & Flow Builder (work order §9)
        Route::get('flows', [FlowController::class, 'index'])->name('flows.index');
        Route::post('flows', [FlowController::class, 'store'])->name('flows.store');
        Route::post('flows/gallery/{item}/use', [GalleryController::class, 'useFlow'])->whereNumber('item')->name('flows.gallery.use');
        Route::get('flows/{flow}', [FlowController::class, 'edit'])->whereNumber('flow')->name('flows.edit');
        Route::patch('flows/{flow}', [FlowController::class, 'update'])->whereNumber('flow')->middleware('throttle:120,1')->name('flows.update');
        Route::post('flows/{flow}/publish', [FlowController::class, 'publish'])->whereNumber('flow')->name('flows.publish');
        Route::post('flows/{flow}/status', [FlowController::class, 'status'])->whereNumber('flow')->name('flows.status');
        Route::post('flows/{flow}/versions/{version}', [FlowController::class, 'restore'])->whereNumber(['flow', 'version'])->name('flows.restore');
        Route::post('flows/{flow}/simulate', [FlowController::class, 'simulate'])->whereNumber('flow')->middleware('throttle:120,1')->name('flows.simulate');
        Route::post('flows/{flow}/duplicate', [FlowController::class, 'duplicate'])->whereNumber('flow')->name('flows.duplicate');
        Route::delete('flows/{flow}', [FlowController::class, 'destroy'])->whereNumber('flow')->name('flows.destroy');

        // AI (work order §10)
        Route::get('ai', [AiController::class, 'index'])->name('ai');
        Route::post('ai/knowledge', [AiController::class, 'storeSource'])->middleware('throttle:30,1')->name('ai.knowledge.store');
        Route::post('ai/knowledge/{source}/retry', [AiController::class, 'retrySource'])->whereNumber('source')->name('ai.knowledge.retry');
        Route::delete('ai/knowledge/{source}', [AiController::class, 'destroySource'])->whereNumber('source')->name('ai.knowledge.destroy');
        Route::post('ai/test', [AiController::class, 'test'])->middleware('throttle:20,1')->name('ai.test');
        Route::post('ai/assist', [AiController::class, 'assist'])->middleware('throttle:30,1')->name('ai.assist');
        Route::post('contacts/{contact}/ai-summary', [AiController::class, 'summary'])->whereNumber('contact')->middleware('throttle:20,1')->name('ai.summary');

        // Group tools (work order §11)
        Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
        Route::post('groups/sync/{number}', [GroupController::class, 'sync'])->whereNumber('number')->middleware('throttle:10,1')->name('groups.sync');
        Route::get('groups/{group}', [GroupController::class, 'show'])->whereNumber('group')->middleware('throttle:30,1')->name('groups.show');
        Route::post('groups/{group}/import', [GroupController::class, 'importMembers'])->whereNumber('group')->name('groups.import');
        Route::get('groups/{group}/export', [GroupController::class, 'exportMembers'])->whereNumber('group')->middleware('throttle:10,1')->name('groups.export');
        Route::get('groups/export-all', [GroupController::class, 'exportAllMembers'])->middleware('throttle:5,1')->name('groups.export-all');
        Route::post('groups', [GroupController::class, 'create'])->middleware('throttle:5,1')->name('groups.create');
        Route::patch('groups/{group}', [GroupController::class, 'update'])->whereNumber('group')->name('groups.update');
        Route::post('groups/{group}/participants', [GroupController::class, 'addParticipants'])->whereNumber('group')->middleware('throttle:10,1')->name('groups.participants');
        Route::post('groups/{group}/invite-reset', [GroupController::class, 'resetInvite'])->whereNumber('group')->name('groups.invite-reset');
        Route::patch('groups/{group}/automation', [GroupController::class, 'automation'])->whereNumber('group')->name('groups.automation');
        Route::post('groups/{group}/member', [GroupController::class, 'member'])->whereNumber('group')->middleware('throttle:30,1')->name('groups.member');
        Route::post('groups/{group}/settings', [GroupController::class, 'settings'])->whereNumber('group')->middleware('throttle:20,1')->name('groups.settings');
        Route::get('groups/{group}/analytics', [GroupController::class, 'analytics'])->whereNumber('group')->name('groups.analytics');
        Route::patch('groups/limits/{number}', [GroupController::class, 'limits'])->whereNumber('number')->name('groups.limits');
        Route::post('group-posts', [GroupController::class, 'storePost'])->name('group-posts.store');

        // WhatsApp Channels (what WhatsApp Web supports: no follower lists)
        Route::get('channels', [ChannelController::class, 'index'])->name('channels.index');
        Route::post('channels', [ChannelController::class, 'store'])->middleware('throttle:5,1')->name('channels.store');
        Route::post('channels/link', [ChannelController::class, 'link'])->middleware('throttle:10,1')->name('channels.link');
        Route::post('channels/{channel}/refresh', [ChannelController::class, 'refresh'])->whereNumber('channel')->middleware('throttle:20,1')->name('channels.refresh');
        Route::patch('channels/{channel}', [ChannelController::class, 'update'])->whereNumber('channel')->name('channels.update');
        Route::delete('channels/{channel}', [ChannelController::class, 'destroy'])->whereNumber('channel')->name('channels.destroy');
        Route::get('channels/{channel}/reactions', [ChannelController::class, 'reactions'])->whereNumber('channel')->middleware('throttle:30,1')->name('channels.reactions');
        Route::post('channel-posts', [ChannelController::class, 'storePost'])->name('channel-posts.store');
        Route::post('channel-posts/{post}/cancel', [ChannelController::class, 'cancelPost'])->whereNumber('post')->name('channel-posts.cancel');
        Route::post('group-posts/{post}/cancel', [GroupController::class, 'cancelPost'])->whereNumber('post')->name('group-posts.cancel');

        // Links, QR & widgets (work order §13)
        Route::get('links/{tab?}', [LinkController::class, 'index'])->whereIn('tab', ['links', 'qr', 'widgets', 'forms'])->name('links');
        Route::post('chat-links', [LinkController::class, 'saveLink'])->name('chat-links.store');
        Route::put('chat-links/{link}', [LinkController::class, 'saveLink'])->whereNumber('link')->name('chat-links.update');
        Route::delete('chat-links/{link}', [LinkController::class, 'destroyLink'])->whereNumber('link')->name('chat-links.destroy');
        Route::post('chat-widgets', [LinkController::class, 'saveWidget'])->name('chat-widgets.store');
        Route::put('chat-widgets/{widget}', [LinkController::class, 'saveWidget'])->whereNumber('widget')->name('chat-widgets.update');
        Route::delete('chat-widgets/{widget}', [LinkController::class, 'destroyWidget'])->whereNumber('widget')->name('chat-widgets.destroy');
        Route::post('chat-forms', [LinkController::class, 'saveForm'])->name('chat-forms.store');
        Route::put('chat-forms/{form}', [LinkController::class, 'saveForm'])->whereNumber('form')->name('chat-forms.update');
        Route::delete('chat-forms/{form}', [LinkController::class, 'destroyForm'])->whereNumber('form')->name('chat-forms.destroy');

        // Developer API & webhooks (work order §14)
        Route::get('developer/{tab?}', [DeveloperController::class, 'index'])->whereIn('tab', ['keys', 'playground', 'logs', 'webhooks', 'tester', 'docs'])->name('developer');
        Route::post('developer/playground', [DeveloperToolsController::class, 'playground'])->middleware('throttle:60,1')->name('developer.playground');
        Route::post('developer/webhooks/test', [DeveloperToolsController::class, 'testWebhook'])->middleware('throttle:20,1')->name('developer.webhooks.test');
        Route::post('developer/keys', [DeveloperController::class, 'storeKey'])->middleware('throttle:20,1')->name('developer.keys.store');
        Route::post('developer/keys/{key}/revoke', [DeveloperController::class, 'revokeKey'])->whereNumber('key')->name('developer.keys.revoke');
        Route::post('developer/webhooks', [DeveloperController::class, 'storeEndpoint'])->name('developer.webhooks.store');
        Route::put('developer/webhooks/{endpoint}', [DeveloperController::class, 'storeEndpoint'])->whereNumber('endpoint')->name('developer.webhooks.update');
        Route::delete('developer/webhooks/{endpoint}', [DeveloperController::class, 'destroyEndpoint'])->whereNumber('endpoint')->name('developer.webhooks.destroy');
        Route::post('developer/webhooks/{endpoint}/ping', [DeveloperController::class, 'ping'])->whereNumber('endpoint')->middleware('throttle:10,1')->name('developer.webhooks.ping');
        Route::post('developer/deliveries/{delivery}/replay', [DeveloperController::class, 'replay'])->whereNumber('delivery')->name('developer.deliveries.replay');

        // Integrations (work order §15)
        Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations');
        Route::post('integrations', [IntegrationController::class, 'store'])->name('integrations.store');
        Route::put('integrations/{integration}', [IntegrationController::class, 'store'])->whereNumber('integration')->name('integrations.update');
        Route::delete('integrations/{integration}', [IntegrationController::class, 'destroy'])->whereNumber('integration')->name('integrations.destroy');

        // Reports (work order §18)
        Route::get('reports', [ReportController::class, 'index'])->name('reports');
        Route::get('reports/export/pdf', [ReportController::class, 'pdf'])->middleware('throttle:10,1')->name('reports.pdf');
        Route::get('reports/export/{section}', [ReportController::class, 'csv'])->middleware('throttle:30,1')->name('reports.csv');

        // Billing (work order §16)
        Route::get('billing', [BillingController::class, 'index'])->name('billing');
        Route::post('billing/quote', [BillingController::class, 'quote'])->middleware('throttle:60,1')->name('billing.quote');
        Route::post('billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:20,1')->name('billing.checkout');
        Route::post('billing/payments/{payment}/razorpay', [BillingController::class, 'razorpayReturn'])->whereNumber('payment')->name('billing.razorpay');
        Route::post('billing/payments/{payment}/proof', [BillingController::class, 'submitProof'])->whereNumber('payment')->middleware('throttle:20,1')->name('billing.proof');
        Route::post('billing/payments/{payment}/cancel', [BillingController::class, 'cancel'])->whereNumber('payment')->name('billing.cancel');
        Route::post('billing/downgrade', [BillingController::class, 'downgrade'])->name('billing.downgrade');
        Route::put('billing/profile', [BillingController::class, 'profile'])->name('billing.profile');
        Route::get('billing/invoices/{invoice}', [BillingController::class, 'invoice'])->whereNumber('invoice')->name('billing.invoice');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/reseller.php';
require __DIR__.'/admin.php';
