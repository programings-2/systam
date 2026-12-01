<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invitation;
use App\Models\Membership;
use App\Models\PlatformStaff;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSession;
use App\Services\TenantProvisioner;
use App\Services\TotpService;
use App\Support\AuditLogger;
use App\Support\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function __construct(
        private readonly TenantProvisioner $provisioner,
        private readonly TotpService $totp,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'clinic_name' => ['required', 'string', 'max:160'],
            'branch_name' => ['nullable', 'string', 'max:160'],
            'owner_name' => ['required', 'string', 'max:160'],
            'owner_email' => ['required', 'email', 'max:190'],
            'owner_phone' => ['nullable', 'string', 'max:32'],
            'owner_password' => ['required', 'string', 'min:8', 'confirmed'],
            'currency' => ['nullable', 'string', 'size:3'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'plan_code' => ['nullable', 'string', 'max:32'],
        ]);

        $result = $this->provisioner->provision([
            'name' => $data['clinic_name'],
            'branch_name' => $data['branch_name'] ?? null,
            'owner_name' => $data['owner_name'],
            'owner_email' => $data['owner_email'],
            'owner_phone' => $data['owner_phone'] ?? null,
            'owner_password' => $data['owner_password'],
            'currency' => $data['currency'] ?? 'YER',
            'timezone' => $data['timezone'] ?? 'Asia/Aden',
            'plan_code' => $data['plan_code'] ?? 'starter',
        ]);

        $verificationCode = $this->issueVerificationCode($result['user']->id, 'email');

        AuditLogger::log('auth.register', $result['tenant'], [
            'branch_id' => $result['branch']->id,
        ], $result['branch']->id, $result['tenant']->id, $result['user']->id);

        $token = $this->issueToken($result['user'], $request);

        return $this->created([
            'token' => $token['plain_text'],
            'token_type' => 'Bearer',
            'user' => $this->userPayload($result['user']),
            'memberships' => $this->membershipsFor($result['user']),
            'verification' => $this->debugPayload(['channel' => 'email', 'code' => $verificationCode]),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'tenant_id' => ['nullable', 'uuid'],
            'mfa_code' => ['nullable', 'string', 'max:16'],
        ]);

        $user = User::query()->whereRaw('lower(email) = ?', [strtolower($data['email'])])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            AuditLogger::log('auth.login_failed', null, ['email_hash' => hash('sha256', strtolower($data['email']))]);

            abort(401, 'INVALID_CREDENTIALS');
        }

        abort_unless($user->status === 'active', 403, 'ACCOUNT_DISABLED');

        if ($user->mfa_enabled_at) {
            if (blank($data['mfa_code'] ?? null)) {
                return response()->json([
                    'message' => 'رمز المصادقة الثنائية مطلوب',
                    'code' => 'MFA_REQUIRED',
                    'mfa_required' => true,
                ], 428);
            }

            $valid = preg_match('/^\d{6}$/', $data['mfa_code'])
                ? $this->totp->verify($user, $data['mfa_code'])
                : $this->totp->verifyRecoveryCode($user, $data['mfa_code']);

            if (! $valid) {
                AuditLogger::log('auth.mfa_failed', $user, [], null, $data['tenant_id'] ?? null, $user->id);
                abort(422, 'INVALID_MFA_CODE');
            }

            $user->forceFill(['mfa_last_used_at' => now()])->save();
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $this->issueToken($user, $request);

        AuditLogger::log('auth.login', $user, [], null, $data['tenant_id'] ?? null, $user->id);

        return $this->ok([
            'token' => $token['plain_text'],
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
            'memberships' => $this->membershipsFor($user),
            'platform' => $this->platformPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $context = $this->ctx();
        $user = $context->user;

        return $this->ok([
            'user' => $this->userPayload($user),
            'memberships' => $this->membershipsFor($user),
            'platform' => $this->platformPayload($user),
            'active' => [
                'tenant' => $context->tenant ? [
                    'id' => $context->tenant->id,
                    'name' => $context->tenant->name,
                    'slug' => $context->tenant->slug,
                    'currency' => $context->tenant->currency,
                    'timezone' => $context->tenant->timezone,
                ] : null,
                'membership_id' => $context->membershipId(),
                'branch_id' => $context->activeBranchId,
                'is_owner' => (bool) $context->membership?->is_owner,
                'permissions' => $context->permissions(),
                'is_support_session' => $context->supportGrant !== [],
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token) {
            TenantScope::withBypass(fn () => UserSession::query()
                ->where('personal_access_token_id', $token->id)
                ->update(['revoked_at' => now()]));
            $token->delete();
        }

        AuditLogger::log('auth.logout', $request->user());

        return $this->ok(['message' => 'تم تسجيل الخروج']);
    }

    public function sessions(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        $sessions = TenantScope::withBypass(fn () => UserSession::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (UserSession $session) => [
                'id' => $session->id,
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'created_at' => $session->created_at,
                'revoked_at' => $session->revoked_at,
                'is_current' => $token && $session->personal_access_token_id === $token->id,
            ]));

        return $this->ok($sessions);
    }

    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        $session = TenantScope::withBypass(fn () => UserSession::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($sessionId)
            ->firstOrFail());

        $session->update(['revoked_at' => now()]);

        if ($session->personal_access_token_id) {
            DB::table('personal_access_tokens')->where('id', $session->personal_access_token_id)->delete();
        }

        AuditLogger::log('auth.session_revoked', $session, ['session_id' => $session->id]);

        return $this->ok(['message' => 'تم إنهاء الجلسة']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['كلمة المرور الحالية غير صحيحة']]);
        }

        $user->update(['password' => $data['password']]);
        AuditLogger::log('auth.password_changed', $user);

        return $this->ok(['message' => 'تم تحديث كلمة المرور']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::query()->whereRaw('lower(email) = ?', [strtolower($data['email'])])->first();

        $debug = null;
        if ($user) {
            $token = Str::random(64);
            Cache::put('password-reset:'.hash('sha256', $token), $user->id, 3600);

            Mail::raw(
                "SQURTX Dental Cloud\n\nرمز إعادة تعيين كلمة المرور (صالح لمدة ساعة):\n{$token}\n\nإذا لم تطلب ذلك تجاهل الرسالة.",
                fn ($message) => $message->to($user->email)->subject('إعادة تعيين كلمة المرور'),
            );

            AuditLogger::log('auth.password_reset_requested', $user, [], null, null, $user->id);
            $debug = $this->debugPayload(['reset_token' => $token]);
        }

        return $this->ok([
            'message' => 'إذا كان البريد مسجلاً فسيتم إرسال رابط إعادة التعيين',
            'debug' => $debug,
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $key = 'password-reset:'.hash('sha256', $data['token']);
        $userId = Cache::pull($key);
        abort_unless($userId !== null, 422, 'INVALID_TOKEN');

        $user = User::query()->findOrFail($userId);
        abort_unless(strtolower($user->email) === strtolower($data['email']), 422, 'INVALID_TOKEN');

        $user->update(['password' => $data['password']]);
        DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->delete();
        AuditLogger::log('auth.password_reset', $user, [], null, null, $user->id);

        return $this->ok(['message' => 'تم إعادة تعيين كلمة المرور، يرجى تسجيل الدخول']);
    }

    public function verifyContact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:email,phone'],
            'code' => ['nullable', 'string', 'max:12'],
        ]);

        $user = $request->user();
        $key = "contact-verification:{$user->id}:{$data['channel']}";

        if (empty($data['code'])) {
            $code = $this->issueVerificationCode($user->id, $data['channel']);

            return $this->ok([
                'message' => 'تم إرسال رمز التحقق',
                'debug' => $this->debugPayload(['code' => $code]),
            ]);
        }

        $expected = Cache::get($key);
        abort_unless($expected !== null && hash_equals($expected, $data['code']), 422, 'INVALID_TOKEN');

        Cache::forget($key);
        $user->update([$data['channel'] === 'email' ? 'email_verified_at' : 'phone_verified_at' => now()]);
        AuditLogger::log('auth.contact_verified', $user, ['channel' => $data['channel']]);

        return $this->ok(['message' => 'تم التحقق من بيانات التواصل']);
    }

    public function acceptInvitation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'name' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $invitation = Invitation::withoutTenancy(fn () => Invitation::query()
            ->where('token_hash', hash('sha256', $data['token']))
            ->first());

        abort_if($invitation === null, 422, 'INVITATION_INVALID');
        abort_if($invitation->status !== 'pending', 422, 'INVITATION_INVALID');
        abort_if($invitation->expires_at->isPast(), 422, 'INVITATION_EXPIRED');

        $user = $invitation->email
            ? User::query()->whereRaw('lower(email) = ?', [strtolower($invitation->email)])->first()
            : null;

        if ($user) {
            abort_unless(Hash::check($data['password'], $user->password) || $user->password === null, 422, 'INVITATION_EMAIL_EXISTS');
            $user->update(['name' => $data['name']]);
        } else {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'password' => $data['password'],
                'status' => 'active',
            ]);
        }

        $result = DB::transaction(function () use ($invitation, $user) {
            $membership = Membership::withoutTenancy(fn () => Membership::query()->firstOrCreate(
                ['tenant_id' => $invitation->tenant_id, 'user_id' => $user->id],
                ['status' => 'active', 'is_owner' => false, 'joined_at' => now()],
            ));

            if ($invitation->role_id) {
                DB::table('membership_roles')->insertOrIgnore([
                    'membership_id' => $membership->id,
                    'role_id' => $invitation->role_id,
                ]);
            }

            foreach ((array) ($invitation->branch_ids ?? []) as $branchId) {
                DB::table('membership_branches')->insertOrIgnore([
                    'membership_id' => $membership->id,
                    'branch_id' => $branchId,
                ]);
            }

            $invitation->update(['status' => 'accepted', 'accepted_at' => now()]);

            return $membership;
        });

        AuditLogger::log('auth.invitation_accepted', $result, ['invitation_id' => $invitation->id], null, $invitation->tenant_id, $user->id);

        $token = $this->issueToken($user, $request);

        return $this->ok([
            'token' => $token['plain_text'],
            'token_type' => 'Bearer',
            'user' => $this->userPayload($user),
            'memberships' => $this->membershipsFor($user),
        ]);
    }

    public function mfaStatus(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->ok([
            'enabled' => (bool) $user->mfa_enabled_at,
            'enabled_at' => $user->mfa_enabled_at,
            'recovery_codes_remaining' => count($user->mfa_recovery_codes ?? []),
        ]);
    }

    public function mfaSetup(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->mfa_enabled_at, 422, 'MFA_ALREADY_ENABLED');

        $secret = $this->totp->generateSecret();
        $user->forceFill(['mfa_secret' => $this->totp->encryptSecret($secret)])->save();

        return $this->ok([
            'secret' => $secret,
            'otpauth_url' => $this->totp->otpauthUrl($user, $secret),
        ]);
    }

    public function mfaEnable(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        $user = $request->user();
        abort_if($user->mfa_enabled_at, 422, 'MFA_ALREADY_ENABLED');
        abort_unless($user->mfa_secret, 422, 'MFA_SETUP_REQUIRED');

        abort_unless($this->totp->verify($user, $data['code']), 422, 'INVALID_MFA_CODE');

        $codes = $this->totp->recoveryCodes();
        $user->forceFill([
            'mfa_enabled_at' => now(),
            'mfa_recovery_codes' => $codes['hashed'],
        ])->save();
        AuditLogger::log('auth.mfa_enabled', $user);

        return $this->ok([
            'message' => 'تم تفعيل المصادقة الثنائية',
            'recovery_codes' => $codes['plain'],
        ]);
    }

    public function mfaDisable(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string', 'max:16'],
        ]);
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['كلمة المرور غير صحيحة']]);
        }

        $valid = preg_match('/^\d{6}$/', $data['code'])
            ? $this->totp->verify($user, $data['code'])
            : $this->totp->verifyRecoveryCode($user, $data['code']);
        abort_unless($valid, 422, 'INVALID_MFA_CODE');

        $user->forceFill([
            'mfa_secret' => null,
            'mfa_enabled_at' => null,
            'mfa_recovery_codes' => null,
            'mfa_last_used_at' => null,
        ])->save();
        AuditLogger::log('auth.mfa_disabled', $user);

        return $this->ok(['message' => 'تم تعطيل المصادقة الثنائية']);
    }

    public function mfaRecoveryCodes(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'string', 'size:6'],
        ]);
        $user = $request->user();

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['كلمة المرور غير صحيحة']]);
        }
        abort_unless($this->totp->verify($user, $data['code']), 422, 'INVALID_MFA_CODE');

        $codes = $this->totp->recoveryCodes();
        $user->forceFill(['mfa_recovery_codes' => $codes['hashed']])->save();
        AuditLogger::log('auth.mfa_recovery_codes_regenerated', $user);

        return $this->ok(['recovery_codes' => $codes['plain']]);
    }

    private function issueToken(User $user, Request $request): array
    {
        $newToken = $user->createToken('spa', ['*'], now()->addDays(30));

        TenantScope::withBypass(fn () => UserSession::query()->create([
            'user_id' => $user->id,
            'tenant_id' => null,
            'session_hash' => hash('sha256', $newToken->plainTextToken),
            'personal_access_token_id' => $newToken->accessToken->id,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
        ]));

        return ['plain_text' => $newToken->plainTextToken];
    }

    private function issueVerificationCode(string $userId, string $channel): string
    {
        $code = (string) random_int(100000, 999999);
        Cache::put("contact-verification:{$userId}:{$channel}", $code, 900);

        $user = User::query()->find($userId);
        $destination = $channel === 'email' ? $user?->email : $user?->phone;

        if ($channel === 'email' && $destination) {
            Mail::raw("رمز التحقق الخاص بك في SQURTX Dental Cloud: {$code}", fn ($message) => $message->to($destination)->subject('رمز التحقق'));
        }

        return $code;
    }

    private function debugPayload(array $payload): ?array
    {
        return app()->environment(['local', 'testing']) ? $payload : null;
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'locale' => $user->locale,
            'email_verified_at' => $user->email_verified_at,
            'phone_verified_at' => $user->phone_verified_at,
            'last_login_at' => $user->last_login_at,
        ];
    }

    private function membershipsFor(User $user): array
    {
        return TenantScope::withBypass(function () use ($user) {
            $memberships = Membership::query()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->with(['tenant', 'roles', 'branches'])
                ->get();

            return $memberships->map(function (Membership $membership) {
                $permissions = DB::table('role_permissions')
                    ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                    ->join('membership_roles', 'membership_roles.role_id', '=', 'role_permissions.role_id')
                    ->where('membership_roles.membership_id', $membership->id)
                    ->pluck('permissions.key')
                    ->unique()
                    ->values()
                    ->all();

                if ($membership->is_owner) {
                    $permissions = array_values(array_unique(array_merge($permissions, DB::table('permissions')
                        ->where('key', 'not like', 'platform.%')
                        ->pluck('key')->all())));
                }

                return [
                    'id' => $membership->id,
                    'is_owner' => $membership->is_owner,
                    'tenant' => [
                        'id' => $membership->tenant?->id,
                        'name' => $membership->tenant?->name,
                        'slug' => $membership->tenant?->slug,
                        'currency' => $membership->tenant?->currency,
                        'timezone' => $membership->tenant?->timezone,
                        'status' => $membership->tenant?->status,
                    ],
                    'roles' => $membership->roles->map(fn (Role $role) => [
                        'id' => $role->id,
                        'name' => $role->name,
                        'slug' => $role->slug,
                    ])->values(),
                    'branches' => $membership->branches->map(fn ($branch) => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'code' => $branch->code,
                        'is_primary' => $branch->is_primary,
                    ])->values(),
                    'permissions' => array_values($permissions),
                ];
            })->values()->all();
        });
    }

    private function platformPayload(User $user): array
    {
        $staff = PlatformStaff::query()->where('user_id', $user->id)->where('status', 'active')->with('role')->first();

        if (! $staff) {
            return ['is_staff' => false, 'permissions' => []];
        }

        $permissions = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $staff->role_id)
            ->pluck('permissions.key')
            ->all();

        return [
            'is_staff' => true,
            'role' => $staff->role?->name,
            'permissions' => $permissions,
        ];
    }
}
