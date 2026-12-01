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
            logoPath: Settings::get('general.logo_light'),
            faviconPath: Settings::get('general.favicon'),
            primaryColor: $b['primary_color'],
            supportEmail: Settings::get('general.support_email') ?: $b['support_email'],
            supportPhone: Settings::get('general.support_phone') ?: $b['support_phone'],
            footerText: Settings::get('general.footer_text') ?: $b['footer_text'],
            logoDarkPath: Settings::get('general.logo_dark'),
            supportWhatsapp: Settings::get('general.support_whatsapp'),
            termsUrl: Settings::get('general.terms_url'),
            privacyUrl: Settings::get('general.privacy_url'),
        );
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
            return '#03140d';
        }

        $channel = function (string $hex): float {
            $c = hexdec($hex) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $l = 0.2126 * $channel(substr($m[1], 0, 2)) + 0.7152 * $channel(substr($m[1], 2, 2)) + 0.0722 * $channel(substr($m[1], 4, 2));

        $contrastWithWhite = 1.05 / ($l + 0.05);
        $contrastWithDark = ($l + 0.05) / 0.0574; // #03140d

        return $contrastWithWhite >= $contrastWithDark ? '#ffffff' : '#03140d';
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
        if ($path === null) {
            return null;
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
        ];
    }
}
