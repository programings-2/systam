<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Central entitlement service. Plan limits live in the database (plan_features)
 * and are never hard-coded in business logic.
 */
final class EntitlementsService
{
    /** Feature keys with numeric limits (null = unlimited). */
    public const LIMITS = ['branches', 'users', 'doctors', 'patients', 'storage_mb', 'sms_reminders'];

    /** Feature keys that are on/off switches. */
    public const FLAGS = ['patient_portal', 'reports', 'lab', 'inventory', 'integrations'];

    public function activeSubscription(string $tenantId): ?Subscription
    {
        return Subscription::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['trialing', 'active', 'past_due', 'grace'])
            ->orderByDesc('created_at')
            ->first();
    }

    public function planFor(string $tenantId): ?Plan
    {
        return $this->activeSubscription($tenantId)?->plan;
    }

    /** @return array<string, mixed> */
    public function features(string $tenantId): array
    {
        $plan = $this->planFor($tenantId);
        if (! $plan) {
            return [];
        }

        $features = [];
        foreach ($plan->features as $feature) {
            $value = $feature->feature_value;
            $features[$feature->feature_key] = is_array($value) && array_key_exists('value', $value)
                ? $value['value']
                : $value;
        }

        return $features;
    }

    public function limit(string $tenantId, string $key): ?int
    {
        $value = $this->features($tenantId)[$key] ?? null;

        return $value === null || $value === 'unlimited' ? null : (int) $value;
    }

    public function allows(string $tenantId, string $key): bool
    {
        $value = $this->features($tenantId)[$key] ?? false;

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function usage(string $tenantId, string $key): int
    {
        return match ($key) {
            'branches' => DB::table('branches')->where('tenant_id', $tenantId)->where('status', '!=', 'archived')->count(),
            'users' => DB::table('memberships')->where('tenant_id', $tenantId)->where('status', 'active')->count(),
            'doctors' => DB::table('membership_roles')
                ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
                ->join('memberships', 'memberships.id', '=', 'membership_roles.membership_id')
                ->where('memberships.tenant_id', $tenantId)
                ->where('memberships.status', 'active')
                ->where('roles.slug', 'dentist')
                ->distinct()
                ->count('memberships.id'),
            'patients' => DB::table('patients')->where('tenant_id', $tenantId)->whereNull('archived_at')->count(),
            'storage_mb' => (int) ceil((int) DB::table('file_objects')->where('tenant_id', $tenantId)->sum('size_bytes') / 1048576),
            'sms_reminders' => (int) DB::table('tenant_usage_counters')
                ->where('tenant_id', $tenantId)
                ->where('feature_key', 'sms_reminders')
                ->where('period_key', now()->format('Y-m'))
                ->value('usage_count'),
            default => 0,
        };
    }

    public function assertWithinLimit(string $tenantId, string $key, int $adding = 1): void
    {
        $limit = $this->limit($tenantId, $key);
        if ($limit === null) {
            return;
        }

        abort_if($this->usage($tenantId, $key) + $adding > $limit, 422, 'PLAN_LIMIT_REACHED');
    }

    public function assertFeatureEnabled(string $tenantId, string $key): void
    {
        abort_unless($this->allows($tenantId, $key), 403, 'FEATURE_NOT_IN_PLAN');
    }

    public function assertStorageAvailable(string $tenantId, float $additionalMb): void
    {
        $limit = $this->limit($tenantId, 'storage_mb');
        if ($limit === null) {
            return;
        }

        $usedMb = (float) DB::table('file_objects')->where('tenant_id', $tenantId)->sum('size_bytes') / 1048576;

        abort_if($usedMb + $additionalMb > $limit, 422, 'PLAN_LIMIT_REACHED');
    }

    public function isSuspended(string $tenantId): bool
    {
        $subscription = $this->activeSubscription($tenantId);

        return $subscription === null || in_array($subscription->status, ['suspended', 'cancelled', 'expired'], true);
    }

    public function incrementUsage(string $tenantId, string $key, int $amount = 1): void
    {
        $period = now()->format('Y-m');
        $row = DB::table('tenant_usage_counters')
            ->where('tenant_id', $tenantId)
            ->where('feature_key', $key)
            ->where('period_key', $period)
            ->first();

        if ($row) {
            DB::table('tenant_usage_counters')->where('id', $row->id)->increment('usage_count', $amount);
        } else {
            DB::table('tenant_usage_counters')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'feature_key' => $key,
                'period_key' => $period,
                'usage_count' => $amount,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function snapshot(string $tenantId): array
    {
        $subscription = $this->activeSubscription($tenantId);
        $plan = $subscription?->plan;
        $limits = [];
        foreach (array_merge(self::LIMITS, self::FLAGS) as $key) {
            $limits[$key] = [
                'limit' => in_array($key, self::LIMITS, true) ? $this->limit($tenantId, $key) : null,
                'enabled' => in_array($key, self::FLAGS, true) ? $this->allows($tenantId, $key) : null,
                'used' => in_array($key, self::LIMITS, true) ? $this->usage($tenantId, $key) : null,
            ];
        }

        return [
            'plan' => $plan ? ['id' => $plan->id, 'code' => $plan->code, 'name' => $plan->name] : null,
            'subscription' => $subscription,
            'features' => $limits,
            'suspended' => $this->isSuspended($tenantId),
        ];
    }
}
