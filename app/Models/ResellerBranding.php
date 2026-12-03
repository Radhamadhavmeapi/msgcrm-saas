<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $reseller_id
 * @property string $app_name
 * @property string|null $logo_path
 * @property string|null $logo_png_path
 * @property string|null $favicon_path
 * @property string|null $primary_color
 * @property string|null $support_email
 * @property string|null $support_phone
 * @property string|null $footer_text
 */
class ResellerBranding extends Model
{
    protected $fillable = [
        'reseller_id', 'app_name', 'logo_path', 'logo_png_path', 'favicon_path', 'primary_color',
        'support_email', 'support_phone', 'footer_text', 'support_whatsapp', 'terms_url', 'privacy_url', 'mail_from_name',
    ];

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }
}
