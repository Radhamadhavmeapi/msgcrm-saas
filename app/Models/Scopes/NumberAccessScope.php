<?php

namespace App\Models\Scopes;

use App\Support\Team\MemberAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Agents limited to some numbers only see rows of those numbers (chats, messages, numbers). No-op for everyone else. */
class NumberAccessScope implements Scope
{
    public function __construct(private string $column = 'wa_number_id') {}

    public function apply(Builder $builder, Model $model): void
    {
        $ids = app(MemberAccess::class)->numberIds();
        if ($ids !== null) {
            $builder->whereIn($model->qualifyColumn($this->column), $ids ?: [0]);
        }
    }
}
