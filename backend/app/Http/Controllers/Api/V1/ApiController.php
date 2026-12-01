<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

abstract class ApiController extends Controller
{
    protected function ctx(): TenantContext
    {
        $context = TenantContext::current();
        abort_if($context === null, 401, 'UNAUTHENTICATED');

        return $context;
    }

    protected function tenantId(): string
    {
        return (string) $this->ctx()->tenantId();
    }

    protected function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    protected function created(mixed $data): JsonResponse
    {
        return $this->ok($data, 201);
    }

    protected function paginate(LengthAwarePaginator $paginator, array $extra = []): JsonResponse
    {
        return response()->json([
            'data' => $paginator->items(),
            'meta' => array_merge([
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ], $extra),
        ]);
    }

    protected function assertPatientInTenant(string $patientId): void
    {
        abort_unless(Patient::query()->whereKey($patientId)->exists(), 404, 'NOT_FOUND');
    }

    protected function perPage(Request $request, int $default = 25): int
    {
        return min(max((int) $request->query('per_page', $default), 1), 100);
    }

    protected function requestedBranch(Request $request): ?string
    {
        $branchId = $request->query('branch_id', $request->input('branch_id'));
        if ($branchId === null || $branchId === '') {
            return $this->ctx()->canAccessAllBranches() ? null : $this->ctx()->activeBranchId;
        }

        $this->ctx()->assertBranch((string) $branchId);

        return (string) $branchId;
    }

    protected function branchId(Request $request): ?string
    {
        $requested = $request->input('branch_id');

        return $requested ? (string) $requested : $this->ctx()->activeBranchId;
    }
}
