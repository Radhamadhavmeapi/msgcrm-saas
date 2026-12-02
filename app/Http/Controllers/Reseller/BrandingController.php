<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Reseller;
use App\Support\Audit;
use App\Support\Branding\Brand;
use Illuminate\Http\RedirectResponse;
use App\Support\Uploads\BrandImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class BrandingController extends Controller
{
    public function edit(Reseller $reseller): Response
    {
        $branding = $reseller->branding()->firstOrCreate([], ['app_name' => $reseller->name]);

        return Inertia::render('reseller/branding', [
            'branding' => [
                ...$branding->only(['app_name', 'primary_color', 'support_email', 'support_phone', 'footer_text']),
                'logo_url' => Brand::assetUrl($branding->logo_path),
                'favicon_url' => Brand::assetUrl($branding->favicon_path),
            ],
        ]);
    }

    public function update(Request $request, Reseller $reseller): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            // Strict hex only: the value is placed in a style attribute.
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:32'],
            'footer_text' => ['nullable', 'string', 'max:500'],
            // Validated only when a new file is uploaded; SVGs are sanitized (served from our own origin).
            'logo' => BrandImage::rules($request, 'logo', BrandImage::LOGO, 1024),
            'favicon' => BrandImage::rules($request, 'favicon', BrandImage::FAVICON, 256),
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
        ]);

        $branding = $reseller->branding()->firstOrCreate([], ['app_name' => $reseller->name]);
        $branding->fill(collect($data)->only(['app_name', 'primary_color', 'support_email', 'support_phone', 'footer_text'])->all());

        foreach (['logo', 'favicon'] as $field) {
            $column = "{$field}_path";

            if ($request->boolean("remove_{$field}") || $request->hasFile($field)) {
                $this->deleteFile($branding->{$column});
                $branding->{$column} = null;
            }

            if ($request->hasFile($field)) {
                $branding->{$column} = BrandImage::store($request->file($field), "branding/{$reseller->id}", $field);
            }
        }

        $changed = array_keys($branding->getDirty());
        $branding->save();

        // Email clients do not show SVG/WebP: a PNG copy is made on the queue for their emails.
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            \App\Jobs\GenerateEmailLogos::dispatch($reseller->id);
        }

        Audit::log('reseller.branding_updated', $branding, ['changed' => $changed], resellerId: $reseller->id);

        $this->toast(__('Branding saved.'));

        return back();
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk(config('msgsaas.branding_disk'))->delete($path);
        }
    }
}
