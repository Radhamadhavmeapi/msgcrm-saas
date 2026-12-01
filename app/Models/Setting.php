<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Raw platform setting row. Use App\Support\Settings\Settings, never this model directly.
 *
 * @property string $key
 * @property string|null $value
 * @property bool $is_encrypted
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'is_encrypted', 'updated_by'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean'];
    }
}
