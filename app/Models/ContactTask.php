<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactTask extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'contact_id', 'deal_id', 'user_id', 'created_by', 'title', 'notes', 'due_at', 'remind_at', 'reminded_at', 'done_at'];

    protected function casts(): array
    {
        return ['remind_at' => 'datetime', 'reminded_at' => 'datetime', 'due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
