<?php

namespace App\Support\Settings;

use Illuminate\Mail\MailManager;

/**
 * Applies platform settings to the running app (mail, name, session lifetime, default locale).
 * Called at boot, after saving settings, and by queue workers when the settings version changes.
 */
class RuntimeConfig
{
    private static int $appliedVersion = -1;

    /** True while `config:cache` / `optimize` builds the cache file (it boots providers). */
    public static function buildingConfigCache(): bool
    {
        return app()->runningInConsole() && app()->runningConsoleCommand('config:cache', 'optimize');
    }

    public static function apply(): void
    {
        $name = Settings::get('general.platform_name') ?: config('app.name');

        config([
            'app.name' => $name,
            'app.locale' => Settings::get('general.default_locale') ?: config('app.locale'),
            'session.lifetime' => max(5, (int) Settings::get('security.session_lifetime')),
            'msgsaas.brand.app_name' => $name,
            'msgsaas.brand.support_email' => Settings::get('general.support_email'),
            'msgsaas.brand.support_phone' => Settings::get('general.support_phone'),
            'msgsaas.brand.footer_text' => Settings::get('general.footer_text'),
        ]);

        self::applyMail();
        self::applyStorage();
        self::$appliedVersion = Settings::version();
    }

    /** Use the SMTP settings when a host is configured; otherwise .env MAIL_* stays in charge. */
    public static function applyMail(): void
    {
        $host = Settings::get('mail.host');

        if ($host) {
            $encryption = Settings::get('mail.encryption') ?: 'tls';

            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp' => [
                    'transport' => 'smtp',
                    'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
                    'host' => $host,
                    'port' => (int) (Settings::get('mail.port') ?: 587),
                    'username' => Settings::get('mail.username'),
                    'password' => Settings::get('mail.password'),
                    'timeout' => 15,
                    // tls = STARTTLS required; none = plain (no opportunistic TLS)
                    'require_tls' => $encryption === 'tls',
                    'auto_tls' => $encryption !== 'none',
                    'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST),
                ],
            ]);
        }

        config([
            'mail.from.address' => Settings::get('mail.from_address') ?: config('mail.from.address'),
            'mail.from.name' => Settings::get('mail.from_name') ?: config('app.name'),
        ]);

        $replyTo = Settings::get('mail.reply_to');
        config(['mail.reply_to' => $replyTo ? ['address' => $replyTo, 'name' => config('mail.from.name')] : null]);

        // Drop resolved mailers so the next send uses the new config.
        if (app()->resolved('mail.manager')) {
            $manager = app('mail.manager');

            if ($manager instanceof MailManager) {
                $manager->forgetMailers();
            }
        }
    }

    /** S3/R2 storage from settings: configures the "s3" disk and moves branding uploads to it. */
    public static function applyStorage(): void
    {
        if (Settings::get('storage.driver') !== 's3' || ! Settings::get('storage.s3_bucket')) {
            return;
        }

        config([
            'filesystems.disks.s3' => [
                'driver' => 's3',
                'key' => Settings::get('storage.s3_key'),
                'secret' => Settings::get('storage.s3_secret'),
                'region' => Settings::get('storage.s3_region') ?: 'auto',
                'bucket' => Settings::get('storage.s3_bucket'),
                'endpoint' => Settings::get('storage.s3_endpoint') ?: null,
                'url' => Settings::get('storage.s3_url') ?: null,
                'use_path_style_endpoint' => (bool) Settings::get('storage.s3_endpoint'),
                'throw' => false,
                'visibility' => 'public',
            ],
            'msgsaas.branding_disk' => 's3',
        ]);
    }

    /** For long-running workers: re-apply only when settings changed since last time. */
    public static function refreshIfChanged(): void
    {
        if (Settings::version() !== self::$appliedVersion) {
            Settings::forgetLocal();
            self::apply();
        }
    }
}
