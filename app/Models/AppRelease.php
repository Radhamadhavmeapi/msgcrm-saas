<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One Android app build (APK). Only published releases reach the app and the /app download page. */
class AppRelease extends Model
{
    protected $fillable = ['version_code', 'version_name', 'notes', 'apk_path', 'apk_size', 'sha256', 'required', 'min_version_code', 'status', 'published_at', 'source', 'created_by'];

    protected function casts(): array
    {
        return ['required' => 'boolean', 'published_at' => 'datetime', 'version_code' => 'integer', 'min_version_code' => 'integer', 'apk_size' => 'integer'];
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('apk_path');
    }

    public static function latestPublished(): ?self
    {
        return static::published()->orderByDesc('version_code')->first();
    }

    /** Lowest version code still allowed: the highest minimum set on any published release. */
    public static function minimumCode(): int
    {
        $published = static::published();

        return (int) max((clone $published)->max('min_version_code') ?? 0, (int) (clone $published)->where('required', true)->max('version_code'));
    }

    public function downloadUrl(): string
    {
        return url('/app/download/'.$this->version_code.'.apk');
    }

    /** The JSON the app and the download page read. */
    public function toPublic(): array
    {
        return [
            'version_name' => $this->version_name, 'version_code' => $this->version_code, 'notes' => (string) $this->notes,
            'apk_url' => $this->downloadUrl(), 'sha256' => $this->sha256, 'size' => $this->apk_size,
            'required' => $this->required, 'min_version_code' => static::minimumCode() ?: null,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
