<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()->where('tenant_id', $this->tenantId())->with('actor:id,name,email');

        if ($request->filled('action')) {
            $query->where('action', 'like', $request->string('action').'%');
        }
        if ($request->filled('actor_user_id')) {
            $query->where('actor_user_id', $request->string('actor_user_id'));
        }
        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->string('entity_type'));
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date('date_from')->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date('date_to')->endOfDay());
        }

        $query->orderByDesc('created_at');

        return $this->paginate($query->paginate($this->perPage($request, 50)));
    }
}
