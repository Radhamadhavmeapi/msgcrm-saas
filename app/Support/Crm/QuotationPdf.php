<?php

namespace App\Support\Crm;

use App\Models\Deal;
use App\Models\Media;
use App\Models\Workspace;
use App\Support\Billing\InvoicePdf;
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

    /**
     * The seller block: Billing → "Billing details (for GST invoices)" saves the legal name as
     * `legal_name` (older profiles used `name`); falls back to the workspace name.
     *
     * @return array{name: string, address: ?string, gstin: ?string, email: ?string, phone: ?string}
     */
    public static function seller(Workspace $ws): array
    {
        $p = $ws->billing_profile ?? [];
        $name = trim((string) ($p['legal_name'] ?? '')) ?: trim((string) ($p['name'] ?? '')) ?: $ws->name;

        return ['name' => $name, 'address' => $p['address'] ?? null, 'gstin' => $p['gstin'] ?? null, 'email' => $p['email'] ?? null, 'phone' => $p['phone'] ?? null];
    }

    public static function render(Deal $deal): string
    {
        $deal->loadMissing(['items.product', 'contact', 'company', 'owner', 'workspace']);
        $ws = $deal->workspace;
        $crm = CrmSettings::for($ws);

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
            'seller' => self::seller($ws),
            'totals' => Deals::totals($deal),
            'logo' => self::logo($crm['quotation']['logo_media_id'] ?? null),
            'poweredBy' => $ws->reseller_id ? null : InvoicePdf::platformLogo(),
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
