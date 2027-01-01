<?php

use App\Http\Controllers\Admin\AbuseController;
use App\Http\Controllers\Admin\AdminAlertController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AppReleaseController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\EpisodeController;
use App\Http\Controllers\Admin\FollowupController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\HelpCentreController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\MarketingLeadController;
use App\Http\Controllers\Admin\NumberController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PartnerController;
use App\Http\Controllers\Admin\PartnerPlanController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ResellerController;
use App\Http\Controllers\Admin\RevenueController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\SystemActionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Admin panel: super admins, and sub-admins per module (EnsureSuperAdmin). AdminSecurity applies the IP allowlist and "force 2FA for admins".
Route::middleware(['auth', 'verified', 'super-admin', 'not-impersonating', 'admin-security'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');
    Route::get('search', SearchController::class)->middleware('throttle:120,1,admin-search')->name('search');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::post('users/bulk', [UserController::class, 'bulk'])->name('users.bulk');
    Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
    Route::post('users/{user}/verify-email', [UserController::class, 'verify'])->name('users.verify');
    Route::post('users/{user}/password', [UserController::class, 'setPassword'])->name('users.password');
    Route::post('users/{user}/send-reset', [UserController::class, 'sendReset'])->middleware('throttle:10,1')->name('users.send-reset');
    Route::post('users/{user}/reset-2fa', [UserController::class, 'resetTwoFactor'])->name('users.reset-2fa');
    Route::post('users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
    Route::post('users/{user}/unsuspend', [UserController::class, 'unsuspend'])->name('users.unsuspend');
    Route::post('users/{user}/impersonate', [ImpersonationController::class, 'start'])->name('users.impersonate');
    Route::post('users/{user}/sessions/{session}/revoke', [UserController::class, 'revokeSession'])->whereNumber(['user', 'session'])->name('users.sessions.revoke');
    Route::post('users/{user}/sessions/revoke-all', [UserController::class, 'revokeAllSessions'])->whereNumber('user')->name('users.sessions.revoke-all');
    Route::post('users/{user}/notes', [UserController::class, 'storeNote'])->whereNumber('user')->name('users.notes.store');
    Route::delete('users/{user}/notes/{note}', [UserController::class, 'destroyNote'])->whereNumber(['user', 'note'])->name('users.notes.destroy');
    Route::put('users/{user}/tags', [UserController::class, 'tags'])->whereNumber('user')->name('users.tags');
    // Super admin only (see AdminPermissions::SUPER_ONLY / ROUTES).
    Route::post('users/{user}/platform-role', [RoleController::class, 'platformRole'])->whereNumber('user')->name('users.platform-role');
    Route::post('users/{user}/reseller', [RoleController::class, 'makeReseller'])->whereNumber('user')->name('users.reseller');
    Route::delete('users/{user}/reseller', [RoleController::class, 'revokeReseller'])->whereNumber('user')->name('users.reseller.revoke');
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('roles/{adminRole}', [RoleController::class, 'update'])->whereNumber('adminRole')->name('roles.update');
    Route::delete('roles/{adminRole}', [RoleController::class, 'destroy'])->whereNumber('adminRole')->name('roles.destroy');

    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces/bulk', [WorkspaceController::class, 'bulk'])->name('workspaces.bulk');
    Route::get('workspaces/{workspace}', [WorkspaceController::class, 'show'])->whereNumber('workspace')->name('workspaces.show');
    Route::put('workspaces/{workspace}/overrides', [WorkspaceController::class, 'overrides'])->whereNumber('workspace')->name('workspaces.overrides');
    Route::post('workspaces/{workspace}/sending', [WorkspaceController::class, 'sending'])->whereNumber('workspace')->name('workspaces.sending');
    Route::post('workspaces/{workspace}/throttle', [WorkspaceController::class, 'throttle'])->whereNumber('workspace')->name('workspaces.throttle');
    Route::post('workspaces/{workspace}/wallet', [WorkspaceController::class, 'wallet'])->whereNumber('workspace')->name('workspaces.wallet');
    Route::post('workspaces/{workspace}/notes', [WorkspaceController::class, 'storeNote'])->whereNumber('workspace')->name('workspaces.notes.store');
    Route::delete('workspaces/{workspace}/notes/{note}', [WorkspaceController::class, 'destroyNote'])->whereNumber(['workspace', 'note'])->name('workspaces.notes.destroy');
    Route::patch('workspaces/{workspace}/plan', [WorkspaceController::class, 'updatePlan'])->name('workspaces.plan');
    Route::post('workspaces/{workspace}/suspend', [WorkspaceController::class, 'suspend'])->name('workspaces.suspend');
    Route::post('workspaces/{workspace}/activate', [WorkspaceController::class, 'activate'])->name('workspaces.activate');

    Route::get('resellers', [ResellerController::class, 'index'])->name('resellers.index');
    Route::get('resellers/create', [ResellerController::class, 'create'])->name('resellers.create');
    Route::post('resellers', [ResellerController::class, 'store'])->name('resellers.store');
    Route::get('resellers/{reseller}/edit', [ResellerController::class, 'edit'])->name('resellers.edit');
    Route::patch('resellers/{reseller}', [ResellerController::class, 'update'])->name('resellers.update');
    Route::get('resellers/{reseller}', [ResellerController::class, 'show'])->whereNumber('reseller')->name('resellers.show');
    Route::post('resellers/{reseller}/ledger', [ResellerController::class, 'ledger'])->whereNumber('reseller')->name('resellers.ledger');
    Route::post('resellers/{reseller}/notes', [ResellerController::class, 'storeNote'])->whereNumber('reseller')->name('resellers.notes.store');
    Route::delete('resellers/{reseller}/notes/{note}', [ResellerController::class, 'destroyNote'])->whereNumber(['reseller', 'note'])->name('resellers.notes.destroy');
    Route::post('resellers/{reseller}/suspend', [ResellerController::class, 'suspend'])->name('resellers.suspend');
    Route::post('resellers/{reseller}/activate', [ResellerController::class, 'activate'])->name('resellers.activate');

    Route::get('numbers', [NumberController::class, 'index'])->name('numbers.index');
    Route::get('abuse', [AbuseController::class, 'index'])->name('abuse.index');
    Route::post('abuse/{workspace}', [AbuseController::class, 'act'])->whereNumber('workspace')->name('abuse.act');
    Route::post('numbers/notify', [NumberController::class, 'notify'])->name('numbers.notify');
    Route::post('numbers/{number}/disconnect', [NumberController::class, 'disconnect'])->whereNumber('number')->name('numbers.disconnect');
    Route::post('users/{user}/wallet-credit', [UserController::class, 'walletCredit'])->name('users.wallet-credit');

    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
    Route::patch('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('payments/manual', [PaymentController::class, 'manual'])->name('payments.manual');
    Route::post('payments/{payment}/approve', [PaymentController::class, 'approve'])->whereNumber('payment')->name('payments.approve');
    Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->whereNumber('payment')->name('payments.reject');
    Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->whereNumber('payment')->name('payments.refund');
    Route::put('payments/{payment}', [PaymentController::class, 'update'])->whereNumber('payment')->name('payments.update');
    Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])->whereNumber('payment')->name('payments.destroy');
    Route::get('payments/{payment}/proof', [PaymentController::class, 'proof'])->whereNumber('payment')->name('payments.proof');
    Route::get('subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::post('subscriptions/bulk', [SubscriptionController::class, 'bulk'])->name('subscriptions.bulk');
    Route::get('revenue', [RevenueController::class, 'index'])->name('revenue.index');
    Route::get('revenue/export/{kind}', [RevenueController::class, 'export'])->where('kind', 'gst_summary|invoice_register')->middleware('throttle:10,1,admin-revenue-export')->name('revenue.export');
    Route::get('coupons', [CouponController::class, 'index'])->name('coupons.index');
    Route::post('coupons', [CouponController::class, 'store'])->name('coupons.store');
    Route::put('coupons/{coupon}', [CouponController::class, 'store'])->whereNumber('coupon')->name('coupons.update');
    Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])->whereNumber('coupon')->name('coupons.destroy');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->name('invoices.pdf');

    Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
    Route::post('gallery', [GalleryController::class, 'store'])->name('gallery.store');
    Route::post('gallery/sync', [GalleryController::class, 'sync'])->name('gallery.sync');
    Route::patch('gallery/{item}', [GalleryController::class, 'update'])->name('gallery.update');
    Route::delete('gallery/{item}', [GalleryController::class, 'destroy'])->name('gallery.destroy');
    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('tickets/{ticket}/reply', [TicketController::class, 'reply'])->whereNumber('ticket')->name('tickets.reply');
    Route::patch('tickets/{ticket}', [TicketController::class, 'update'])->whereNumber('ticket')->name('tickets.update');
    Route::get('tickets/{ticket}/messages/{message}/files/{index}', [TicketController::class, 'file'])->whereNumber(['ticket', 'message', 'index'])->name('tickets.file');
    Route::post('canned-replies', [TicketController::class, 'storeCanned'])->name('canned-replies.store');
    Route::delete('canned-replies/{reply}', [TicketController::class, 'destroyCanned'])->whereNumber('reply')->name('canned-replies.destroy');
    // Partner programme (App\Support\Partners).
    Route::get('partner-plans', [PartnerPlanController::class, 'index'])->name('partner-plans.index');
    Route::post('partner-plans', [PartnerPlanController::class, 'store'])->name('partner-plans.store');
    Route::put('partner-plans/settings', [PartnerPlanController::class, 'settings'])->name('partner-plans.settings');
    Route::put('partner-plans/{plan}', [PartnerPlanController::class, 'store'])->whereNumber('plan')->name('partner-plans.update');
    Route::delete('partner-plans/{plan}', [PartnerPlanController::class, 'destroy'])->whereNumber('plan')->name('partner-plans.destroy');
    Route::get('partners', [PartnerController::class, 'index'])->name('partners.index');
    Route::post('partners/{partner}/plan', [PartnerController::class, 'assignPlan'])->whereNumber('partner')->name('partners.plan');
    Route::post('partners/{partner}/waive', [PartnerController::class, 'waive'])->whereNumber('partner')->name('partners.waive');
    Route::post('partners/applications/{lead}/approve', [PartnerController::class, 'approve'])->whereNumber('lead')->name('partners.approve');
    Route::post('partners/applications/{lead}/reject', [PartnerController::class, 'reject'])->whereNumber('lead')->name('partners.reject');
    Route::delete('partners/applications/{lead}', [PartnerController::class, 'destroyApplication'])->whereNumber('lead')->name('partners.application.destroy');
    Route::post('partners/payouts/{payout}/paid', [PartnerController::class, 'payoutPaid'])->whereNumber('payout')->name('partners.payout.paid');
    Route::post('partners/payouts/{payout}/reject', [PartnerController::class, 'payoutReject'])->whereNumber('payout')->name('partners.payout.reject');
    Route::post('partners/tasks/{task}', [PartnerController::class, 'task'])->whereNumber('task')->name('partners.task');
    Route::put('partners/capacity', [PartnerController::class, 'capacity'])->name('partners.capacity');
    Route::post('partners/charges/{charge}/waive', [PartnerController::class, 'waiveCharge'])->whereNumber('charge')->name('partners.charge.waive');

    Route::get('marketing-leads', [MarketingLeadController::class, 'index'])->name('marketing-leads.index');
    Route::post('marketing-leads/{lead}/use-workspace', [MarketingLeadController::class, 'useWorkspace'])->whereNumber('lead')->name('marketing-leads.use-workspace');
    Route::get('marketing-leads/export', [MarketingLeadController::class, 'export'])->middleware('throttle:10,1,leads-export')->name('marketing-leads.export');
    Route::post('marketing-leads/events/{event}/retry', [MarketingLeadController::class, 'retry'])->whereNumber('event')->middleware('throttle:30,1,capi-retry')->name('marketing-leads.retry');

    Route::get('help-centre', [HelpCentreController::class, 'index'])->name('help-centre.index');
    Route::post('help-centre/preview', [HelpCentreController::class, 'preview'])->middleware('throttle:60,1')->name('help-centre.preview');
    Route::get('help-centre/{slug}', [HelpCentreController::class, 'edit'])->where('slug', '[a-z0-9-]{2,60}')->name('help-centre.edit');
    Route::put('help-centre/{slug}/{locale}', [HelpCentreController::class, 'update'])->where(['slug' => '[a-z0-9-]{2,60}', 'locale' => 'en|hi'])->name('help-centre.update');
    Route::delete('help-centre/{slug}/{locale}', [HelpCentreController::class, 'reset'])->where(['slug' => '[a-z0-9-]{2,60}', 'locale' => 'en|hi'])->name('help-centre.reset');

    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::patch('announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

    Route::redirect('settings', '/admin/settings/general')->name('settings');
    Route::get('settings/{tab}', [SettingsController::class, 'show'])->name('settings.show');
    Route::post('settings/push/generate', [SettingsController::class, 'generateVapid'])->name('settings.push-generate');
    Route::post('settings/email/test', [SettingsController::class, 'testMail'])->middleware('throttle:6,1')->name('settings.test-mail');
    Route::post('settings/marketing/clear-test-code', [SettingsController::class, 'clearCapiTestCode'])->name('settings.clear-capi-test-code');
    Route::post('settings/marketing/test-capi', [SettingsController::class, 'testCapi'])->middleware('throttle:5,1,capi-test')->name('settings.test-capi');
    Route::post('settings/templates/preview', [SettingsController::class, 'previewTemplate'])->name('settings.preview');
    Route::post('settings/{tab}', [SettingsController::class, 'update'])->name('settings.update');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('audit-logs/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1')->name('audit-logs.export');
    Route::get('system', SystemController::class)->name('system');
    // Follow-ups (Admin → Sales & growth → Follow-ups): direct leads and sign-ups only.
    Route::get('followups', [FollowupController::class, 'index'])->name('followups.index');
    Route::post('followups/sync', [FollowupController::class, 'sync'])->middleware('throttle:20,1')->name('followups.sync');
    Route::post('followups/bulk', [FollowupController::class, 'bulk'])->middleware('throttle:6,1,followups-bulk')->name('followups.bulk');
    Route::put('followups/templates/{stage}', [FollowupController::class, 'saveTemplate'])->where('stage', '[a-z_]+')->name('followups.templates.save');
    Route::delete('followups/templates/{stage}', [FollowupController::class, 'resetTemplate'])->where('stage', '[a-z_]+')->name('followups.templates.reset');
    Route::put('followups/rules', [FollowupController::class, 'saveRules'])->name('followups.rules');
    Route::put('followups/settings', [FollowupController::class, 'saveSettings'])->name('followups.settings');
    Route::put('followups/offer', [FollowupController::class, 'saveOffer'])->name('followups.offer');
    Route::put('followups/journey/{step}', [FollowupController::class, 'saveJourneyStep'])->where('step', '[A-Za-z0-9]{1,4}')->name('followups.journey.save');
    Route::delete('followups/journey/{step}', [FollowupController::class, 'resetJourneyStep'])->where('step', '[A-Za-z0-9]{1,4}')->name('followups.journey.reset');
    Route::get('followups/people/{person}/history', [FollowupController::class, 'history'])->whereNumber('person')->name('followups.history');
    Route::post('followups/people/{person}/preview', [FollowupController::class, 'preview'])->whereNumber('person')->name('followups.preview');
    Route::post('followups/people/{person}/send', [FollowupController::class, 'send'])->whereNumber('person')->middleware('throttle:30,1,followups-send')->name('followups.send');
    Route::post('followups/people/{person}/{action}', [FollowupController::class, 'update'])->whereNumber('person')->whereIn('action', ['snooze', 'done', 'reopen', 'optin', 'demo', 'resume'])->name('followups.update');

    // System → Security (super admins only: AdminPermissions maps security to null).
    Route::get('security', [SecurityController::class, 'index'])->name('security.index');
    Route::post('security/notices/review', [SecurityController::class, 'review'])->name('security.notices.review-all');
    Route::post('security/notices/{notice}/review', [SecurityController::class, 'review'])->whereNumber('notice')->name('security.notices.review');

    // Admin alerts (super admins only: AdminPermissions maps admin-alerts to null).
    Route::get('admin-alerts', [AdminAlertController::class, 'index'])->name('admin-alerts.index');
    Route::put('admin-alerts/senders', [AdminAlertController::class, 'saveSenders'])->name('admin-alerts.senders');
    Route::post('admin-alerts/recipients', [AdminAlertController::class, 'storeRecipient'])->name('admin-alerts.recipients.store');
    Route::put('admin-alerts/recipients/{recipient}', [AdminAlertController::class, 'storeRecipient'])->whereNumber('recipient')->name('admin-alerts.recipients.update');
    Route::delete('admin-alerts/recipients/{recipient}', [AdminAlertController::class, 'destroyRecipient'])->whereNumber('recipient')->name('admin-alerts.recipients.destroy');
    Route::put('admin-alerts/matrix', [AdminAlertController::class, 'saveMatrix'])->name('admin-alerts.matrix');
    Route::put('admin-alerts/templates/{alertEvent}', [AdminAlertController::class, 'saveTemplate'])->where('alertEvent', '[a-z_]+')->name('admin-alerts.templates.save');
    Route::delete('admin-alerts/templates/{alertEvent}', [AdminAlertController::class, 'resetTemplate'])->where('alertEvent', '[a-z_]+')->name('admin-alerts.templates.reset');
    Route::post('admin-alerts/test/{channel}', [AdminAlertController::class, 'test'])->whereIn('channel', ['email', 'whatsapp'])->middleware('throttle:6,1,admin-alerts-test')->name('admin-alerts.test');
    Route::post('admin-alerts/deliveries/{delivery}/retry', [AdminAlertController::class, 'retry'])->whereNumber('delivery')->middleware('throttle:30,1')->name('admin-alerts.retry');

    // Website → Episodes (super admins only): videos for msgcrm.in (App\Support\Episodes). JSON actions for the page.
    Route::get('episodes', [EpisodeController::class, 'index'])->name('episodes.index');
    Route::post('episodes', [EpisodeController::class, 'store'])->name('episodes.store');
    Route::put('episodes/grid', [EpisodeController::class, 'grid'])->name('episodes.grid');
    Route::put('episodes/renumber', [EpisodeController::class, 'renumber'])->name('episodes.renumber');
    Route::put('episodes/tags/{kind}', [EpisodeController::class, 'tags'])->where('kind', '[a-z_]+')->name('episodes.tags');
    Route::post('episodes/rebuild', [EpisodeController::class, 'rebuild'])->middleware('throttle:10,1,admin-episodes-rebuild')->name('episodes.rebuild');
    Route::post('episodes/import-youtube', [EpisodeController::class, 'importYoutube'])->middleware('throttle:6,1,admin-episodes-import')->name('episodes.import-youtube');
    Route::post('episodes/bulk-upload', [EpisodeController::class, 'bulkUpload'])->name('episodes.bulk-upload');
    Route::put('episodes/{episode}', [EpisodeController::class, 'update'])->whereNumber('episode')->name('episodes.update');
    Route::delete('episodes/{episode}', [EpisodeController::class, 'destroy'])->whereNumber('episode')->name('episodes.destroy');
    Route::post('episodes/{episode}/publish', [EpisodeController::class, 'publish'])->whereNumber('episode')->name('episodes.publish');
    Route::post('episodes/{episode}/unpublish', [EpisodeController::class, 'unpublish'])->whereNumber('episode')->name('episodes.unpublish');
    Route::post('episodes/{episode}/retry-video', [EpisodeController::class, 'retryVideo'])->whereNumber('episode')->name('episodes.retry-video');
    Route::delete('episodes/{episode}/cover', [EpisodeController::class, 'removeCover'])->whereNumber('episode')->name('episodes.cover.destroy');
    Route::post('episodes/{episode}/upload/{kind}', [EpisodeController::class, 'upload'])->whereNumber('episode')->where('kind', '[a-z_]+')->name('episodes.upload');

    // Android App (super admins only).
    Route::get('app-releases', [AppReleaseController::class, 'index'])->name('app-releases.index');
    Route::post('app-releases', [AppReleaseController::class, 'store'])->name('app-releases.store');
    Route::put('app-releases/{release}', [AppReleaseController::class, 'update'])->whereNumber('release')->name('app-releases.update');
    Route::post('app-releases/{release}/publish', [AppReleaseController::class, 'publish'])->whereNumber('release')->name('app-releases.publish');
    Route::post('app-releases/{release}/unpublish', [AppReleaseController::class, 'unpublish'])->whereNumber('release')->name('app-releases.unpublish');
    Route::delete('app-releases/{release}', [AppReleaseController::class, 'destroy'])->whereNumber('release')->name('app-releases.destroy');
    Route::get('app-releases/{release}/apk', [AppReleaseController::class, 'apk'])->whereNumber('release')->name('app-releases.apk');

    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('backups/run', [BackupController::class, 'run'])->middleware('throttle:3,10,admin-backup-run')->name('backups.run');
    Route::put('backups/remote', [BackupController::class, 'saveRemote'])->name('backups.remote');
    Route::post('backups/remote/test', [BackupController::class, 'testRemote'])->middleware('throttle:10,10,admin-backup-test')->name('backups.remote.test');
    Route::post('backups/remote/run', [BackupController::class, 'runRemote'])->middleware('throttle:3,10,admin-backup-remote-run')->name('backups.remote.run');
    Route::post('backups/key', [BackupController::class, 'revealKey'])->middleware('throttle:5,10,admin-backup-key')->name('backups.key');
    Route::post('backups/download', [BackupController::class, 'download'])->middleware('throttle:6,10,admin-backup-dl')->name('backups.download');
    Route::get('backups/file/{token}', [BackupController::class, 'file'])->where('token', '[A-Za-z0-9]{40}')->middleware('password.confirm')->name('backups.file');
    Route::post('system/failed-jobs/retry-all', [SystemActionController::class, 'retryAll'])->name('system.retry-all');
    Route::delete('system/failed-jobs', [SystemActionController::class, 'forgetAll'])->name('system.forget-all');
    Route::post('system/failed-jobs/{uuid}/retry', [SystemActionController::class, 'retry'])->name('system.retry');
    Route::delete('system/failed-jobs/{uuid}', [SystemActionController::class, 'forget'])->name('system.forget');
});

Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])
    ->middleware('auth')->name('impersonation.stop');
