<?php

namespace App\Http\Middleware;

use App\Models\Patient;
use App\Models\PatientPortalAccount;
use App\Models\Tenant;
use App\Support\Portal\PortalContext;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolvePortalContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401, 'UNAUTHENTICATED');

        $account = PatientPortalAccount::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        abort_if($account === null, 403, 'PORTAL_ACCESS_DENIED');

        $tenant = Tenant::query()->find($account->tenant_id);
        abort_if($tenant === null || $tenant->status !== 'active', 403, 'TENANT_SUSPENDED');

        $patient = TenantScope::withBypass(fn () => Patient::query()
            ->where('tenant_id', $tenant->id)
            ->whereKey($account->patient_id)
            ->first());

        abort_if($patient === null || $patient->status === 'archived', 404);

        app()->instance(TenantContext::class, new TenantContext(user: $user, tenant: $tenant));
        app()->instance(PortalContext::class, new PortalContext($account, $patient, $tenant, $user));

        return $next($request);
    }
}
