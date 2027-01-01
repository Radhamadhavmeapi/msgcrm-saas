<?php

return [
    /*
    | Host that serves the platform brand (customers, resellers, super admin).
    | Any other host is resolved as a reseller domain (see App\Http\Middleware\ResolveBrand).
    */
    'platform_host' => env('PLATFORM_HOST', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),

    // Public API + WebSocket host (loginapi.msgcrm.in).
    'api_host' => env('API_HOST'),

    // Written every minute by root (/usr/local/sbin/msgcrm-security-export): fail2ban bans, the nginx blocklist and its hits.
    'security_export' => env('SECURITY_EXPORT_PATH', '/var/lib/msgcrm-security/export.json'),

    // Optional fallback for resellers without a custom domain: "<slug>.<base>" (needs wildcard DNS + cert).
    'reseller_subdomain_base' => env('RESELLER_SUBDOMAIN_BASE'),

    'reserved_subdomains' => ['www', 'login', 'loginapi', 'api', 'msg', 'admin', 'app', 'mail', 'smtp', 'ns1', 'ns2'],

    // Resellers cannot claim these domains (or their subdomains) as custom domains.
    'reserved_domain_suffixes' => array_filter(explode(',', (string) env('RESERVED_DOMAIN_SUFFIXES', 'msgcrm.in'))),

    // CNAME target shown to resellers when they add a custom domain.
    'custom_domain_cname_target' => env('CUSTOM_DOMAIN_CNAME_TARGET', env('PLATFORM_HOST', 'login.msgcrm.in')),

    'locales' => [
        'en' => 'English',
        'hi' => 'हिन्दी',
    ],

    // Platform brand (login.msgcrm.in).
    // .env fallbacks for Admin -> Settings (read here so they survive `config:cache`; never call
    // env() outside config/). SMTP settings saved in the admin take precedence at runtime.
    // Shown in Admin → overview (bump on notable releases).
    'version' => '2.5',

    // Backups made by scripts/backup.sh (Admin → Backups lists and downloads them; dev uses its own folder).
    // Node binary for small CLI helpers run from queued jobs (e.g. SVG -> PNG email logos).
    'node_bin' => env('NODE_BIN', '/www/server/nvm/versions/node/v24.18.0/bin/node'),
    'backup_dir' => env('BACKUP_DIR', dirname(__DIR__, 2).'/backups'),

    // Off-server backups: AES-256 key for every file sent to remote storage (php artisan backup:key).
    'backup' => [
        'key' => env('BACKUP_ENCRYPTION_KEY'),
    ],
    'backup_staging_dir' => env('BACKUP_STAGING_DIR', dirname(__DIR__, 2).'/tmp/backup-downloads'),

    'env_defaults' => [
        'mail_host' => env('MAIL_MAILER') === 'smtp' ? env('MAIL_HOST') : null,
        'mail_port' => (int) env('MAIL_PORT', 587),
        'mail_username' => env('MAIL_USERNAME'),
        'mail_password' => env('MAIL_PASSWORD'),
        'mail_from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@msgcrm.in'),
        'mail_from_name' => env('MAIL_FROM_NAME'),
        'session_lifetime' => (int) env('SESSION_LIFETIME', 120),
    ],

    'brand' => [
        'app_name' => env('APP_NAME', 'MsgCRM'),
        'primary_color' => null,
        'support_email' => env('SUPPORT_EMAIL', 'support@msgcrm.in'),
        'support_phone' => env('SUPPORT_PHONE'),
        'footer_text' => null,
    ],

    'invitation_ttl_days' => 7,

    // Private WhatsApp engine (engine/). Same secret signs both directions.
    'engine' => [
        'url' => env('ENGINE_URL', 'http://127.0.0.1:8090'),
        'secret' => env('ENGINE_SECRET'),
    ],

    // Limits for workspaces without a plan (real plans arrive in M7).
    'default_plan' => [
        'name' => 'Free',
        'max_numbers' => (int) env('DEFAULT_PLAN_MAX_NUMBERS', 2),
        'max_messages_month' => (int) env('DEFAULT_PLAN_MAX_MESSAGES', 1000),
    ],

    // Filesystem disk for reseller logos/favicons ("public" now; switch to s3/r2 by config).
    'branding_disk' => env('BRANDING_DISK', 'public'),

    // Video solutions (/solutions, Admin → Website → Video solutions, App\Support\Episodes). Compressed videos and covers go
    // on `disk` (public: served by nginx from /storage/episodes; s3/r2 by config); uploads wait on the private "local" disk.
    'episodes' => [
        'disk' => env('EPISODES_DISK', 'public'),
        'ffmpeg' => env('FFMPEG_BIN', 'ffmpeg'),
        'ffprobe' => env('FFPROBE_BIN', 'ffprobe'),
    ],

    // Landing site (msgcrm.in, GitHub repo msgcrm-landing): episode changes send a repository_dispatch "episodes-updated"
    // (App\Support\Episodes\SiteRebuild). The token (fine-grained, Contents: read and write + Actions: read on that repo)
    // lives only in .env; with none set, rebuilds are logged as "skipped".
    'landing' => [
        'repo' => env('LANDING_REPO', 'Radhamadhavmeapi/msgcrm-landing'),
        'token' => env('LANDING_DISPATCH_TOKEN'),
        'event' => 'episodes-updated',
    ],
];
