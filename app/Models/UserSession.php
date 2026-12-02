<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A signed-in browser of a user (sessions live in Redis; this is the index admins see and revoke). */
class UserSession extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_activity' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
