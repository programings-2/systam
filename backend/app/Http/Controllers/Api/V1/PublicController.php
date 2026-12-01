<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Plan;
use App\Support\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PublicController extends ApiController
{
    public function health(): JsonResponse
    {
        $checks = [];

        try {
            DB::select('select 1');
            $checks['database'] = 'ok';
        } catch (\Throwable) {
            $checks['database'] = 'down';
        }

        try {
            Cache::put('healthcheck', 'ok', 10);
            $checks['cache'] = Cache::get('healthcheck') === 'ok' ? 'ok' : 'down';
        } catch (\Throwable) {
            $checks['cache'] = 'down';
        }

        try {
            Storage::disk(config('filesystems.default'))->put('healthcheck.txt', 'ok');
            $checks['storage'] = 'ok';
        } catch (\Throwable) {
            $checks['storage'] = 'down';
        }

        $healthy = ! in_array('down', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }

    public function plans(): JsonResponse
    {
        $plans = TenantScope::withBypass(fn () => Plan::query()
            ->where('is_active', true)
            ->with('features')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'description' => $plan->description,
                'billing_interval' => $plan->billing_interval,
                'price' => $plan->price,
                'currency' => $plan->currency,
                'features' => $plan->features->mapWithKeys(fn ($f) => [
                    $f->feature_key => $f->feature_value['value'] ?? null,
                ]),
            ]));

        return $this->ok($plans);
    }
}
