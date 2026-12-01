<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Defence-in-depth: every tenant-owned model is automatically constrained to
 * the resolved tenant, so a forgotten where() can never leak another tenant.
 */
final class TenantScope implements Scope
{
    public static bool $bypass = false;

    public static function withBypass(callable $callback): mixed
    {
        $previous = self::$bypass;
        self::$bypass = true;

        try {
            return $callback();
        } finally {
            self::$bypass = $previous;
        }
    }

    public function apply(Builder $builder, Model $model): void
    {
        if (self::$bypass) {
            return;
        }

        $tenantId = TenantContext::current()?->tenantId();

        if ($tenantId === null) {
            // Fail closed: no tenant context means no tenant rows are visible.
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->getTable().'.tenant_id', $tenantId);
    }
}
