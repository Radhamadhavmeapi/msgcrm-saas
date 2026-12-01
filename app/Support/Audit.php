<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Write an audit_logs row. Actor, impersonator, workspace, reseller, IP and user agent are taken
 * from the current request unless given. Never pass secrets in $metadata.
 */
class Audit
{
    public const IMPERSONATOR_SESSION_KEY = 'impersonator_id';

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function log(
        string $action,
        ?Model $subject = null,
        array $metadata = [],
        ?User $actor = null,
        ?int $workspaceId = null,
        ?int $resellerId = null,
    ): AuditLog {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $actor ??= $request?->user();

        $impersonatorId = $request && $request->hasSession()
            ? $request->session()->get(self::IMPERSONATOR_SESSION_KEY)
            : null;

        return AuditLog::create([
            'actor_id' => $actor?->id,
            'impersonator_id' => $impersonatorId,
            'workspace_id' => $workspaceId
                ?? ($subject && isset($subject->workspace_id) ? $subject->workspace_id : null)
                ?? app(CurrentWorkspace::class)->id(),
            'reseller_id' => $resellerId ?? $actor?->reseller_id,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);
    }
}
