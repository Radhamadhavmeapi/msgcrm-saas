<?php

namespace App\Http\Controllers\App\Crm;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Product;
use App\Support\Crm\CrmSettings;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Products & services catalogue (name, SKU, price, GST %, image). */
class ProductController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): Response
    {
        $q = Product::with('media');
        ($term = trim((string) $request->query('q'))) !== '' && $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%"));

        return Inertia::render('pipeline/products', [
            'products' => $q->orderBy('name')->paginate(50)->withQueryString()->through(fn (Product $p) => [...$p->only(['id', 'name', 'sku', 'price', 'tax_rate', 'description', 'is_active', 'media_id']), 'image' => $p->media?->thumb_url ?? null, 'media' => $p->media?->toCard()]),
            'filters' => $request->only('q'),
            'currency' => CrmSettings::get($current->get(), 'currency'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Product::create($this->validated($request));

        return back()->with('success', __('Product saved.'));
    }

    public function update(Request $request, int $product): RedirectResponse
    {
        Product::findOrFail($product)->update($this->validated($request));

        return back()->with('success', __('Product saved.'));
    }

    public function destroy(int $product): RedirectResponse
    {
        Product::findOrFail($product)->delete(); // soft: deal line items keep their name and price

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'sku' => ['nullable', 'string', 'max:60'], 'price' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'], 'media_id' => ['nullable', 'integer'], 'description' => ['nullable', 'string', 'max:500'], 'is_active' => ['boolean'],
        ]);
        $data['media_id'] = ! empty($data['media_id']) ? Media::findOrFail($data['media_id'])->id : null;

        return $data;
    }
}
