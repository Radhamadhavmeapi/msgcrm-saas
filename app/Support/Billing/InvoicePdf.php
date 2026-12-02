<?php

namespace App\Support\Billing;

use App\Models\Invoice;
use Dompdf\Dompdf;
use Dompdf\Options;

/** GST tax invoice as PDF (dompdf; remote resources disabled). */
class InvoicePdf
{
    public static function render(Invoice $invoice): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans'); // has the ₹ glyph
        $pdf = new Dompdf($options);
        // Platform invoices (seller = MsgCRM) carry the MsgCRM logo; reseller invoices stay white-label.
        $logo = $invoice->reseller_id ? null : self::platformLogo();
        $pdf->loadHtml(view('billing.invoice', ['i' => $invoice, 'logo' => $logo])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** The MsgCRM PNG logo as a data URI (dompdf has remote loading off). */
    public static function platformLogo(): ?string
    {
        $file = public_path(ltrim(\App\Support\Branding\Brand::DEFAULT_LOGO_PNG, '/'));

        return is_file($file) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($file)) : null;
    }
}
