<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Contacts\ContactFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Audience: "static" = a fixed list of contacts; "dynamic" = saved filters evaluated on use.
 *
 * @property string $type
 * @property array<string, mixed>|null $filters
 */
class Segment extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name', 'type', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class);
    }

    /** Contacts in this audience (current workspace). */
    public function contactsQuery(): Builder
    {
        if ($this->type === 'static') {
            return Contact::query()->whereIn('id', fn ($q) => $q->select('contact_id')->from('contact_segment')->where('segment_id', $this->id));
        }

        return ContactFilter::apply(Contact::query(), $this->filters ?? []);
    }
}
