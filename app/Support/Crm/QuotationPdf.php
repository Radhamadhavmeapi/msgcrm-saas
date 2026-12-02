<?php

namespace App\Support\Crm;

use App\Models\Deal;
use App\Models\Media;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Quotation PDF for a deal: workspace billing profile (GST), optional logo, line items, terms. */
class QuotationPdf
{
    public static function number(Deal $deal): string
    {
        return 'Q-'.now()->format('Y').'-'.str_pad((string) $deal->id, 5, '0', STR_PAD_LEFT);
    }

    public static function render(Deal $deal): string
    {
        $deal->loadMissing(['items.product', 'contact', 'company', 'owner', 'workspace']);
        $ws = $deal->workspace;
        $crm = CrmSettings::for($ws);
        $profile = $ws->billing_profile ?? [];

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans'); // has the ₹ glyph
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('crm.quotation', [
            'deal' => $deal,
            'number' => self::number($deal),
            'date' => now(),
            'validity' => (int) ($crm['quotation']['validity_days'] ?? 15),
            'terms' => $crm['quotation']['terms'] ?? null,
            'currency' => $deal->currency ?: $crm['currency'],
            'seller' => ['name' => $profile['name'] ?? $ws->name, 'address' => $profile['address'] ?? null, 'gstin' => $profile['gstin'] ?? null, 'email' => $profile['email'] ?? null, 'phone' => $profile['phone'] ?? null],
            'totals' => Deals::totals($deal),
            'logo' => self::logo($crm['quotation']['logo_media_id'] ?? null),
            'poweredBy' => $ws->reseller_id ? null : \App\Support\Billing\InvoicePdf::platformLogo(),
        ])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** Logo from the media library as a data URI (remote loading is off). */
    private static function logo(mixed $mediaId): ?string
    {
        try {
            $m = $mediaId ? Media::find((int) $mediaId) : null;
            if (! $m || $m->kind !== 'image') {
                return null;
            }

            return 'data:'.$m->mime.';base64,'.base64_encode(Storage::disk($m->disk)->get($m->path));
        } catch (Throwable) {
            return null;
        }
    }
}
