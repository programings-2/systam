<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Subscription;
use App\Services\EntitlementsService;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends ApiController
{
    public function __construct(private readonly EntitlementsService $entitlements)
    {
    }

    public function show(): JsonResponse
    {
        $tenantId = $this->tenantId();
        $snapshot = $this->entitlements->snapshot($tenantId);

        return $this->ok($snapshot);
    }

    public function plans(): JsonResponse
    {
        $plans = Plan::query()->where('is_active', true)->with('features')->orderBy('sort_order')->get()
            ->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => $plan->price,
                'currency' => $plan->currency,
                'billing_interval' => $plan->billing_interval,
                'features' => $plan->features->mapWithKeys(fn ($f) => [$f->feature_key => $f->feature_value['value'] ?? null]),
            ]);

        return $this->ok($plans);
    }

    public function changePlan(Request $request): JsonResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'uuid']]);

        $tenantId = $this->tenantId();
        $subscription = Subscription::query()->where('tenant_id', $tenantId)->orderByDesc('created_at')->firstOrFail();
        $newPlan = Plan::query()->whereKey($data['plan_id'])->where('is_active', true)->firstOrFail();
        $currentPlan = $subscription->plan;

        if ($subscription->plan_id === $newPlan->id && ! $subscription->pending_plan_id) {
            return $this->ok(['message' => 'أنت على هذه الخطة بالفعل', 'subscription' => $subscription]);
        }

        $isDowngrade = (float) $newPlan->price < (float) ($currentPlan?->price ?? 0);

        DB::transaction(function () use ($subscription, $newPlan, $isDowngrade, $tenantId) {
            if ($isDowngrade) {
                $subscription->update([
                    'pending_plan_id' => $newPlan->id,
                    'grace_ends_at' => $subscription->current_period_end,
                ]);
            } else {
                $subscription->update([
                    'plan_id' => $newPlan->id,
                    'pending_plan_id' => null,
                    'grace_ends_at' => null,
                    'status' => 'active',
                    'suspended_at' => null,
                ]);

                if ((float) $newPlan->price > 0) {
                    PlatformInvoice::query()->create([
                        'tenant_id' => $tenantId,
                        'subscription_id' => $subscription->id,
                        'invoice_number' => NumberSequence::next($tenantId, 'SINV', 'platform_invoices', 'invoice_number'),
                        'amount' => $newPlan->price,
                        'currency' => $newPlan->currency,
                        'status' => 'issued',
                        'issued_at' => now(),
                        'due_at' => now()->addDays(7),
                    ]);
                }
            }
        });

        AuditLogger::log('subscription.plan_change_requested', $subscription, [
            'new_plan' => $newPlan->code,
            'downgrade' => $isDowngrade,
        ]);

        return $this->ok([
            'message' => $isDowngrade
                ? 'سيتم تطبيق الخطة المخفّضة في نهاية الفترة الانتقالية'
                : 'تم تحديث الخطة',
            'subscription' => $subscription->fresh('plan'),
            'entitlements' => $this->entitlements->snapshot($tenantId),
        ]);
    }

    public function cancel(): JsonResponse
    {
        $tenantId = $this->tenantId();
        $subscription = Subscription::query()->where('tenant_id', $tenantId)->orderByDesc('created_at')->firstOrFail();

        $subscription->update([
            'cancel_at_period_end' => true,
            'cancelled_at' => now(),
        ]);

        AuditLogger::log('subscription.cancelled', $subscription, ['period_end' => $subscription->current_period_end?->toIso8601String()]);

        return $this->ok(['message' => 'سيتم إيقاف التجديد في نهاية الفترة الحالية', 'subscription' => $subscription->fresh()]);
    }

    public function invoices(): JsonResponse
    {
        $invoices = PlatformInvoice::query()
            ->where('tenant_id', $this->tenantId())
            ->with('payments')
            ->orderByDesc('issued_at')
            ->get();

        return $this->ok($invoices);
    }
}
