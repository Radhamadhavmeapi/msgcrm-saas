<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property string $type
 * @property list<string>|null $options
 */
class CustomField extends Model
{
    use BelongsToWorkspace;

    public const TYPES = ['text', 'number', 'date', 'dropdown', 'checkbox'];

    protected $fillable = ['workspace_id', 'key', 'label', 'type', 'options', 'sort'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }

    /** Coerce a submitted value to this field's type; null when empty or invalid. */
    public function cast(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($this->type) {
            'number' => is_numeric($value) ? $value + 0 : null,
            'date' => strtotime((string) $value) ? date('Y-m-d', strtotime((string) $value)) : null,
            'checkbox' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'dropdown' => in_array((string) $value, $this->options ?? [], true) ? (string) $value : null,
            default => mb_substr((string) $value, 0, 500),
        };
    }
}
