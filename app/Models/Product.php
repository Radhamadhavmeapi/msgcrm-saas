<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Products & services catalogue for deal line items and quotations. */
class Product extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    protected $fillable = ['workspace_id', 'name', 'sku', 'price', 'tax_rate', 'media_id', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['price' => 'float', 'tax_rate' => 'float', 'is_active' => 'boolean'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
