<?php

namespace App\Support\Tenancy;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Request-scoped tenant context resolved on the server from the authenticated
 * user's active membership. Never trust tenant_id supplied by the client.
 */
final class TenantContext
{
    /** @var array<int, string>|null */
    private ?array $permissionCache = null;

    /** @var array<int, string>|null */
    private ?array $branchCache = null;

    public function __construct(
        public readonly ?User $user = null,
        public readonly ?Membership $membership = null,
        public readonly ?Tenant $tenant = null,
        public readonly ?string $activeBranchId = null,
        public readonly bool $isPlatformStaff = false,
        public readonly ?string $platformRoleId = null,
        public readonly array $supportGrant = [],
    ) {
    }

    public static function current(): ?self
    {
        return app()->bound(self::class) ? app(self::class) : null;
    }

    public static function forget(): void
    {
        app()->forgetInstance(self::class);
    }

    public function tenantId(): ?string
    {
        return $this->tenant?->id;
    }

    public function membershipId(): ?string
    {
        return $this->membership?->id;
    }

    public function userId(): ?string
    {
        return $this->user?->id;
    }

    /** @return array<int, string> */
    public function branchIds(): array
    {
        if (! $this->membership) {
            return [];
        }

        return $this->branchCache ??= DB::table('membership_branches')
            ->where('membership_id', $this->membership->id)
            ->pluck('branch_id')
            ->all();
    }

    public function canAccessAllBranches(): bool
    {
        return (bool) ($this->membership?->is_owner || $this->supportGrant || $this->isPlatformStaff);
    }

    public function canAccessBranch(?string $branchId): bool
    {
        if ($branchId === null) {
            return true;
        }
        if ($this->isPlatformStaff && ! $this->supportGrant) {
            return false;
        }
        if ($this->supportGrant) {
            return Branch::query()->where('tenant_id', $this->tenantId())->whereKey($branchId)->exists();
        }
        if ($this->membership?->is_owner) {
            return Branch::query()->where('tenant_id', $this->tenantId())->whereKey($branchId)->exists();
        }

        return in_array($branchId, $this->branchIds(), true);
    }

    /** @return array<int, string> */
    public function permissions(): array
    {
        if ($this->permissionCache !== null) {
            return $this->permissionCache;
        }

        if ($this->supportGrant) {
            $keys = array_values((array) ($this->supportGrant['permissions'] ?? []));
        } elseif ($this->isPlatformStaff) {
            $keys = $this->platformRoleId
                ? DB::table('role_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                    ->where('role_permissions.role_id', $this->platformRoleId)
                    ->pluck('permissions.key')
                    ->all()
                : [];
        } elseif ($this->membership) {
            $keys = DB::table('role_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->join('membership_roles', 'membership_roles.role_id', '=', 'role_permissions.role_id')
                ->where('membership_roles.membership_id', $this->membership->id)
                ->pluck('permissions.key')
                ->unique()
                ->values()
                ->all();

            if ($this->membership->is_owner) {
                $keys = array_values(array_unique(array_merge($keys, DB::table('permissions')
                    ->where('key', 'not like', 'platform.%')
                    ->pluck('key')->all())));
            }
        } else {
            $keys = [];
        }

        return $this->permissionCache = array_values(array_unique($keys));
    }

    public function hasPermission(string $key): bool
    {
        return in_array($key, $this->permissions(), true);
    }

    public function hasAnyPermission(array $keys): bool
    {
        foreach ($keys as $key) {
            if ($this->hasPermission($key)) {
                return true;
            }
        }

        return false;
    }

    public function assertPermission(string $key): void
    {
        abort_unless($this->hasPermission($key), 403, 'PERMISSION_DENIED');
    }

    public function assertBranch(?string $branchId): void
    {
        abort_unless($this->canAccessBranch($branchId), 403, 'BRANCH_FORBIDDEN');
    }
}
