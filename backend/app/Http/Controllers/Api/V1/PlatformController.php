<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\PlatformPayment;
use App\Models\PlatformStaff;
use App\Models\Subscription;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantProvisioner;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use App\Support\Tenancy\TenantScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PlatformController extends ApiController
{
    public function __construct(private readonly TenantProvisioner $provisioner)
    {
    }

    public function dashboard(): JsonResponse
    {
        $tenants = Tenant::query()->get();
        $subscriptions = TenantScope::withBypass(fn () => Subscription::query()->with('plan')->get());

        $active = $subscriptions->whereIn('status', ['active', 'trialing']);
        $mrr = $active->sum(fn (Subscription $subscription) => (float) ($subscription->plan?->price ?? 0));

        $unpaid = (float) TenantScope::withBypass(fn () => PlatformInvoice::query()
            ->whereIn('status', ['issued', 'overdue'])
            ->sum('amount'));

        return $this->ok([
            'tenants' => [
                'total' => $tenants->count(),
                'active' => $tenants->where('status', 'active')->count(),
                'suspended' => $tenants->where('status', 'suspended')->count(),
                'trialing' => $tenants->where('status', 'trial')->count(),
                'new_last_30_days' => $tenants->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'subscriptions' => [
                'active' => $active->count(),
                'past_due' => $subscriptions->where('status', 'past_due')->count(),
                'cancel_at_period_end' => $subscriptions->where('cancel_at_period_end', true)->count(),
                'trial_ending_7_days' => $subscriptions->where('status', 'trialing')
                    ->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '<=', now()->addDays(7))
                    ->count(),
            ],
            'billing' => [
                'mrr' => round($mrr, 2),
                'arr' => round($mrr * 12, 2),
                'unpaid_invoices' => round($unpaid, 2),
                'currency' => 'YER',
            ],
            'generated_at' => now()->toIso8601String(),
        ]);
    }

    public function tenants(Request $request): JsonResponse
    {
        $query = Tenant::query()->with(['subscription.plan']);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('search')) {
            $search = '%'.mb_strtolower($request->string('search')).'%';
            $query->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$search])->orWhereRaw('lower(slug) like ?', [$search]));
        }

        $tenants = $query->orderByDesc('created_at')->paginate($this->perPage($request));

        $tenantIds = collect($tenants->items())->pluck('id');
        $counts = [
            'patients' => DB::table('patients')->whereIn('tenant_id', $tenantIds)->where('status', '!=', 'archived')
                ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id'),
            'branches' => DB::table('branches')->whereIn('tenant_id', $tenantIds)->where('status', '!=', 'archived')
                ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id'),
            'users' => DB::table('memberships')->whereIn('tenant_id', $tenantIds)->where('status', 'active')
                ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id'),
        ];

        $tenants->getCollection()->transform(fn (Tenant $tenant) => [
            ...$tenant->only(['id', 'name', 'slug', 'status', 'currency', 'timezone', 'created_at']),
            'subscription' => $tenant->subscription ? [
                'id' => $tenant->subscription->id,
                'status' => $tenant->subscription->status,
                'plan' => $tenant->subscription->plan?->name,
                'trial_ends_at' => $tenant->subscription->trial_ends_at,
                'current_period_end' => $tenant->subscription->current_period_end,
            ] : null,
            'usage' => [
                'patients' => (int) ($counts['patients'][$tenant->id] ?? 0),
                'branches' => (int) ($counts['branches'][$tenant->id] ?? 0),
                'users' => (int) ($counts['users'][$tenant->id] ?? 0),
            ],
        ]);

        return $this->paginate($tenants);
    }

    public function showTenant(Tenant $tenant): JsonResponse
    {
        $subscription = TenantScope::withBypass(fn () => Subscription::query()
            ->where('tenant_id', $tenant->id)->with('plan')->orderByDesc('created_at')->first());

        $invoices = TenantScope::withBypass(fn () => PlatformInvoice::query()
            ->where('tenant_id', $tenant->id)->orderByDesc('issued_at')->limit(20)->get());

        $owner = Membership::withoutTenancy(fn () => Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_owner', true)
            ->with('user:id,name,email')
            ->first());

        return $this->ok([
            'tenant' => $tenant,
            'subscription' => $subscription,
            'invoices' => $invoices,
            'owner' => $owner?->user,
            'usage' => [
                'patients' => DB::table('patients')->where('tenant_id', $tenant->id)->where('status', '!=', 'archived')->count(),
                'branches' => DB::table('branches')->where('tenant_id', $tenant->id)->where('status', '!=', 'archived')->count(),
                'users' => DB::table('memberships')->where('tenant_id', $tenant->id)->where('status', 'active')->count(),
                'visits' => DB::table('visits')->where('tenant_id', $tenant->id)->count(),
                'invoices' => DB::table('invoices')->where('tenant_id', $tenant->id)->count(),
            ],
        ]);
    }

    public function createTenant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'currency' => ['nullable', 'string', 'size:3'],
            'timezone' => ['nullable', 'timezone'],
            'plan_code' => ['required', 'string', 'max:32'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'owner_name' => ['required', 'string', 'max:160'],
            'owner_email' => ['required', 'email', 'max:190'],
            'owner_password' => ['required', 'string', 'min:8'],
            'branch_name' => ['nullable', 'string', 'max:160'],
        ]);

        $result = $this->provisioner->provision([
            ...$data,
            'owner_password' => $data['owner_password'],
        ]);

        AuditLogger::log('platform.tenant_created', $result['tenant'], [
            'plan' => $data['plan_code'],
            'owner_email_hash' => hash('sha256', strtolower($data['owner_email'])),
        ], $result['branch']->id, $result['tenant']->id);

        return $this->created([
            'tenant' => $result['tenant'],
            'branch' => $result['branch'],
            'subscription' => $result['subscription']->load('plan'),
            'owner' => $result['user']->only(['id', 'name', 'email']),
        ]);
    }

    public function updateTenant(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'timezone' => ['sometimes', 'timezone'],
            'default_locale' => ['sometimes', 'in:ar,en'],
        ]);

        $tenant->update($data);
        AuditLogger::log('platform.tenant_updated', $tenant, ['keys' => array_keys($data)], null, $tenant->id);

        return $this->ok($tenant->fresh());
    }

    public function suspendTenant(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $tenant->update(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $data['reason']]);

        TenantScope::withBypass(fn () => Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->update(['status' => 'suspended', 'suspended_at' => now()]));

        DB::table('personal_access_tokens')
            ->whereIn('tokenable_id', DB::table('memberships')->where('tenant_id', $tenant->id)->pluck('user_id'))
            ->delete();

        AuditLogger::log('platform.tenant_suspended', $tenant, ['reason' => $data['reason']], null, $tenant->id);

        return $this->ok(['message' => 'تم تعليق المؤسسة', 'tenant' => $tenant->fresh()]);
    }

    public function activateTenant(Tenant $tenant): JsonResponse
    {
        $tenant->update(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null]);

        TenantScope::withBypass(fn () => Subscription::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'suspended')
            ->update(['status' => 'active', 'suspended_at' => null]));

        AuditLogger::log('platform.tenant_activated', $tenant, [], null, $tenant->id);

        return $this->ok(['message' => 'تم تفعيل المؤسسة', 'tenant' => $tenant->fresh()]);
    }

    public function usage(): JsonResponse
    {
        return $this->ok([
            'tenants' => [
                'total' => DB::table('tenants')->count(),
                'active' => DB::table('tenants')->where('status', 'active')->count(),
                'suspended' => DB::table('tenants')->where('status', 'suspended')->count(),
            ],
            'patients' => DB::table('patients')->where('status', '!=', 'archived')->count(),
            'visits' => DB::table('visits')->count(),
            'appointments' => DB::table('appointments')->count(),
            'invoices' => DB::table('invoices')->count(),
            'payments_total' => (float) DB::table('payments')->where('status', 'completed')->sum('amount'),
            'storage_mb' => (int) ceil((int) DB::table('file_objects')->sum('size_bytes') / 1048576),
        ]);
    }

    public function plans(): JsonResponse
    {
        return $this->ok(Plan::query()->with('features')->orderBy('sort_order')->get());
    }

    public function storePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_interval' => ['required', 'in:monthly,yearly'],
            'features' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        abort_if(Plan::query()->where('code', $data['code'])->exists(), 422, 'CONFLICT');

        $plan = Plan::query()->create([
            ...$data,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => (int) Plan::query()->max('sort_order') + 1,
        ]);

        foreach ($data['features'] ?? [] as $key => $value) {
            $plan->features()->create(['feature_key' => $key, 'feature_value' => ['value' => $value]]);
        }

        AuditLogger::log('platform.plan_created', $plan, ['code' => $plan->code, 'price' => $plan->price]);

        return $this->created($plan->load('features'));
    }

    public function updatePlan(Request $request, Plan $plan): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array'],
        ]);

        DB::transaction(function () use ($plan, $data) {
            $plan->update(array_intersect_key($data, array_flip(['name', 'description', 'price', 'currency', 'is_active'])));

            foreach ($data['features'] ?? [] as $key => $value) {
                $plan->features()->updateOrCreate(['feature_key' => $key], ['feature_value' => ['value' => $value]]);
            }
        });

        AuditLogger::log('platform.plan_updated', $plan, ['keys' => array_keys($data)]);

        return $this->ok($plan->fresh('features'));
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $query = TenantScope::withBypass(fn () => Subscription::query()->with(['tenant', 'plan']));

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $this->paginate($query->orderByDesc('created_at')->paginate($this->perPage($request)));
    }

    public function updateSubscription(Request $request, Subscription $subscription): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:trialing,active,past_due,suspended,cancelled,expired'],
            'plan_id' => ['sometimes', 'uuid'],
            'current_period_end' => ['sometimes', 'date'],
            'trial_ends_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $subscription->update($data);
        AuditLogger::log('platform.subscription_updated', $subscription, ['keys' => array_keys($data)], null, $subscription->tenant_id);

        return $this->ok($subscription->fresh('plan'));
    }

    public function recordPayment(Request $request, Subscription $subscription): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'max:32'],
            'reference' => ['required', 'string', 'max:120'],
            'invoice_id' => ['nullable', 'uuid'],
            'paid_at' => ['nullable', 'date'],
        ]);

        $result = DB::transaction(function () use ($subscription, $data) {
            $invoice = ! empty($data['invoice_id'])
                ? TenantScope::withBypass(fn () => PlatformInvoice::query()->where('tenant_id', $subscription->tenant_id)->findOrFail($data['invoice_id']))
                : TenantScope::withBypass(fn () => PlatformInvoice::query()
                    ->where('tenant_id', $subscription->tenant_id)
                    ->whereIn('status', ['issued', 'overdue'])
                    ->orderBy('due_at')
                    ->first());

            if (! $invoice) {
                $plan = $subscription->plan;
                $invoice = TenantScope::withBypass(fn () => PlatformInvoice::query()->create([
                    'tenant_id' => $subscription->tenant_id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => NumberSequence::next($subscription->tenant_id, 'SINV', 'platform_invoices', 'invoice_number'),
                    'amount' => $data['amount'],
                    'currency' => $plan?->currency ?? 'YER',
                    'status' => 'issued',
                    'issued_at' => now(),
                    'due_at' => now()->addDays(7),
                ]));
            }

            $duplicate = TenantScope::withBypass(fn () => PlatformPayment::query()
                ->where('platform_invoice_id', $invoice->id)
                ->where('reference', $data['reference'])
                ->exists());

            if ($duplicate) {
                throw ValidationException::withMessages(['reference' => ['مرجع الدفع مستخدم بالفعل لهذه الفاتورة']]);
            }

            $payment = TenantScope::withBypass(fn () => PlatformPayment::query()->create([
                'tenant_id' => $subscription->tenant_id,
                'platform_invoice_id' => $invoice->id,
                'amount' => $data['amount'],
                'currency' => $invoice->currency,
                'method' => $data['method'],
                'reference' => $data['reference'],
                'paid_at' => isset($data['paid_at']) ? CarbonImmutable::parse($data['paid_at']) : now(),
                'recorded_by' => $this->ctx()->userId(),
            ]));

            $paidTotal = (float) TenantScope::withBypass(fn () => PlatformPayment::query()
                ->where('platform_invoice_id', $invoice->id)->sum('amount'));

            if ($paidTotal + 0.009 >= (float) $invoice->amount) {
                $invoice->update(['status' => 'paid', 'paid_at' => now()]);

                $periodEnd = $subscription->current_period_end && $subscription->current_period_end->isFuture()
                    ? $subscription->current_period_end
                    : now();

                $subscription->update([
                    'status' => 'active',
                    'suspended_at' => null,
                    'current_period_start' => now(),
                    'current_period_end' => $periodEnd->copy()->addMonth(),
                    'trial_ends_at' => null,
                ]);
            }

            return ['payment' => $payment, 'invoice' => $invoice->fresh(), 'subscription' => $subscription->fresh('plan')];
        });

        AuditLogger::log('platform.payment_recorded', $result['payment'], [
            'invoice_id' => $result['invoice']->id,
            'amount' => $data['amount'],
            'reference' => $data['reference'],
        ], null, $subscription->tenant_id);

        return $this->created($result);
    }

    public function invoices(Request $request): JsonResponse
    {
        $query = TenantScope::withBypass(fn () => PlatformInvoice::query()->with(['tenant', 'payments']));

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $this->paginate($query->orderByDesc('issued_at')->paginate($this->perPage($request)));
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::query()->with('actor:id,name,email')->with('tenant:id,name');

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', $request->string('tenant_id'));
        }
        if ($request->filled('action')) {
            $query->where('action', 'like', $request->string('action').'%');
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date('date_from')->startOfDay());
        }

        return $this->paginate($query->orderByDesc('created_at')->paginate($this->perPage($request, 50)));
    }


    public function staff(): JsonResponse
    {
        $staff = PlatformStaff::query()
            ->with(['user:id,name,email,status', 'role:id,name,slug'])
            ->orderByDesc('created_at')
            ->get();

        return $this->ok($staff);
    }

    public function createSupportGrant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'support_user_id' => ['required', 'uuid'],
            'owner_user_id' => ['required', 'uuid'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string'],
            'reason' => ['required', 'string', 'max:500'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:480'],
        ]);

        $tenant = Tenant::query()->findOrFail($data['tenant_id']);

        $owner = Membership::withoutTenancy(fn () => Membership::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $data['owner_user_id'])
            ->where('is_owner', true)
            ->first());

        if (! $owner) {
            throw ValidationException::withMessages(['owner_user_id' => ['يجب اختيار مالك العيادة للموافقة على وصول الدعم']]);
        }

        $staff = PlatformStaff::query()->where('user_id', $data['support_user_id'])->where('status', 'active')->exists();
        if (! $staff) {
            throw ValidationException::withMessages(['support_user_id' => ['المستخدم ليس موظف دعم في المنصة']]);
        }

        $tenantPermissions = DB::table('permissions')->where('key', 'not like', 'platform.%')->pluck('key')->all();
        $invalid = array_diff($data['permissions'], $tenantPermissions);
        if ($invalid !== []) {
            throw ValidationException::withMessages(['permissions' => ['صلاحيات غير صالحة']]);
        }

        $grant = TenantScope::withBypass(fn () => SupportAccessGrant::query()->create([
            'tenant_id' => $tenant->id,
            'requested_by' => $this->ctx()->userId(),
            'approved_by' => $owner->user_id,
            'support_user_id' => $data['support_user_id'],
            'scope' => ['permissions' => $data['permissions']],
            'reason' => $data['reason'],
            'starts_at' => now(),
            'expires_at' => now()->addMinutes($data['duration_minutes']),
        ]));

        AuditLogger::log('platform.support_grant_created', $grant, [
            'tenant_id' => $tenant->id,
            'permissions' => $data['permissions'],
            'expires_at' => $grant->expires_at?->toIso8601String(),
        ], null, $tenant->id);

        return $this->created($grant);
    }

    public function supportGrants(): JsonResponse
    {
        $grants = TenantScope::withBypass(fn () => SupportAccessGrant::query()
            ->with(['tenant:id,name', 'supportUser:id,name,email', 'approvedBy:id,name'])
            ->orderByDesc('created_at')
            ->limit(200)
            ->get());

        return $this->ok($grants);
    }

    public function revokeSupportGrant(SupportAccessGrant $grant): JsonResponse
    {
        $grant->update(['revoked_at' => now()]);
        AuditLogger::log('platform.support_grant_revoked', $grant, [], null, $grant->tenant_id);

        return $this->ok($grant->fresh());
    }
}
