<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Reseller;
use App\Support\Audit;
use App\Support\Branding\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
            // No SVG: uploaded files are served from our own origin.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
            'favicon' => ['nullable', 'image', 'mimes:png,ico,webp', 'max:256'],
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
                $branding->{$column} = $this->store($request->file($field), $reseller, $field);
            }
        }

        $changed = array_keys($branding->getDirty());
        $branding->save();

        Audit::log('reseller.branding_updated', $branding, ['changed' => $changed], resellerId: $reseller->id);

        $this->toast(__('Branding saved.'));

        return back();
    }

    private function store(UploadedFile $file, Reseller $reseller, string $name): string
    {
        $disk = config('msgsaas.branding_disk');
        $filename = $name.'-'.Str::lower(Str::random(10)).'.'.$file->guessExtension();

        return $file->storeAs("branding/{$reseller->id}", $filename, ['disk' => $disk, 'visibility' => 'public']);
    }

    private function deleteFile(?string $path): void
    {
        if ($path) {
            Storage::disk(config('msgsaas.branding_disk'))->delete($path);
        }
    }
}
