<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Saved filters for a list (contacts, deals, inbox): private to its author or shared with the team. */
class SavedView extends Model
{
    use BelongsToWorkspace;

    public const PAGES = ['contacts', 'deals', 'inbox'];

    protected $fillable = ['workspace_id', 'user_id', 'page', 'name', 'filters', 'shared'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'shared' => 'boolean'];
    }

    /** Views a user can see on a page: their own and shared ones. */
    public static function visible(string $page, int $userId): Builder
    {
        return static::where('page', $page)->where(fn ($q) => $q->where('user_id', $userId)->orWhere('shared', true))->orderBy('name');
    }

    /** @return list<array<string, mixed>> */
    public static function forPage(string $page, int $userId): array
    {
        return static::visible($page, $userId)->get()->map(fn (self $v) => ['id' => $v->id, 'name' => $v->name, 'filters' => $v->filters, 'shared' => $v->shared, 'mine' => $v->user_id === $userId])->all();
    }
}
