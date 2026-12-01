<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Support\Billing\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(Request $request): Response
    {
        $q = Invoice::withoutGlobalScopes()->latest('id')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$request->string('search').'%')->orWhere('buyer->name', 'like', '%'.$request->string('search').'%')));

        return Inertia::render('admin/invoices', [
            'invoices' => $q->paginate(30, ['id', 'number', 'buyer', 'total', 'cgst', 'sgst', 'igst', 'issued_at', 'workspace_id'])->withQueryString(),
            'totals' => ['month' => (float) Invoice::withoutGlobalScopes()->where('issued_at', '>=', now()->startOfMonth())->sum('total'), 'tax_month' => (float) Invoice::withoutGlobalScopes()->where('issued_at', '>=', now()->startOfMonth())->selectRaw('sum(cgst+sgst+igst) t')->value('t')],
            'filters' => ['search' => $request->string('search')->toString()],
        ]);
    }

    public function pdf(int $invoice): HttpResponse
    {
        $i = Invoice::withoutGlobalScopes()->with(['payment' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($invoice);

        return response(InvoicePdf::render($i), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$i->number.'.pdf"']);
    }
}
