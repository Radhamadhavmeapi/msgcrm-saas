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
        $pdf->loadHtml(view('billing.invoice', ['i' => $invoice])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }
}
