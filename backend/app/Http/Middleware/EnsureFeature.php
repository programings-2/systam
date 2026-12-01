<?php

namespace App\Http\Middleware;

use App\Services\EntitlementsService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureFeature
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $context = TenantContext::current();

        if ($context?->tenantId() && ! $context->isPlatformStaff) {
            abort_unless($this->entitlements->allows($context->tenantId(), $feature), 403, 'FEATURE_NOT_IN_PLAN');
        }

        return $next($request);
    }
}
