<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatLink extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'slug', 'name', 'phone', 'message', 'clicks', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function hits(): HasMany
    {
        return $this->hasMany(LinkClick::class);
    }

    public function waUrl(?string $text = null): string
    {
        $text ??= $this->message;

        return 'https://wa.me/'.$this->phone.($text ? '?text='.rawurlencode($text) : '');
    }

    public function publicUrl(): string
    {
        return url('/c/'.$this->slug);
    }
}
