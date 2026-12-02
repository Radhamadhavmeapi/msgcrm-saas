<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CannedReply extends Model
{
    protected $fillable = ['reseller_id', 'title', 'body'];
}
