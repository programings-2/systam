<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Branch;
use App\Models\BranchSetting;
use App\Models\Room;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BranchController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Branch::query()->orderByDesc('is_primary')->orderBy('name');

        if (! $this->ctx()->membership?->is_owner) {
            $query->whereIn('id', $this->ctx()->branchIds());
        }

        if ($request->boolean('active_only', true)) {
            $query->where('status', '!=', 'archived');
        }

        $branches = $query->with('settings')->get()->map(fn (Branch $branch) => [
            ...$branch->only(['id', 'name', 'code', 'phone', 'address', 'timezone', 'is_primary', 'status']),
            'working_hours' => $branch->settings?->working_hours ?? [],
            'holiday_settings' => $branch->settings?->holiday_settings ?? [],
            'rooms_count' => Room::query()->where('branch_id', $branch->id)->where('status', 'active')->count(),
        ]);

        return $this->ok($branches);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['required', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'timezone'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $tenantId = $this->tenantId();
        $this->entitlements->assertWithinLimit($tenantId, 'branches');

        abort_if(
            Branch::query()->where('code', strtoupper($data['code']))->exists(),
            422,
            'VALIDATION_ERROR',
        );

        $branch = DB::transaction(function () use ($data, $tenantId) {
            $isPrimary = (bool) ($data['is_primary'] ?? false);

            if ($isPrimary) {
                Branch::query()->where('is_primary', true)->update(['is_primary' => false]);
            }

            return Branch::query()->create([
                'tenant_id' => $tenantId,
                'name' => $data['name'],
                'code' => strtoupper($data['code']),
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'timezone' => $data['timezone'] ?? $this->ctx()->tenant->timezone,
                'is_primary' => $isPrimary,
                'status' => 'active',
            ]);
        });

        BranchSetting::query()->create([
            'branch_id' => $branch->id,
            'working_hours' => [
                '0' => ['09:00', '17:00'], '1' => ['09:00', '17:00'], '2' => ['09:00', '17:00'],
                '3' => ['09:00', '17:00'], '4' => ['09:00', '17:00'], '5' => null, '6' => ['09:00', '13:00'],
            ],
            'holiday_settings' => ['holidays' => []],
            'updated_at' => now(),
        ]);

        if ($this->ctx()->membership && ! $this->ctx()->membership->is_owner) {
            DB::table('membership_branches')->insertOrIgnore([
                'membership_id' => $this->ctx()->membership->id,
                'branch_id' => $branch->id,
            ]);
        }

        AuditLogger::log('branch.created', $branch, ['code' => $branch->code], $branch->id);

        return $this->created($branch);
    }

    public function show(Branch $branch): JsonResponse
    {
        $this->ctx()->assertBranch($branch->id);

        return $this->ok([
            ...$branch->toArray(),
            'settings' => $branch->settings,
            'rooms' => Room::query()->where('branch_id', $branch->id)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        $this->ctx()->assertBranch($branch->id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'timezone' => ['sometimes', 'timezone'],
            'is_primary' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        DB::transaction(function () use ($branch, $data) {
            if (($data['is_primary'] ?? false) === true) {
                Branch::query()->where('id', '!=', $branch->id)->where('is_primary', true)->update(['is_primary' => false]);
            }
            $branch->update($data);
        });

        AuditLogger::log('branch.updated', $branch, ['keys' => array_keys($data)], $branch->id);

        return $this->ok($branch->fresh());
    }

    public function archive(Branch $branch): JsonResponse
    {
        $this->ctx()->assertBranch($branch->id);

        $activeBranches = Branch::query()->where('status', 'active')->count();
        abort_if($activeBranches <= 1, 422, 'LAST_BRANCH');
        abort_if($branch->is_primary, 422, 'PRIMARY_BRANCH');

        $branch->update(['status' => 'archived', 'is_primary' => false]);
        AuditLogger::log('branch.archived', $branch, [], $branch->id);

        return $this->ok(['message' => 'تم أرشفة الفرع']);
    }

    public function updateSettings(Request $request, Branch $branch): JsonResponse
    {
        $this->ctx()->assertBranch($branch->id);

        $data = $request->validate([
            'working_hours' => ['sometimes', 'array'],
            'holiday_settings' => ['sometimes', 'array'],
        ]);

        $setting = BranchSetting::query()->firstOrNew(['branch_id' => $branch->id]);
        $setting->working_hours = $data['working_hours'] ?? ($setting->working_hours ?? []);
        $setting->holiday_settings = $data['holiday_settings'] ?? ($setting->holiday_settings ?? []);
        $setting->updated_at = now();
        $setting->save();

        AuditLogger::log('branch.settings_updated', $branch, ['keys' => array_keys($data)], $branch->id);

        return $this->ok($setting);
    }

    public function rooms(Request $request): JsonResponse
    {
        $branchId = $this->requestedBranch($request);
        $query = Room::query()->orderBy('name');
        if ($branchId) {
            $query->where('branch_id', $branchId);
        } else {
            $query->whereIn('branch_id', $this->ctx()->branchIds() ?: ['00000000-0000-0000-0000-000000000000']);
        }

        return $this->ok($query->get());
    }

    public function storeRoom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:80'],
            'chair_code' => ['nullable', 'string', 'max:32'],
        ]);

        $this->ctx()->assertBranch($data['branch_id']);

        $room = Room::query()->create([
            'tenant_id' => $this->tenantId(),
            'branch_id' => $data['branch_id'],
            'name' => $data['name'],
            'chair_code' => $data['chair_code'] ?? null,
            'status' => 'active',
        ]);

        AuditLogger::log('room.created', $room, [], $room->branch_id);

        return $this->created($room);
    }

    public function updateRoom(Request $request, Room $room): JsonResponse
    {
        $this->ctx()->assertBranch($room->branch_id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'chair_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $room->update($data);

        return $this->ok($room->fresh());
    }

    public function destroyRoom(Room $room): JsonResponse
    {
        $this->ctx()->assertBranch($room->branch_id);
        $room->update(['status' => 'inactive']);
        AuditLogger::log('room.deactivated', $room, [], $room->branch_id);

        return $this->ok(['message' => 'تم تعطيل الغرفة']);
    }
}
