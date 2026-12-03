<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An admin's edit of a help-centre guide in one language (Admin → Help centre). */
class HelpArticleOverride extends Model
{
    protected $fillable = ['slug', 'locale', 'title', 'summary', 'body', 'hidden', 'updated_by'];

    protected function casts(): array
    {
        return ['hidden' => 'boolean'];
    }
}
