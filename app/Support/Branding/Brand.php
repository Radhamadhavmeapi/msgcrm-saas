<?php

namespace App\Support\Branding;

use App\Models\Reseller;
use App\Models\ResellerDomain;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Storage;

/**
 * The brand a request is served under: the platform (login.msgcrm.in) or a reseller (white-label).
 */
final class Brand
{
    /** Platform defaults (public/brand, from the MsgCRM brand kit). Admin uploads in Settings -> General override them. */
    public const DEFAULT_LOGO = '/brand/msgcrm-logo.svg';

    public const DEFAULT_LOGO_DARK = '/brand/msgcrm-logo-dark.svg';

    public const DEFAULT_ICON = '/brand/msgcrm-icon.svg';

    public const DEFAULT_STACKED = '/brand/msgcrm-stacked.svg';

    public const DEFAULT_STACKED_DARK = '/brand/msgcrm-stacked-dark.svg';

    /** PNG versions for email and PDF (SVG is not safe there). */
    public const DEFAULT_LOGO_PNG = '/brand/png/msgcrm-logo-1600w.png';

    /** For dark email/PDF headers (none today: emails are light-only). */
    public const DEFAULT_LOGO_DARK_PNG = '/brand/png/msgcrm-logo-dark-1600w.png';

    public const DEFAULT_OG_IMAGE = '/brand/png/msgcrm-og-1200x630.png';

    public function __construct(
        public readonly string $appName,
        public readonly ?string $logoPath = null,
        public readonly ?string $faviconPath = null,
        public readonly ?string $primaryColor = null,
        public readonly ?string $supportEmail = null,
        public readonly ?string $supportPhone = null,
        public readonly ?string $footerText = null,
        public readonly ?Reseller $reseller = null,
        public readonly ?string $logoDarkPath = null,
        public readonly ?string $supportWhatsapp = null,
        public readonly ?string $termsUrl = null,
        public readonly ?string $privacyUrl = null,
        /** Reseller brand shown on the platform host via /p/<slug> (domain sleeping, or no custom domain). */
        public readonly bool $fallback = false,
        public readonly ?string $mailFromName = null,
    ) {}

    public static function platform(): self
    {
        $b = config('msgsaas.brand');

        return new self(
            appName: Settings::get('general.platform_name') ?: $b['app_name'],
            logoPath: Settings::get('general.logo_light') ?: self::DEFAULT_LOGO,
            faviconPath: Settings::get('general.favicon') ?: self::DEFAULT_ICON,
            primaryColor: $b['primary_color'],
            supportEmail: Settings::get('general.support_email') ?: $b['support_email'],
            supportPhone: Settings::get('general.support_phone') ?: $b['support_phone'],
            footerText: Settings::get('general.footer_text') ?: $b['footer_text'],
            logoDarkPath: self::darkLogo(),
            supportWhatsapp: Settings::get('general.support_whatsapp'),
            termsUrl: Settings::get('general.terms_url'),
            privacyUrl: Settings::get('general.privacy_url'),
        );
    }

    /** Dark-UI logo: the uploaded dark logo, else an uploaded light logo, else the kit's dark logo. */
    private static function darkLogo(): string
    {
        $light = Settings::get('general.logo_light') ?: self::DEFAULT_LOGO;
        $dark = Settings::get('general.logo_dark') ?: self::DEFAULT_LOGO_DARK;

        return $dark === self::DEFAULT_LOGO_DARK && $light !== self::DEFAULT_LOGO ? $light : $dark;
    }

    public static function forReseller(Reseller $reseller, bool $fallback = false): self
    {
        $b = $reseller->branding;

        return new self(
            appName: $b?->app_name ?: $reseller->name,
            logoPath: $b?->logo_path,
            faviconPath: $b?->favicon_path,
            primaryColor: $b?->primary_color,
            supportEmail: $b?->support_email,
            supportPhone: $b?->support_phone,
            footerText: $b?->footer_text,
            reseller: $reseller,
            supportWhatsapp: $b?->support_whatsapp,
            termsUrl: $b?->terms_url,
            privacyUrl: $b?->privacy_url,
            fallback: $fallback,
            mailFromName: $b?->mail_from_name ?: ($b?->app_name ?: $reseller->name),
        );
    }

    /**
     * Text colour for content on the brand colour: near-black or white, whichever reaches the
     * higher WCAG contrast ratio (keeps reseller buttons readable whatever colour they pick).
     */
    public function primaryForeground(): string
    {
        if (! $this->primaryColor || ! preg_match('/^#([0-9a-f]{6})$/i', $this->primaryColor, $m)) {
            return '#0a1f1a';
        }

        $channel = function (string $hex): float {
            $c = hexdec($hex) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $l = 0.2126 * $channel(substr($m[1], 0, 2)) + 0.7152 * $channel(substr($m[1], 2, 2)) + 0.0722 * $channel(substr($m[1], 4, 2));

        $contrastWithWhite = 1.05 / ($l + 0.05);
        $contrastWithDark = ($l + 0.05) / 0.0612; // #0a1f1a (L = 0.0112)

        return $contrastWithWhite >= $contrastWithDark ? '#ffffff' : '#0a1f1a';
    }

    /**
     * The PNG logo for emails and PDFs (email clients do not show SVG):
     * - platform: an uploaded PNG/JPG logo, or the PNG copy of an uploaded SVG/WebP logo
     *   (GenerateEmailLogos), else the brand-kit PNG (light, or the dark variant for dark headers);
     * - reseller: their PNG/JPG logo or its PNG copy, else none (the name is shown as text).
     *
     * @return array{public: string}|array{disk: string}|null
     */
    private function emailLogo(bool $dark = false): ?array
    {
        $raster = fn (?string $p) => $p && in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true);

        if ($this->isPlatform()) {
            $light = Settings::get('general.logo_light');
            $darkUpload = Settings::get('general.logo_dark');
            $uploaded = fn (?string $p) => $p && ! str_starts_with($p, '/');
            // Dark header: the uploaded dark logo, else an uploaded light logo, else the kit's dark PNG.
            [$source, $copy] = $dark && $uploaded($darkUpload)
                ? [$darkUpload, Settings::get('general.logo_dark_png')]
                : [$light, Settings::get('general.logo_light_png')];

            if ($uploaded($source)) {
                if ($raster($source)) {
                    return ['disk' => $source];
                }
                if ($copy) {
                    return ['disk' => $copy];
                }
            }

            return ['public' => $dark ? self::DEFAULT_LOGO_DARK_PNG : self::DEFAULT_LOGO_PNG];
        }

        $b = $this->reseller?->branding;
        if ($raster($b?->logo_path)) {
            return ['disk' => $b->logo_path];
        }

        return $b?->logo_png_path ? ['disk' => $b->logo_png_path] : null;
    }

    /**
     * Absolute, publicly reachable URL of the email logo (queued mail has no request host).
     * Reseller logos load from the reseller's own domain only when it serves valid HTTPS
     * (ResellerDomain::servesHttps: verified + provisioned + a real certificate check); otherwise
     * from the platform host. No logo: null, and the email shows the name as text.
     */
    public function emailLogoUrl(bool $dark = false): ?string
    {
        $logo = $this->emailLogo($dark);
        if (! $logo) {
            return null;
        }
        $url = (string) (isset($logo['public']) ? $logo['public'] : self::assetUrl($logo['disk']));
        if (str_starts_with($url, 'http')) {
            return $url; // object storage (S3/R2) URL
        }

        return $this->emailAssetHost().$url;
    }

    /** "https://brand.example" for a reseller domain with valid HTTPS, else the platform URL. */
    public function emailAssetHost(): string
    {
        $domain = $this->reseller?->domains()->orderBy('id')->get()->first(fn (ResellerDomain $d) => $d->servesHttps());

        return $domain ? 'https://'.$domain->domain : rtrim((string) config('app.url'), '/');
    }

    /** The same PNG as a data URI for dompdf (remote loading is off there). */
    public function pdfLogoDataUri(bool $dark = false): ?string
    {
        $logo = $this->emailLogo($dark);
        try {
            $bytes = match (true) {
                $logo === null => null,
                isset($logo['public']) => @file_get_contents(public_path(ltrim($logo['public'], '/'))) ?: null,
                default => Storage::disk(config('msgsaas.branding_disk'))->get($logo['disk']),
            };
        } catch (\Throwable) {
            $bytes = null;
        }
        if (! $bytes) {
            return null;
        }
        $mime = str_starts_with($bytes, "\xFF\xD8\xFF") ? 'image/jpeg' : 'image/png';

        return "data:{$mime};base64,".base64_encode($bytes);
    }

    /** API base URL as this brand's customers should see it: their partner's own domain on white-label. */
    public static function apiBase(): string
    {
        $b = app()->bound(self::class) ? app(self::class) : null;
        if ($b && ! $b->isPlatform() && ! $b->fallback && app()->bound('request')) {
            return request()->getSchemeAndHttpHost().'/api/v1';
        }

        return 'https://'.(config('msgsaas.api_host') ?: 'loginapi.msgcrm.in').'/api/v1';
    }

    public function isPlatform(): bool
    {
        return $this->reseller === null;
    }

    public function resellerId(): ?int
    {
        return $this->reseller?->id;
    }

    public static function assetUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (str_starts_with($path, '/')) {
            return $path; // built-in asset under public/ (brand kit)
        }

        $disk = config('msgsaas.branding_disk', 'public');

        // Local public disk: same-origin path, so it works on every reseller domain.
        return $disk === 'public' ? '/storage/'.ltrim($path, '/') : Storage::disk($disk)->url($path);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'app_name' => $this->appName,
            'logo_url' => self::assetUrl($this->logoPath),
            'logo_dark_url' => self::assetUrl($this->logoDarkPath ?? $this->logoPath),
            'favicon_url' => self::assetUrl($this->faviconPath),
            'primary_color' => $this->primaryColor,
            'support_email' => $this->supportEmail,
            'support_phone' => $this->supportPhone,
            'footer_text' => $this->footerText,
            'support_whatsapp' => $this->supportWhatsapp,
            'terms_url' => $this->termsUrl,
            'privacy_url' => $this->privacyUrl,
            'is_platform' => $this->isPlatform(),
            // Platform logos are horizontal wordmarks (the name is in the artwork); reseller logos are marks.
            'logo_is_wordmark' => $this->isPlatform(),
            'icon_url' => $this->isPlatform() ? self::DEFAULT_ICON : self::assetUrl($this->faviconPath),
            'stacked_url' => $this->isPlatform() ? self::DEFAULT_STACKED : null,
            'stacked_dark_url' => $this->isPlatform() ? self::DEFAULT_STACKED_DARK : null,
            // Home-screen icon (brand mark on white), as the iPhone install guide shows it.
            'app_icon_url' => AppIcons::urls($this)['apple-touch-icon.png'] ?? '/apple-touch-icon-neutral.png',
        ];
    }
}
