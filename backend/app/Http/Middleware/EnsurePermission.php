<?php

namespace App\Http\Middleware;

use App\Support\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $context = TenantContext::current();
        abort_if($context === null, 401, 'UNAUTHENTICATED');

        $required = explode('|', $permissions);

        if (! $context->hasAnyPermission($required)) {
            if ($context->isPlatformStaff && ! $context->supportGrant) {
                AuditLogger::log('permission.denied', null, ['required' => $required]);
            }
            abort(403, 'PERMISSION_DENIED');
        }

        return $next($request);
    }
}
