<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Someone who gets platform alerts: an e-mail address or a WhatsApp number (E.164 digits).
 *
 * @property int $id
 * @property string $channel
 * @property string $address
 * @property ?string $label
 * @property bool $enabled
 * @property ?array<int, string> $groups null = every group
 */
class AdminAlertRecipient extends Model
{
    protected $fillable = ['channel', 'address', 'label', 'enabled', 'groups'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'groups' => 'array'];
    }

    public function wants(string $group): bool
    {
        return $this->enabled && ($this->groups === null || in_array($group, $this->groups, true));
    }
}
