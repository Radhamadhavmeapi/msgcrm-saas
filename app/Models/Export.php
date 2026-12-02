<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file export (deals, group members, campaign report, transcript, audit log). Owned by the user who asked. */
class Export extends Model
{
    public const TTL_HOURS = 24;

    protected $fillable = ['workspace_id', 'user_id', 'kind', 'format', 'params', 'status', 'file_name', 'file_path', 'size', 'rows', 'error', 'finished_at', 'expires_at'];

    protected function casts(): array
    {
        return ['params' => 'array', 'finished_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function downloadable(): bool
    {
        return $this->status === 'done' && $this->file_path && $this->expires_at?->isFuture();
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'format' => $this->format, 'status' => $this->status, 'file_name' => $this->file_name,
            'size' => $this->size, 'rows' => $this->rows, 'error' => $this->error, 'created_at' => $this->created_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(), 'downloadable' => $this->downloadable(), 'url' => "/exports/{$this->id}/download",
        ];
    }
}
