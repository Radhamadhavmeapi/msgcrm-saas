<?php

namespace App\Support\Exports;

use App\Http\Controllers\App\Crm\PipelineController;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\User;
use App\Support\Time;
use Illuminate\Database\Eloquent\Builder;

/** Deals of a pipeline with the list filters. Params: pipeline_id, filters, user_id. */
class DealsExport extends Exporter
{
    public function title(): string
    {
        return 'Deals';
    }

    public function filename(): string
    {
        return 'deals-'.(Pipeline::find($this->params['pipeline_id'] ?? 0)?->name ?? 'pipeline').'-'.now()->format('Y-m-d');
    }

    private function query(): Builder
    {
        $user = User::find($this->params['user_id'] ?? 0) ?? new User;

        return PipelineController::filtered(Deal::query()->where('pipeline_id', (int) ($this->params['pipeline_id'] ?? 0)), (array) ($this->params['filters'] ?? []), $user);
    }

    public function estimate(): int
    {
        return $this->query()->count();
    }

    public function columns(): array
    {
        return ['id', 'title', 'value', 'currency', 'stage', 'status', 'probability', 'weighted', 'expected_close', 'owner', 'contact', 'phone', 'company', 'source', 'tags', 'close_reason', 'created_at', 'closed_at'];
    }

    public function rows(): iterable
    {
        foreach ($this->query()->with(['contact', 'owner', 'stage', 'tags', 'company'])->orderBy('id')->lazyById(500) as $d) {
            yield [$d->id, $d->title, (float) $d->value, $d->currency, $d->stage?->name, $d->status, $d->effectiveProbability(), $d->weightedValue(), $d->expected_close_on?->toDateString(),
                $d->owner?->name, $d->contact?->name, $d->contact ? '+'.$d->contact->phone : '', $d->company?->name, $d->source, $d->tags->pluck('name')->join('; '), $d->close_reason,
                Time::export($d->created_at), Time::export($d->closed_at)];
        }
    }
}
