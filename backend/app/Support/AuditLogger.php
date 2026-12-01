<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class AuditLogger
{
    /**
     * Audit trail for sensitive actions. Metadata must never contain passwords,
     * tokens, full medical narratives or payment card data.
     */
    public static function log(
        string $action,
        ?Model $entity = null,
        array $metadata = [],
        ?string $branchId = null,
        ?string $tenantId = null,
        ?string $actorUserId = null,
    ): AuditLog {
        $context = TenantContext::current();
        $request = request();

        return AuditLog::query()->create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId ?? $context?->tenantId(),
            'actor_user_id' => $actorUserId ?? $context?->userId(),
            'actor_type' => $context?->isPlatformStaff ? 'platform_staff' : ($actorUserId ? 'system' : 'user'),
            'action' => $action,
            'entity_type' => $entity ? $entity->getMorphClass() : null,
            'entity_id' => $entity?->getKey(),
            'branch_id' => $branchId,
            'ip_address' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 250, ''),
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
