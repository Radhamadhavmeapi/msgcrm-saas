<?php

namespace App\Support\Branding;

use App\Models\Reseller;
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
    ) {}

    public static function platform(): self
    {
        $b = config('msgsaas.brand');

        return new self(
            appName: $b['app_name'],
            primaryColor: $b['primary_color'],
            supportEmail: $b['support_email'],
            supportPhone: $b['support_phone'],
            footerText: $b['footer_text'],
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
            'favicon_url' => self::assetUrl($this->faviconPath),
            'primary_color' => $this->primaryColor,
            'support_email' => $this->supportEmail,
            'support_phone' => $this->supportPhone,
            'footer_text' => $this->footerText,
            'is_platform' => $this->isPlatform(),
        ];
    }
}
