<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class ScheduledMessage extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['workspace_id', 'name', 'wa_number_id', 'audience', 'template_id', 'text', 'recurrence', 'time', 'weekday', 'day_of_month', 'start_date', 'end_date', 'timezone', 'status', 'next_run_at', 'last_run_at', 'runs', 'created_by'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'start_date' => 'date', 'end_date' => 'date', 'next_run_at' => 'datetime', 'last_run_at' => 'datetime'];
    }

    /** Next run strictly after $after (UTC), or null when finished. */
    public function computeNext(?CarbonImmutable $after = null): ?CarbonImmutable
    {
        $tz = $this->timezone ?: 'Asia/Kolkata';
        $after = ($after ?? CarbonImmutable::now())->setTimezone($tz);
        [$h, $m] = array_map('intval', explode(':', $this->time));
        $start = CarbonImmutable::parse($this->start_date->toDateString(), $tz)->setTime($h, $m);

        if ($this->recurrence === 'once') {
            return $start > $after ? $start->utc() : null;
        }

        $cand = $start > $after ? $start : $after->setTime($h, $m);

        for ($i = 0; $i < 400; $i++) {
            $ok = $cand > $after && $cand >= $start && match ($this->recurrence) {
                'weekly' => (int) $cand->dayOfWeek === (int) $this->weekday,
                'monthly' => (int) $cand->day === min((int) $this->day_of_month, $cand->daysInMonth),
                default => true,
            };

            if ($ok) {
                if ($this->end_date && $cand->toDateString() > $this->end_date->toDateString()) {
                    return null;
                }

                return $cand->utc();
            }

            $cand = $cand->addDay()->setTime($h, $m);
        }

        return null;
    }
}
