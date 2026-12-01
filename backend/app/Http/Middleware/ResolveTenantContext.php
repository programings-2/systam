<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\PlatformStaff;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401, 'UNAUTHENTICATED');
        abort_unless($user->status === 'active', 403, 'ACCOUNT_DISABLED');

        $platform = PlatformStaff::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        $tenantHeader = $request->header('X-Tenant-Id');
        $branchHeader = $request->header('X-Branch-Id');

        $membership = null;
        $tenant = null;
        $supportGrant = [];

        if ($tenantHeader !== null) {
            $membership = Membership::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where('tenant_id', $tenantHeader)
                ->where('status', 'active')
                ->first();
        }

        if (! $membership && $platform && $tenantHeader) {
            $grant = SupportAccessGrant::query()
                ->where('tenant_id', $tenantHeader)
                ->where('support_user_id', $user->id)
                ->whereNull('revoked_at')
                ->where('starts_at', '<=', now())
                ->where('expires_at', '>', now())
                ->first();

            if ($grant) {
                $tenant = Tenant::query()->find($tenantHeader);
                $supportGrant = [
                    'id' => $grant->id,
                    'permissions' => (array) ($grant->scope['permissions'] ?? []),
                ];
            }
        }

        if ($membership) {
            $tenant = Tenant::query()->find($membership->tenant_id);
        }

        if ($tenantHeader !== null && $tenant === null) {
            abort(403, 'TENANT_FORBIDDEN');
        }

        if ($tenantHeader === null && ! $membership && ! $platform) {
            $membership = Membership::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->orderByDesc('is_owner')
                ->orderBy('created_at')
                ->first();
        }

        if ($membership) {
            $tenant = Tenant::query()->find($membership->tenant_id);
        }

        abort_if($tenant === null && $platform === null, 403, 'NO_ACTIVE_MEMBERSHIP');

        if ($tenant && $membership) {
            abort_if($tenant->status === 'archived', 403, 'TENANT_SUSPENDED');
            if ($tenant->status === 'suspended' && ! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
                abort(403, 'TENANT_SUSPENDED');
            }
        }

        $activeBranchId = null;
        if ($membership) {
            if ($branchHeader) {
                $allowed = $membership->is_owner
                    ? Branch::withoutTenancy(fn () => Branch::query()->where('tenant_id', $tenant->id)->whereKey($branchHeader)->exists())
                    : \DB::table('membership_branches')->where('membership_id', $membership->id)->where('branch_id', $branchHeader)->exists();
                abort_unless($allowed, 403, 'BRANCH_FORBIDDEN');
                $activeBranchId = $branchHeader;
            } else {
                $activeBranchId = Branch::withoutTenancy(fn () => Branch::query()
                    ->where('tenant_id', $tenant->id)
                    ->orderByDesc('is_primary')
                    ->orderBy('name')
                    ->value('id'));
            }
        }

        $context = new TenantContext(
            user: $user,
            membership: $membership,
            tenant: $tenant,
            activeBranchId: $activeBranchId,
            isPlatformStaff: $platform !== null,
            platformRoleId: $platform?->role_id,
            supportGrant: $supportGrant,
        );

        app()->instance(TenantContext::class, $context);
        $request->attributes->set('tenant_context', $context);

        $response = $next($request);

        TenantContext::forget();

        return $response;
    }
}
