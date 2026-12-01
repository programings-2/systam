<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Branch;
use App\Models\DoctorSchedule;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Role;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use App\Support\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = StaffProfile::query()->with('user')->orderBy('created_at');

        if ($request->filled('branch_id')) {
            $branchId = $request->string('branch_id');
            $this->ctx()->assertBranch($branchId);
            $query->whereHas('assignments', fn ($q) => $q->where('branch_id', $branchId));
        }

        $profiles = $query->get()->map(fn (StaffProfile $profile) => $this->staffPayload($profile));

        return $this->ok($profiles);
    }

    public function show(StaffProfile $staffProfile): JsonResponse
    {
        return $this->ok($this->staffPayload($staffProfile));
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'role_id' => ['required', 'uuid'],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['uuid'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:120'],
        ]);

        $role = Role::query()->whereKey($data['role_id'])->firstOrFail();
        abort_if($role->slug === 'tenant_owner', 422, 'OWNER_ROLE_INVITE');

        $this->assertCanGrant($role->permissions->pluck('key')->all());

        foreach ($data['branch_ids'] as $branchId) {
            $this->ctx()->assertBranch($branchId);
        }

        $this->entitlements->assertWithinLimit($this->tenantId(), 'users');

        abort_if(
            Invitation::query()->where('email', strtolower($data['email']))->where('status', 'pending')->where('expires_at', '>', now())->exists(),
            422,
            'INVITATION_ALREADY_PENDING',
        );

        $token = Str::random(64);

        $invitation = Invitation::query()->create([
            'tenant_id' => $this->tenantId(),
            'email' => strtolower($data['email']),
            'token_hash' => hash('sha256', $token),
            'role_id' => $role->id,
            'branch_ids' => $data['branch_ids'],
            'status' => 'pending',
            'expires_at' => now()->addDays(7),
            'created_by' => $this->ctx()->userId(),
        ]);

        $tenantName = $this->ctx()->tenant->name;
        Mail::raw(
            "دعوة للانضمام إلى {$tenantName} على SQURTX Dental Cloud.\n\nرمز الدعوة (صالح 7 أيام):\n{$token}",
            fn ($message) => $message->to($data['email'])->subject('دعوة للانضمام إلى فريق العيادة'),
        );

        AuditLogger::log('staff.invited', $invitation, ['role' => $role->slug, 'email_hash' => hash('sha256', $data['email'])]);

        return $this->created([
            'invitation' => $invitation,
            'debug' => app()->environment(['local', 'testing']) ? ['token' => $token] : null,
        ]);
    }

    public function invitations(): JsonResponse
    {
        $invitations = Invitation::query()->with('role')->orderByDesc('created_at')->get();

        return $this->ok($invitations);
    }

    public function revokeInvitation(Invitation $invitation): JsonResponse
    {
        $invitation->update(['status' => 'revoked']);
        AuditLogger::log('staff.invitation_revoked', $invitation);

        return $this->ok(['message' => 'تم إلغاء الدعوة']);
    }

    public function update(Request $request, StaffProfile $staffProfile): JsonResponse
    {
        $data = $request->validate([
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:120'],
            'license_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'employee_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'employment_status' => ['sometimes', 'in:active,inactive,on_leave'],
            'role_ids' => ['sometimes', 'array', 'min:1'],
            'role_ids.*' => ['uuid'],
            'branch_ids' => ['sometimes', 'array', 'min:1'],
            'branch_ids.*' => ['uuid'],
        ]);

        $membership = Membership::query()->where('tenant_id', $this->tenantId())->where('user_id', $staffProfile->user_id)->firstOrFail();
        abort_if($membership->is_owner, 422, 'OWNER_PROTECTED');

        if (isset($data['role_ids'])) {
            $roles = Role::query()->whereIn('id', $data['role_ids'])->get();
            abort_if($roles->count() !== count($data['role_ids']), 422, 'VALIDATION_ERROR');
            abort_if($roles->contains(fn (Role $role) => $role->slug === 'tenant_owner'), 422, 'OWNER_ROLE_INVITE');
            $this->assertCanGrant($roles->flatMap->permissions->pluck('key')->unique()->all());
        }

        if (isset($data['branch_ids'])) {
            foreach ($data['branch_ids'] as $branchId) {
                $this->ctx()->assertBranch($branchId);
            }
        }

        DB::transaction(function () use ($data, $staffProfile, $membership) {
            $staffProfile->update(array_intersect_key($data, array_flip([
                'job_title', 'specialty', 'license_number', 'employee_code', 'employment_status',
            ])));

            if (isset($data['role_ids'])) {
                DB::table('membership_roles')->where('membership_id', $membership->id)->delete();
                foreach ($data['role_ids'] as $roleId) {
                    DB::table('membership_roles')->insert(['membership_id' => $membership->id, 'role_id' => $roleId]);
                }
            }

            if (isset($data['branch_ids'])) {
                DB::table('membership_branches')->where('membership_id', $membership->id)->delete();
                foreach ($data['branch_ids'] as $branchId) {
                    DB::table('membership_branches')->insert(['membership_id' => $membership->id, 'branch_id' => $branchId]);
                }
            }

            if (($data['employment_status'] ?? null) === 'inactive') {
                $membership->update(['status' => 'inactive']);
            }
        });

        AuditLogger::log('staff.updated', $staffProfile, ['keys' => array_keys($data)]);

        return $this->ok($this->staffPayload($staffProfile->fresh()));
    }

    public function deactivate(StaffProfile $staffProfile): JsonResponse
    {
        $membership = Membership::query()->where('tenant_id', $this->tenantId())->where('user_id', $staffProfile->user_id)->firstOrFail();
        abort_if($membership->is_owner, 422, 'OWNER_PROTECTED');

        $membership->update(['status' => 'inactive']);
        $staffProfile->update(['employment_status' => 'inactive']);

        DB::table('personal_access_tokens')->where('tokenable_id', $staffProfile->user_id)->delete();

        AuditLogger::log('staff.deactivated', $staffProfile, ['user_id' => $staffProfile->user_id]);

        return $this->ok(['message' => 'تم تعطيل الموظف وإلغاء جلساته']);
    }

    public function roles(): JsonResponse
    {
        $roles = Role::query()->with('permissions')->orderByDesc('is_system')->orderBy('name')->get();

        return $this->ok($roles->map(fn (Role $role) => [
            'id' => $role->id,
            'name' => $role->name,
            'slug' => $role->slug,
            'is_system' => $role->is_system,
            'permissions' => $role->permissions->pluck('key')->values(),
        ]));
    }

    public function storeRole(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,key'],
        ]);

        $keys = array_values(array_diff($data['permissions'], ['platform.*']));
        $this->assertCanGrant($keys);

        $base = Str::slug($data['name']) ?: 'role';
        $slug = $base;
        $i = 1;
        while (Role::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $role = Role::query()->create([
            'tenant_id' => $this->tenantId(),
            'name' => $data['name'],
            'slug' => $slug,
            'is_system' => false,
        ]);

        $ids = DB::table('permissions')->whereIn('key', $keys)->pluck('id');
        foreach ($ids as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id]);
        }

        AuditLogger::log('role.created', $role, ['permissions' => $keys]);

        return $this->created($role->load('permissions'));
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        abort_if($role->is_system, 422, 'SYSTEM_ROLE_IMMUTABLE');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:permissions,key'],
        ]);

        if (isset($data['permissions'])) {
            $this->assertCanGrant($data['permissions']);
        }

        DB::transaction(function () use ($role, $data) {
            if (isset($data['name'])) {
                $role->update(['name' => $data['name']]);
            }
            if (isset($data['permissions'])) {
                DB::table('role_permissions')->where('role_id', $role->id)->delete();
                $ids = DB::table('permissions')->whereIn('key', $data['permissions'])->pluck('id');
                foreach ($ids as $id) {
                    DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id]);
                }
            }
        });

        AuditLogger::log('role.updated', $role, ['keys' => array_keys($data)]);

        return $this->ok($role->fresh('permissions'));
    }

    public function destroyRole(Role $role): JsonResponse
    {
        abort_if($role->is_system, 422, 'SYSTEM_ROLE_IMMUTABLE');
        abort_if(DB::table('membership_roles')->where('role_id', $role->id)->exists(), 422, 'ROLE_IN_USE');

        $role->delete();
        AuditLogger::log('role.deleted', null, ['role_id' => $role->id, 'name' => $role->name]);

        return $this->ok(['message' => 'تم حذف الدور']);
    }

    public function permissions(): JsonResponse
    {
        $permissions = DB::table('permissions')
            ->orderBy('group')
            ->orderBy('key')
            ->get()
            ->groupBy('group');

        return $this->ok($permissions);
    }

    public function doctors(Request $request): JsonResponse
    {
        $branchId = $this->requestedBranch($request);

        $dentistRole = Role::query()->where('slug', 'dentist')->first();
        if (! $dentistRole) {
            return $this->ok([]);
        }

        $memberships = Membership::query()
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $dentistRole->id))
            ->with(['user', 'branches'])
            ->get();

        if ($branchId) {
            $memberships = $memberships->filter(fn (Membership $m) => $m->branches->contains('id', $branchId) || $m->is_owner);
        }

        $schedules = DoctorSchedule::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get()
            ->groupBy('doctor_user_id');

        return $this->ok($memberships->map(fn (Membership $m) => [
            'user_id' => $m->user_id,
            'name' => $m->user?->name,
            'email' => $m->user?->email,
            'branches' => $m->branches->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name]),
            'schedules' => $schedules->get($m->user_id, collect())->map(fn (DoctorSchedule $s) => [
                'id' => $s->id,
                'branch_id' => $s->branch_id,
                'weekday' => $s->weekday,
                'start_time' => $s->start_time,
                'end_time' => $s->end_time,
                'effective_from' => $s->effective_from,
                'effective_to' => $s->effective_to,
            ])->values(),
        ])->values());
    }

    public function saveSchedules(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_user_id' => ['required', 'uuid'],
            'branch_id' => ['required', 'uuid'],
            'schedules' => ['present', 'array'],
            'schedules.*.weekday' => ['required', 'integer', 'between:0,6'],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.effective_from' => ['nullable', 'date'],
            'schedules.*.effective_to' => ['nullable', 'date'],
        ]);

        $this->ctx()->assertBranch($data['branch_id']);

        $exists = Membership::query()
            ->where('tenant_id', $this->tenantId())
            ->where('user_id', $data['doctor_user_id'])
            ->exists();
        abort_unless($exists, 422, 'VALIDATION_ERROR');

        DB::transaction(function () use ($data) {
            DoctorSchedule::query()
                ->where('doctor_user_id', $data['doctor_user_id'])
                ->where('branch_id', $data['branch_id'])
                ->delete();

            foreach ($data['schedules'] as $schedule) {
                DoctorSchedule::query()->create([
                    'tenant_id' => $this->tenantId(),
                    'branch_id' => $data['branch_id'],
                    'doctor_user_id' => $data['doctor_user_id'],
                    'weekday' => $schedule['weekday'],
                    'start_time' => $schedule['start_time'],
                    'end_time' => $schedule['end_time'],
                    'effective_from' => $schedule['effective_from'] ?? null,
                    'effective_to' => $schedule['effective_to'] ?? null,
                ]);
            }
        });

        AuditLogger::log('doctor.schedules_updated', null, [
            'doctor_user_id' => $data['doctor_user_id'],
            'branch_id' => $data['branch_id'],
            'count' => count($data['schedules']),
        ]);

        return $this->ok(['message' => 'تم حفظ الجدول']);
    }

    private function staffPayload(StaffProfile $profile): array
    {
        $membership = Membership::withoutTenancy(fn () => Membership::query()
            ->where('tenant_id', $profile->tenant_id)
            ->where('user_id', $profile->user_id)
            ->with(['roles', 'branches'])
            ->first());

        return [
            'id' => $profile->id,
            'user' => [
                'id' => $profile->user?->id,
                'name' => $profile->user?->name,
                'email' => $profile->user?->email,
                'phone' => $profile->user?->phone,
            ],
            'employee_code' => $profile->employee_code,
            'job_title' => $profile->job_title,
            'specialty' => $profile->specialty,
            'license_number' => $profile->license_number,
            'employment_status' => $profile->employment_status,
            'hire_date' => $profile->hire_date,
            'membership' => $membership ? [
                'id' => $membership->id,
                'status' => $membership->status,
                'is_owner' => $membership->is_owner,
                'roles' => $membership->roles->map(fn (Role $role) => [
                    'id' => $role->id, 'name' => $role->name, 'slug' => $role->slug,
                ]),
                'branches' => $membership->branches->map(fn (Branch $branch) => [
                    'id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code,
                ]),
            ] : null,
        ];
    }

    private function assertCanGrant(array $permissionKeys): void
    {
        if ($this->ctx()->membership?->is_owner) {
            return;
        }

        $missing = array_values(array_diff(array_unique($permissionKeys), $this->ctx()->permissions()));
        abort_if($missing !== [], 403, 'PERMISSION_ESCALATION');
    }
}
