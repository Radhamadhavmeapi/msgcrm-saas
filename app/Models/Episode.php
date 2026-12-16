<?php

namespace App\Models;

use App\Enums\VideoType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One video of Episodes (App\Support\Episodes): an Episode ("EP 12", address ep-12-<slug>) or another type (<slug>). Status draft → scheduled (publish_at) → published; video none → queued → compressing → ready | failed.
 */
class Episode extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'episode_no' => 'integer', 'publish_at' => 'datetime', 'published_at' => 'datetime', 'video_started_at' => 'datetime', 'youtube_published_at' => 'datetime',
            'show_on_home' => 'boolean', 'cover_auto' => 'boolean', 'duration_sec' => 'float', 'views' => 'integer',
            'video_bytes' => 'integer', 'original_bytes' => 'integer', 'video_attempts' => 'integer',
        ];
    }

    public function type(): VideoType
    {
        return VideoType::tryFrom((string) $this->video_type) ?? VideoType::Episode;
    }

    public function numbered(): bool
    {
        return $this->type()->numbered();
    }

    /** "EP 12" for an Episode, the type's label for the rest. */
    public function label(): string
    {
        return $this->numbered() ? 'EP '.self::pad($this->episode_no) : $this->type()->label();
    }

    /** The last part of the address: ep-12-<slug> for an Episode, <slug> for every other type. */
    public function slugPart(): string
    {
        return $this->numbered() ? 'ep-'.self::pad($this->episode_no).'-'.$this->slug : $this->slug;
    }

    /** Media file names: ep-12-<random> for an Episode, v-<id>-<random> for the rest. */
    public function filePrefix(): string
    {
        return $this->numbered() ? 'ep-'.self::pad($this->episode_no) : 'v-'.$this->id;
    }

    public function isLive(): bool
    {
        return $this->status === 'published';
    }

    public function videoUrl(): ?string
    {
        return $this->video_file ? Storage::disk(self::disk())->url($this->video_file) : null;
    }

    /** Our cover, else the YouTube thumbnail (imported videos). */
    public function coverUrl(): ?string
    {
        return $this->cover_file ? Storage::disk(self::disk())->url($this->cover_file) : $this->thumbnail_url;
    }

    /** What the website shows. A video still compressing has no video_url yet (a YouTube link may stand in). */
    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    /** Episodes first (newest number on top), then the other types, newest first. */
    public function scopeListOrder(Builder $q): Builder
    {
        return $q->orderByRaw("CASE WHEN video_type = 'episode' THEN 0 ELSE 1 END")->orderByDesc('episode_no')
            ->orderByRaw('COALESCE(published_at, created_at) DESC')->orderByDesc('id');
    }

    public static function disk(): string
    {
        return (string) config('msgsaas.episodes.disk', 'public');
    }

    public static function pad(?int $n): string
    {
        return str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    }
}
