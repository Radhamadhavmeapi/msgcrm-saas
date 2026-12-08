<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

/** A contact's WhatsApp name or profile photo changed (Settings → Safety → change history). */
class ContactIdentityChange extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    protected $fillable = ['workspace_id', 'contact_id', 'field', 'old_value', 'new_value'];
}
