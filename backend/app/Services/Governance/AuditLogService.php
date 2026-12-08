<?php

namespace App\Services\Governance;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;

class AuditLogService
{
    /**
     * Record an immutable audit log entry (BR-AD-02 / NFR-REL-04).
     */
    public function record(
        ?User $actor,
        string $action,
        string $targetType,
        ?int $targetId = null,
        ?string $reason = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null
    ): AuditLog {
        $resolvedActor = $actor;
        if ($resolvedActor === null && ! app()->runningInConsole()) {
            $resolvedActor = auth('web')->user() ?? auth()->user();
        }

        $actorRole = 'system';
        if ($resolvedActor) {
            $actorRole = $resolvedActor->role instanceof UserRole
                ? $resolvedActor->role->value
                : (string) $resolvedActor->role;
        }

        $resolvedIp = $ipAddress ?? (app()->runningInConsole() ? null : request()?->ip());

        return AuditLog::create([
            'actor_id' => $resolvedActor?->id,
            'actor_role' => $actorRole,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'reason' => $reason,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $resolvedIp,
            'created_at' => now('Asia/Ho_Chi_Minh'),
        ]);
    }
}
