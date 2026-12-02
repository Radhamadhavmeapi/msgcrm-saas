<?php

namespace App\Support\Branding;

use App\Models\Reseller;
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

    public static function forReseller(Reseller $reseller): self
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

    /** Absolute URL of a PNG logo for emails and PDFs (platform: brand kit; reseller: its uploaded logo). */
    public function emailLogoUrl(): ?string
    {
        if ($this->isPlatform()) {
            $path = Settings::get('general.logo_light');

            return $path && ! str_ends_with(strtolower($path), '.svg') ? url(self::assetUrl($path)) : url(self::DEFAULT_LOGO_PNG);
        }

        // Most email clients (Gmail, Outlook) do not show SVG: the name is used as text instead.
        return $this->logoPath && ! str_ends_with(strtolower($this->logoPath), '.svg') ? url(self::assetUrl($this->logoPath)) : null;
    }

    /** Local file of the PNG logo for dompdf (no remote fetches). */
    public function pdfLogoDataUri(): ?string
    {
        $file = $this->isPlatform() ? public_path(ltrim(self::DEFAULT_LOGO_PNG, '/')) : null;

        return $file && is_file($file) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($file)) : null;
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
        ];
    }
}
