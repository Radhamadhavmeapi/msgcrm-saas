<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactNote extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'contact_id', 'deal_id', 'user_id', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Set when the note was added on a deal: it shows on the contact's timeline tagged with the deal. */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }
}
