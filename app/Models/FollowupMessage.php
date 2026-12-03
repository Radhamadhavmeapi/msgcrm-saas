<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowupMessage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bulk' => 'boolean', 'sent_at' => 'datetime'];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(FollowupPerson::class, 'followup_person_id');
    }
}
