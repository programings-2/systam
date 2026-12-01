<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\LabCase;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\TreatmentPlan;
use App\Models\Visit;
use App\Models\WaitlistEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function overview(Request $request): JsonResponse
    {
        $branchId = $this->requestedBranch($request) ?? $this->ctx()->activeBranchId;
        $tenant = $this->ctx()->tenant;
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        $appointmentsToday = Appointment::query()
            ->where('branch_id', $branchId)
            ->whereBetween('starts_at', [$today->utc(), $today->endOfDay()->utc()])
            ->with(['patient:id,first_name,middle_name,last_name,medical_record_no,phone', 'doctor:id,name', 'service:id,name'])
            ->orderBy('starts_at')
            ->get();

        $monthStart = CarbonImmutable::now($tenant->timezone)->startOfMonth();

        $newPatients = Patient::query()
            ->where('primary_branch_id', $branchId)
            ->where('created_at', '>=', $monthStart)
            ->count();

        $waitingCount = WaitlistEntry::query()->where('branch_id', $branchId)->where('status', 'waiting')->count();

        $inProgressVisits = Visit::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', ['draft'])
            ->with(['patient:id,first_name,middle_name,last_name', 'doctor:id,name'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $finance = null;
        if ($this->ctx()->hasAnyPermission(['reports.view', 'financial_reports.view', 'invoices.view'])) {
            $finance = [
                'collected_today' => round((float) Payment::query()
                    ->where('branch_id', $branchId)
                    ->where('status', 'completed')
                    ->whereBetween('received_at', [$today->utc(), $today->endOfDay()->utc()])
                    ->sum('amount'), 2),
                'collected_month' => round((float) Payment::query()
                    ->where('branch_id', $branchId)
                    ->where('status', 'completed')
                    ->where('received_at', '>=', $monthStart->utc())
                    ->sum('amount'), 2),
                'outstanding' => round((float) Invoice::query()
                    ->where('branch_id', $branchId)
                    ->whereNotIn('status', ['void', 'draft'])
                    ->sum('balance_due'), 2),
                'currency' => $tenant->currency,
            ];
        }

        $lowStock = InventoryItem::query()
            ->where('is_active', true)
            ->get()
            ->map(function (InventoryItem $item) use ($branchId) {
                $quantity = (float) InventoryBatch::query()
                    ->where('item_id', $item->id)
                    ->where('branch_id', $branchId)
                    ->sum('quantity_remaining');

                return ['id' => $item->id, 'name' => $item->name, 'sku' => $item->sku, 'quantity' => $quantity, 'reorder_level' => (float) $item->reorder_level];
            })
            ->filter(fn ($item) => $item['quantity'] <= $item['reorder_level'])
            ->values();

        $labPending = LabCase::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', ['new', 'sent', 'in_progress', 'needs_revision', 'ready'])
            ->count();

        $pendingPlans = TreatmentPlan::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', ['draft', 'proposed', 'pending_approval'])
            ->count();

        return $this->ok([
            'branch_id' => $branchId,
            'date' => $today->toDateString(),
            'appointments_today' => $appointmentsToday,
            'appointments_today_count' => $appointmentsToday->count(),
            'waiting_count' => $waitingCount,
            'new_patients_month' => $newPatients,
            'in_progress_visits' => $inProgressVisits,
            'finance' => $finance,
            'low_stock' => $lowStock,
            'lab_pending' => $labPending,
            'pending_treatment_plans' => $pendingPlans,
        ]);
    }
}
