<?php

namespace App\Models\Concerns;

use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function ($model) {
            if ($model->tenant_id === null && ! TenantScope::$bypass) {
                $model->tenant_id = TenantContext::current()?->tenantId();
            }
        });
    }

    /** Explicit, auditable escape hatch for platform-level jobs and seeders. */
    public static function withoutTenancy(callable $callback): mixed
    {
        return TenantScope::withBypass($callback);
    }
}
