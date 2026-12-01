<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\TenantSetting;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function show(): JsonResponse
    {
        $tenant = $this->ctx()->tenant;
        $settings = TenantSetting::query()->find($tenant->id);

        $branches = \App\Models\Branch::query()
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_primary', 'status', 'phone', 'address', 'timezone']);

        return $this->ok([
            'tenant' => $tenant->only(['id', 'name', 'slug', 'legal_name', 'phone', 'email', 'country_code', 'timezone', 'default_locale', 'currency', 'status']),
            'settings' => $settings?->settings ?? [],
            'branches' => $branches,
            'entitlements' => $this->entitlements->snapshot($tenant->id),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'timezone' => ['sometimes', 'timezone'],
            'default_locale' => ['sometimes', 'in:ar,en'],
            'currency' => ['sometimes', 'string', 'size:3'],
        ]);

        $tenant = $this->ctx()->tenant;
        $before = $tenant->only(array_keys($data));
        $tenant->update($data);

        AuditLogger::log('tenant.updated', $tenant, ['before' => $before, 'after' => $data]);

        return $this->ok($tenant->fresh());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'invoice_due_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'reminder_hours_before' => ['sometimes', 'integer', 'min:1', 'max:720'],
            'appointment_slot_minutes' => ['sometimes', 'integer', 'in:10,15,20,30,45,60'],
            'payment_methods' => ['sometimes', 'array', 'min:1'],
            'payment_methods.*' => ['string', 'max:32'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'allow_double_booking' => ['sometimes', 'boolean'],
        ]);

        $tenant = $this->ctx()->tenant;
        $setting = TenantSetting::query()->find($tenant->id);
        $current = $setting?->settings ?? [];
        $merged = array_merge($current, $data);

        TenantSetting::query()->updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['settings' => $merged, 'updated_by' => $this->ctx()->userId(), 'updated_at' => now()],
        );

        AuditLogger::log('tenant.settings_updated', $tenant, ['keys' => array_keys($data)]);

        return $this->ok(['settings' => $merged]);
    }
}
