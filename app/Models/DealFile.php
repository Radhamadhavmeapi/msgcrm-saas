<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealFile extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['deal_id', 'media_id', 'user_id'];

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
