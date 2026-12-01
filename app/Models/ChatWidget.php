<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatWidget extends Model
{
    use BelongsToWorkspace;

    public const DEFAULTS = ['color' => '#25D366', 'position' => 'right', 'greeting' => 'Hi! 👋 How can we help you?', 'button_text' => 'Chat with us', 'agent_name' => '', 'show_mobile' => true, 'delay' => 3];

    protected $fillable = ['workspace_id', 'key', 'name', 'chat_link_id', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(ChatLink::class, 'chat_link_id');
    }
}
