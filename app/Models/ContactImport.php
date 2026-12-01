<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ContactImport extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'user_id', 'file_path', 'original_name', 'status', 'mapping', 'options', 'total', 'processed', 'created_count', 'updated_count', 'skipped_count', 'failed_count', 'error_file_path', 'message', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['mapping' => 'array', 'options' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'status' => $this->status,
            'total' => $this->total,
            'processed' => $this->processed,
            'created' => $this->created_count,
            'updated' => $this->updated_count,
            'skipped' => $this->skipped_count,
            'failed' => $this->failed_count,
            'has_errors' => $this->error_file_path !== null,
            'message' => $this->message,
            'created_at' => $this->created_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
