<?php

namespace App\Support\Exports;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Time;

/** Platform audit log (admin). Params: action prefix, search (actor email or IP), from, to. */
class AuditLogsExport extends Exporter
{
    public function title(): string
    {
        return 'Audit log';
    }

    public function filename(): string
    {
        return 'audit-log-'.now()->format('Y-m-d');
    }

    public function authorize(User $user): bool
    {
        return $user->isPlatformAdmin();
    }

    private function query(): Builder
    {
        $action = trim((string) ($this->params['action'] ?? ''));
        $search = trim((string) ($this->params['search'] ?? ''));

        return AuditLog::query()
            ->when($action !== '', fn ($q) => $q->where('action', 'like', "{$action}%"))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereHas('actor', fn ($a) => $a->where('email', 'like', "%{$search}%"))->orWhere('ip', $search)))
            ->when(! empty($this->params['from']), fn ($q) => $q->where('created_at', '>=', $this->params['from']))
            ->when(! empty($this->params['to']), fn ($q) => $q->where('created_at', '<=', $this->params['to'].' 23:59:59'));
    }

    public function estimate(): int
    {
        return $this->query()->count();
    }

    public function columns(): array
    {
        return ['id', 'time', 'action', 'actor', 'actor_email', 'impersonated_by', 'workspace_id', 'subject', 'details', 'ip', 'user_agent'];
    }

    public function rows(): iterable
    {
        foreach ($this->query()->with(['actor:id,name,email', 'impersonator:id,name,email'])->lazyByIdDesc(1000) as $l) {
            yield [$l->id, Time::export($l->created_at, Time::ADMIN_TZ), $l->action, $l->actor?->name, $l->actor?->email, $l->impersonator?->email, $l->workspace_id,
                $l->subject_type ? class_basename($l->subject_type).'#'.$l->subject_id : '', json_encode($l->metadata ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $l->ip, mb_substr((string) $l->user_agent, 0, 200)];
        }
    }
}
