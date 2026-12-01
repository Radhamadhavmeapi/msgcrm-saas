<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

/**
 * A file in the workspace's media library. Files live on a private disk: the UI reads them through
 * an authenticated route, the engine through a short-lived signed URL.
 *
 * @property string $kind
 * @property string $path
 * @property string $disk
 * @property string $mime
 * @property int $size
 */
class Media extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    /** WhatsApp limits per kind: allowed extensions => mime, and max bytes. */
    public const KINDS = [
        'image' => ['ext' => ['jpg', 'jpeg', 'png', 'webp'], 'max' => 5 * 1024 * 1024],
        'video' => ['ext' => ['mp4', '3gp'], 'max' => 16 * 1024 * 1024],
        'audio' => ['ext' => ['mp3', 'ogg', 'opus', 'm4a', 'aac', 'amr'], 'max' => 16 * 1024 * 1024],
        'document' => ['ext' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip'], 'max' => 45 * 1024 * 1024], // WhatsApp allows 100 MB; the server accepts 50 MB uploads
    ];

    protected $fillable = ['workspace_id', 'folder_id', 'user_id', 'disk', 'path', 'thumb_path', 'original_name', 'mime', 'kind', 'size', 'width', 'height'];

    public static function kindFor(string $extension): ?string
    {
        foreach (self::KINDS as $kind => $rule) {
            if (in_array(strtolower($extension), $rule['ext'], true)) {
                return $kind;
            }
        }

        return null;
    }

    /** URL the engine downloads from (signed, expires). */
    public function engineUrl(int $minutes = 30): string
    {
        return URL::temporarySignedRoute('media.engine', now()->addMinutes($minutes), ['media' => $this->id]);
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'kind' => $this->kind,
            'mime' => $this->mime,
            'size' => $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'folder_id' => $this->folder_id,
            'url' => route('media.file', $this->id),
            'thumb_url' => $this->thumb_path ? route('media.file', ['media' => $this->id, 'thumb' => 1]) : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
