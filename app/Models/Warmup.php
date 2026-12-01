<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Gradual volume between the workspace's own numbers. */
class Warmup extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'number_ids', 'status', 'days', 'start_volume', 'max_volume', 'started_on', 'last_day', 'sent_today', 'sent_total', 'next_at'];

    protected function casts(): array
    {
        return ['number_ids' => 'array', 'started_on' => 'date', 'last_day' => 'date', 'next_at' => 'datetime'];
    }

    /** Day number (1-based) in the warm-up's time zone. */
    public function day(): int
    {
        $start = Carbon::parse($this->started_on->toDateString());

        return (int) $start->diffInDays(Carbon::parse(now('Asia/Kolkata')->toDateString())) + 1;
    }

    /** Messages per number today: grows ~25% a day from start to max. */
    public function targetPerNumber(): int
    {
        return (int) min($this->max_volume, round($this->start_volume * (1.25 ** ($this->day() - 1))));
    }
}
