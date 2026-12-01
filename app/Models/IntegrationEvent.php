<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['integration_id', 'event', 'status', 'summary'];
}
