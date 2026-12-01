<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Service;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Service::query()->orderBy('category')->orderBy('name');

        if ($request->boolean('active_only', true)) {
            $query->where('is_active', true);
        }
        if ($request->filled('search')) {
            $search = '%'.strtolower($request->string('search')).'%';
            $query->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$search])->orWhereRaw('lower(code) like ?', [$search]));
        }

        return $this->ok($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'default_duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'default_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        abort_if(Service::query()->where('code', strtoupper($data['code']))->exists(), 422, 'CONFLICT');

        $service = Service::query()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'code' => strtoupper($data['code']),
        ]);

        AuditLogger::log('service.created', $service, ['code' => $service->code]);

        return $this->created($service);
    }

    public function update(Request $request, Service $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'category' => ['sometimes', 'nullable', 'string', 'max:80'],
            'default_duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:480'],
            'default_price' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $service->update($data);
        AuditLogger::log('service.updated', $service, ['keys' => array_keys($data)]);

        return $this->ok($service->fresh());
    }

    public function destroy(Service $service): JsonResponse
    {
        $service->update(['is_active' => false]);
        AuditLogger::log('service.deactivated', $service);

        return $this->ok(['message' => 'تم تعطيل الخدمة']);
    }
}
