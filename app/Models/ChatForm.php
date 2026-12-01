<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<int, array{key: string, label: string, type: string, required: bool}> $fields
 * @property array<string, mixed> $settings
 */
class ChatForm extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'slug', 'name', 'fields', 'settings', 'submissions', 'is_active'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'settings' => 'array', 'is_active' => 'boolean'];
    }
}
