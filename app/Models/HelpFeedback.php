<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A "Was this helpful?" vote on a help-centre guide. */
class HelpFeedback extends Model
{
    protected $table = 'help_feedback';

    protected $fillable = ['slug', 'locale', 'helpful', 'comment', 'user_id', 'fingerprint', 'source'];

    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }
}
