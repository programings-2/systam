<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePlatformStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = TenantContext::current();

        abort_unless($context?->isPlatformStaff === true && ! $context->supportGrant, 403, 'PLATFORM_ONLY');

        return $next($request);
    }
}
