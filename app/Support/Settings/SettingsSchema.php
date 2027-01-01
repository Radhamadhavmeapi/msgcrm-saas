<?php

namespace App\Support\Settings;

use App\Support\Branding\Brand;

/**
 * Every platform setting: type, default (the .env / config fallback) and whether it is secret.
 * Types: string, text, int, bool, secret, path (uploaded file on the branding disk), csv.
 */
class SettingsSchema
{
    /**
     * @return array<string, array{type: string, default: mixed, tab: string}>
     */
    public static function fields(): array
    {
        $f = fn (string $tab, string $type, mixed $default = null) => ['tab' => $tab, 'type' => $type, 'default' => $default];

        return [
            // General
            'general.platform_name' => $f('general', 'string', config('msgsaas.brand.app_name', 'MsgCRM')),
            // Defaults: the MsgCRM brand kit in public/brand (uploads replace them; resellers use their own).
            'general.logo_light' => $f('general', 'path', Brand::DEFAULT_LOGO),
            'general.logo_dark' => $f('general', 'path', Brand::DEFAULT_LOGO_DARK),
            'general.favicon' => $f('general', 'path', Brand::DEFAULT_ICON),
            // Generated, not edited: PNG copies of uploaded SVG/WebP logos for emails and PDFs.
            'general.logo_light_png' => $f('general', 'path'),
            'general.logo_dark_png' => $f('general', 'path'),
            'general.support_email' => $f('general', 'string', config('msgsaas.brand.support_email')),
            'general.support_phone' => $f('general', 'string', config('msgsaas.brand.support_phone')),
            'general.support_whatsapp' => $f('general', 'string'),
            'general.timezone' => $f('general', 'string', 'Asia/Kolkata'),
            'general.default_locale' => $f('general', 'string', 'en'),
            'general.footer_text' => $f('general', 'text'),
            'general.terms_url' => $f('general', 'string'),
            'general.privacy_url' => $f('general', 'string'),
            // Social links for the landing site (public API /api/public/episodes → social).
            'general.social_youtube' => $f('general', 'string', 'https://www.youtube.com/playlist?list=PLC35L9IoDTqOLYnbqbs5Znd1WDQydjG40'),
            'general.social_instagram' => $f('general', 'string', 'https://www.instagram.com/msgcrm.in/'),
            'general.social_facebook' => $f('general', 'string', 'https://www.facebook.com/msgcrm.in'),
            // Search engines (robots.txt / sitemap.xml are generated per domain).
            'general.search_indexing' => $f('general', 'bool', true),
            'general.robots_extra' => $f('general', 'text'),

            // Email (SMTP). Empty host = fall back to .env MAIL_* (via config, so it works with config:cache).
            'mail.host' => $f('email', 'string', config('msgsaas.env_defaults.mail_host')),
            'mail.port' => $f('email', 'int', (int) config('msgsaas.env_defaults.mail_port', 587)),
            'mail.encryption' => $f('email', 'string', 'tls'), // none | ssl | tls
            'mail.username' => $f('email', 'string', config('msgsaas.env_defaults.mail_username')),
            'mail.password' => $f('email', 'secret', config('msgsaas.env_defaults.mail_password')),
            'mail.from_address' => $f('email', 'string', config('msgsaas.env_defaults.mail_from_address', 'no-reply@msgcrm.in')),
            'mail.from_name' => $f('email', 'string', config('msgsaas.env_defaults.mail_from_name') ?: config('msgsaas.brand.app_name', 'MsgCRM')),
            'mail.reply_to' => $f('email', 'string'),

            // Registration
            'registration.enabled' => $f('registration', 'bool', true),
            'registration.require_verification' => $f('registration', 'bool', true),
            'registration.default_plan_id' => $f('registration', 'int'),
            'registration.trial_days' => $f('registration', 'int', 0),

            // WhatsApp defaults
            'whatsapp.default_hourly_cap' => $f('whatsapp', 'int'),
            'whatsapp.default_daily_cap' => $f('whatsapp', 'int'),
            'whatsapp.default_max_numbers' => $f('whatsapp', 'int', (int) config('msgsaas.default_plan.max_numbers', 2)),
            'whatsapp.default_max_messages' => $f('whatsapp', 'int', (int) config('msgsaas.default_plan.max_messages_month', 1000)),
            'whatsapp.default_max_contacts' => $f('whatsapp', 'int', 1000),
            'whatsapp.default_max_storage_mb' => $f('whatsapp', 'int', 500),
            'whatsapp.qr_expiry_seconds' => $f('whatsapp', 'int', 120),
            'whatsapp.reconnect_attempts' => $f('whatsapp', 'int', 8),
            'whatsapp.opt_out_keywords' => $f('whatsapp', 'csv', 'STOP,UNSUBSCRIBE,BAND KARO'),

            // Number Safety Shield (master admin). Customers can only make campaigns slower than this.
            'safety.limit_day1_3' => $f('whatsapp', 'int', 20),   // messages a day per number, days 1-3 after first link
            'safety.limit_day4_7' => $f('whatsapp', 'int', 50),
            'safety.limit_week2' => $f('whatsapp', 'int', 100),
            'safety.limit_after' => $f('whatsapp', 'int', 200),
            'safety.min_gap' => $f('whatsapp', 'int', 8),          // seconds between messages, per number
            'safety.max_gap' => $f('whatsapp', 'int', 20),
            'safety.batch_size' => $f('whatsapp', 'int', 25),      // a break after every N messages
            'safety.break_min' => $f('whatsapp', 'int', 3),        // break length, minutes (random in range)
            'safety.break_max' => $f('whatsapp', 'int', 5),
            'safety.window_start' => $f('whatsapp', 'string', '09:00'), // workspace time zone
            'safety.window_end' => $f('whatsapp', 'string', '20:00'),
            'safety.fail_pct' => $f('whatsapp', 'int', 10),        // auto-pause thresholds over the last 50 sends
            'safety.not_on_wa_pct' => $f('whatsapp', 'int', 15),
            'safety.opt_out_pct' => $f('whatsapp', 'int', 3),
            'safety.min_sample' => $f('whatsapp', 'int', 20),      // sends needed before the rates count
            'whatsapp.opt_in_keywords' => $f('whatsapp', 'csv', 'START,SUBSCRIBE'),

            // Payments (checkout, UPI / bank details)
            'payments.razorpay.enabled' => $f('payments', 'bool', false),
            'payments.razorpay.key_id' => $f('payments', 'string'),
            'payments.razorpay.key_secret' => $f('payments', 'secret'),
            'payments.razorpay.webhook_secret' => $f('payments', 'secret'),
            'payments.upi.enabled' => $f('payments', 'bool', false),
            'payments.upi.vpa' => $f('payments', 'string'),
            'payments.upi.payee_name' => $f('payments', 'string'),
            'payments.bank.enabled' => $f('payments', 'bool', false),
            'payments.bank.account_name' => $f('payments', 'string'),
            'payments.bank.account_number' => $f('payments', 'secret'),
            'payments.bank.ifsc' => $f('payments', 'string'),
            'payments.bank.bank_name' => $f('payments', 'string'),
            'payments.bank.branch' => $f('payments', 'string'),
            'payments.manual.enabled' => $f('payments', 'bool', true),
            'payments.manual.instructions' => $f('payments', 'text'),

            // Invoicing, add-ons and renewals (work order §16)
            'billing.company_name' => $f('payments', 'string'),
            'billing.gstin' => $f('payments', 'string'),
            'billing.state_code' => $f('payments', 'string'),
            'billing.address' => $f('payments', 'text'),
            'billing.gst_rate' => $f('payments', 'int', 18),
            'billing.invoice_prefix' => $f('payments', 'string', 'INV-'),
            'billing.grace_days' => $f('payments', 'int', 3),
            'billing.wallet_min_topup' => $f('payments', 'int', 100),
            'billing.addon_number_price' => $f('payments', 'int', 0),
            'billing.addon_messages_price' => $f('payments', 'int', 0),

            // AI provider (optional; AI features are plan-gated)
            // Web Push (Live Chat notifications): VAPID key pair; public key is shared with browsers.
            'push.vapid_public' => $f('push', 'string'),
            'push.vapid_private' => $f('push', 'secret'),
            'push.subject' => $f('push', 'string', 'mailto:'.(config('mail.from.address') ?: 'no-reply@msgcrm.in')),

            'ai.provider' => $f('ai', 'string', ''), // '' | openai | anthropic
            'ai.api_key' => $f('ai', 'secret'),
            'ai.model' => $f('ai', 'string'),
            'ai.default_monthly_tokens' => $f('ai', 'int', 50000),

            // Storage for media/branding: local disk or S3-compatible (S3, Cloudflare R2)
            'storage.driver' => $f('storage', 'string', 'local'), // local | s3
            'storage.s3_key' => $f('storage', 'string'),
            'storage.s3_secret' => $f('storage', 'secret'),
            'storage.s3_region' => $f('storage', 'string', 'auto'),
            'storage.s3_bucket' => $f('storage', 'string'),
            'storage.s3_endpoint' => $f('storage', 'string'),
            'storage.s3_url' => $f('storage', 'string'),

            // Off-server backups (Admin → Backups → Remote storage). The encryption key lives in .env.
            'backup.remote_enabled' => $f('backup', 'bool', false),
            'backup.s3_endpoint' => $f('backup', 'string'),
            'backup.s3_region' => $f('backup', 'string', 'auto'),
            'backup.s3_bucket' => $f('backup', 'string'),
            'backup.s3_key' => $f('backup', 'string'),
            'backup.s3_secret' => $f('backup', 'secret'),
            'backup.s3_prefix' => $f('backup', 'string', 'msgcrm'),
            'backup.key_revealed_at' => $f('backup', 'string'),

            // Watchdog alerts to the platform admin (platform:watchdog, every minute).
            // Partner programme (App\\Support\\Partners). Plan prices live in partner_plans (Admin → Partner plans).
            'partners.volume_tiers' => $f('partners', 'string', '50:10, 100:20'),   // live paid customers : % off wholesale
            'partners.referral_rate' => $f('partners', 'int', 20),                   // % of each payment before GST
            'partners.referral_months' => $f('partners', 'int', 12),                 // after the referred customer's first payment
            'partners.payout_min' => $f('partners', 'int', 1000),
            'partners.unpaid_grace_days' => $f('partners', 'int', 7),                // then the customer's panel turns read-only
            'partners.max_trials' => $f('partners', 'int', 10),
            'partners.trial_days' => $f('partners', 'int', 14),
            'partners.agreement_version' => $f('partners', 'string', '2026-12-v1'),
            'partners.agreement_url' => $f('partners', 'string', 'https://msgcrm.in/partner-agreement'),
            'partners.starter_plan_id' => $f('partners', 'int'),                     // platform plan for Starter customers (default: name starts "Starter")
            'partners.premium_plan_id' => $f('partners', 'int'),
            'partners.addon_extra_number' => $f('partners', 'int', 600),             // per customer per year, prorated
            'partners.addon_extra_agent' => $f('partners', 'int', 600),
            'partners.addon_android_setup' => $f('partners', 'int', 9999),
            'partners.addon_android_year' => $f('partners', 'int', 3999),
            'partners.addon_landing_page' => $f('partners', 'int', 2500),
            'partners.addon_user_guide' => $f('partners', 'int', 1500),
            'partners.addon_landing_guide' => $f('partners', 'int', 3500),
            'whatsapp.max_live_sessions' => $f('partners', 'int', 20),                // capacity guard: connected + connecting numbers, all workspaces

            // Marketing leads (msgcrm.in demo / partner forms -> POST /api/public/leads).
            'marketing.enabled' => $f('marketing', 'bool', true),
            'marketing.allowed_origins' => $f('marketing', 'string', 'https://msgcrm.in, https://www.msgcrm.in'),
            'marketing.workspace_id' => $f('marketing', 'int'),             // the platform's own workspace for contacts + deals
            'marketing.demo_pipeline' => $f('marketing', 'string', 'Demo requests'),
            'marketing.partner_pipeline' => $f('marketing', 'string', 'Partner leads'),
            'marketing.stage' => $f('marketing', 'string', 'New'),
            'marketing.alerts' => $f('marketing', 'bool', true),              // push + email + in-app to super admins
            'marketing.turnstile_secret' => $f('marketing', 'secret'),
            'marketing.limit_ip_hour' => $f('marketing', 'int', 10),
            'marketing.limit_contact_day' => $f('marketing', 'int', 3),        // per phone and per email
            'marketing.dedupe_hours' => $f('marketing', 'int', 24),
            'marketing.disposable_domains' => $f('marketing', 'text', ''),     // extra blocked e-mail domains, one per line
            'marketing.disqualify_business_types' => $f('marketing', 'string', 'student, job_seeker, personal_use'),
            'marketing.disqualify_keywords' => $f('marketing', 'text', "job\njobs\nsalary\nloan\nastrology\nhoroscope\npart time\nwork from home\nearn money\nbetting\ncrypto"),
            'marketing.capi_enabled' => $f('marketing', 'bool', false),
            'marketing.pixel_id' => $f('marketing', 'string'),
            'marketing.capi_token' => $f('marketing', 'secret'),
            'marketing.capi_test_code' => $f('marketing', 'string'),
            'marketing.capi_version' => $f('marketing', 'string', 'v26.0'),

            'alerts.enabled' => $f('alerts', 'bool', true),
            'alerts.emails' => $f('alerts', 'string'),           // comma separated; empty = every super admin
            'alerts.whatsapp_number_id' => $f('alerts', 'int'),  // a connected number that sends the alerts
            'alerts.whatsapp_to' => $f('alerts', 'string'),      // comma separated phones with country code
            'alerts.push' => $f('alerts', 'bool', true),
            'alerts.remind_hours' => $f('alerts', 'int', 6),
            'alerts.queue_stuck_jobs' => $f('alerts', 'int', 20),
            'alerts.failed_jobs_spike' => $f('alerts', 'int', 11),   // "more than 10 failed jobs in 15 minutes"
            'alerts.disk_pct' => $f('alerts', 'int', 90),
            'alerts.memory_pct' => $f('alerts', 'int', 90),
            'alerts.number_down_minutes' => $f('alerts', 'int', 5),
            'alerts.ssl_days' => $f('alerts', 'int', 7),
            'alerts.extra_ssl_hosts' => $f('alerts', 'string', 'msgcrm.in'),

            // Admin alerts module (Admin → System → Admin alerts); recipients are in admin_alert_recipients.
            'admin_alerts.sender_number_id' => $f('admin_alerts', 'int'),     // the Platform WhatsApp number: every platform WhatsApp message (PlatformWhatsApp)
            'admin_alerts.fallback_number_id' => $f('admin_alerts', 'int'),   // used only while the main one is not connected
            'admin_alerts.mail_from_name' => $f('admin_alerts', 'string', 'MsgCRM Alerts'),
            'admin_alerts.mail_from_address' => $f('admin_alerts', 'string'),   // empty = the system address
            'admin_alerts.mail_reply_to' => $f('admin_alerts', 'string'),
            'admin_alerts.quiet_enabled' => $f('admin_alerts', 'bool', false),
            'admin_alerts.quiet_start' => $f('admin_alerts', 'string', '23:00'),  // IST (general.timezone)
            'admin_alerts.quiet_end' => $f('admin_alerts', 'string', '07:00'),
            'admin_alerts.matrix' => $f('admin_alerts', 'text'),               // JSON overrides: event => channel => bool
            'admin_alerts.templates' => $f('admin_alerts', 'text'),            // JSON overrides: event => subject/email/whatsapp/inapp

            // Follow-ups (Admin → Sales & growth → Follow-ups). Automation is off until switched on.
            'followups.automation' => $f('followups', 'bool', false),
            'followups.mail_from_name' => $f('followups', 'string', 'MsgCRM'),
            'followups.mail_from_address' => $f('followups', 'string'),      // one of the Admin alerts From addresses; empty = system
            'followups.daily_cap' => $f('followups', 'int', 30),             // WhatsApp follow-ups a day (manual + automatic)
            'followups.gap_min' => $f('followups', 'int', 60),               // seconds between WhatsApp follow-ups (random min..max)
            'followups.gap_max' => $f('followups', 'int', 90),
            'followups.window_start' => $f('followups', 'string', '10:00'),  // IST sending window for automatic and bulk sends
            'followups.window_end' => $f('followups', 'string', '19:00'),
            'followups.lead_optin' => $f('followups', 'string', 'consent'),  // consent = only with the form's WhatsApp tick box; form = any demo-form lead
            'followups.winback_coupon' => $f('followups', 'string'),
            'followups.templates' => $f('followups', 'text'),                // JSON overrides: template key => enabled/whatsapp/subject/email
            'followups.rules' => $f('followups', 'text'),                    // JSON list of automation rules
            'followups.offer_enabled' => $f('followups', 'bool', false),      // "Current offer" card: offer templates only send while it is on and valid
            'followups.offer_text' => $f('followups', 'string'),             // {{offer_text}}, e.g. "20% off your first month"
            'followups.offer_coupon' => $f('followups', 'string'),           // {{coupon_code}}: a platform coupon code
            'followups.offer_ends_at' => $f('followups', 'string'),          // ISO time the offer ends; {{offer_ends}} shows its date ("31 Dec")
            // Customer journey (Follow-ups → Journey): every step on by default; journey_since = deploy time (no backfill).
            'followups.journey' => $f('followups', 'text'),                  // JSON overrides: step => enabled/timing/templates
            'followups.journey_since' => $f('followups', 'string'),          // ISO time; earlier sign-ups, leads and payments never enter the journey
            'followups.journey_window_start' => $f('followups', 'string', '09:00'), // IST: journey WhatsApp only inside this window
            'followups.journey_window_end' => $f('followups', 'string', '20:00'),
            'followups.journey_from_name' => $f('followups', 'string', 'MsgCRM Team'),
            'followups.journey_reply_to' => $f('followups', 'string', 'support@msgcrm.in'),

            // Security
            'security.force_admin_2fa' => $f('security', 'bool', false),
            'security.session_lifetime' => $f('security', 'int', (int) config('msgsaas.env_defaults.session_lifetime', 120)),
            'security.login_attempts_per_email' => $f('security', 'int', 5),
            'security.login_attempts_per_ip' => $f('security', 'int', 20),
            'security.admin_ip_allowlist' => $f('security', 'text', ''),
            // Sign-in protection (App\Support\Security\AuthShield). Turnstile uses marketing.turnstile_secret.
            'security.turnstile_enabled' => $f('security', 'bool', false),
            'security.turnstile_site_key' => $f('security', 'string', ''),
            'security.reset_per_email_hour' => $f('security', 'int', 3),
            'security.reset_per_ip_hour' => $f('security', 'int', 10),
            'security.lockout_attempts' => $f('security', 'int', 5),
            'security.lockout_minutes' => $f('security', 'int', 15),
            'security.signups_per_ip_day' => $f('security', 'int', 3),
            'security.attack_threshold' => $f('security', 'int', 50),

            // Maintenance
            'maintenance.enabled' => $f('maintenance', 'bool', false),
            'maintenance.message' => $f('maintenance', 'text'),

            // Email templates (subject/body/action per template)
            ...collect(MailTemplates::TEMPLATES)->flatMap(fn ($t, $name) => [
                "templates.{$name}.subject" => $f('templates', 'string', $t['subject']),
                "templates.{$name}.body" => $f('templates', 'text', $t['body']),
                "templates.{$name}.action" => $f('templates', 'string', $t['action'] ?? null),
            ])->all(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function keysForTab(string $tab): array
    {
        return array_keys(array_filter(self::fields(), fn ($f) => $f['tab'] === $tab));
    }

    public static function isSecret(string $key): bool
    {
        return (self::fields()[$key]['type'] ?? null) === 'secret';
    }
}
