<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkClick extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['chat_link_id', 'device', 'country', 'referrer', 'source'];
}
