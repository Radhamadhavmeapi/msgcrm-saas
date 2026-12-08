<?php

namespace App\Support;

use App\Models\AppRelease;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Stores APK files for app releases (private disk, app-releases/). */
class AppReleases
{
    public const DIR = 'app-releases';

    /** An APK is a ZIP: check the magic bytes, not the browser's MIME guess. */
    public static function looksLikeApk(UploadedFile $file): bool
    {
        $h = @fopen($file->getRealPath(), 'rb');
        $magic = $h ? fread($h, 4) : '';
        if ($h) {
            fclose($h);
        }

        return $magic === "PK\x03\x04" && strtolower($file->getClientOriginalExtension()) === 'apk';
    }

    public static function attach(AppRelease $release, UploadedFile $file): void
    {
        if (! self::looksLikeApk($file)) {
            throw ValidationException::withMessages(['apk' => __('Choose an Android .apk file.')]);
        }
        $old = $release->apk_path;
        $path = $file->storeAs(self::DIR, 'msgcrm-'.$release->version_code.'-'.bin2hex(random_bytes(4)).'.apk', 'local');
        $release->forceFill(['apk_path' => $path, 'apk_size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath())])->save();
        if ($old && $old !== $path) {
            Storage::disk('local')->delete($old);
        }
    }

    public static function delete(AppRelease $release): void
    {
        if ($release->apk_path) {
            Storage::disk('local')->delete($release->apk_path);
        }
        $release->delete();
    }
}
