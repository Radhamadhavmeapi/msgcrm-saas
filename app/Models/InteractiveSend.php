<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How one interactive message went out (Interactive::record). Platform-wide stats: no workspace scope. */
class InteractiveSend extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['workspace_id', 'wa_number_id', 'wa_message_id', 'kind', 'mode', 'result', 'error'];
}
