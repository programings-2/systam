<?php

namespace App\Http\Middleware;

use App\Services\EntitlementsService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended or expired subscription blocks new writes but never destroys or
 * hides existing data, so clinics can read and export while they renew.
 */
final class EnsureSubscriptionActive
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $context = TenantContext::current();

        if ($context?->tenantId() && ! $context->isPlatformStaff && $request->method() !== 'GET') {
            abort_if($this->entitlements->isSuspended($context->tenantId()), 403, 'SUBSCRIPTION_INACTIVE');
        }

        return $next($request);
    }
}
