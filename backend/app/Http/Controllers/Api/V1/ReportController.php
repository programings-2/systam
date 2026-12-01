<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\OdontogramEvent;
use App\Models\Payment;
use App\Models\Patient;
use App\Models\Refund;
use App\Models\TreatmentPlanItem;
use App\Models\Visit;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends ApiController
{
    public function overview(Request $request): JsonResponse
    {
        [$from, $to, $branchId] = $this->period($request);

        $appointments = Appointment::query()
            ->whereBetween('starts_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalAppointments = (int) $appointments->sum();
        $completed = (int) ($appointments['completed'] ?? 0);
        $noShow = (int) ($appointments['no_show'] ?? 0);
        $attendanceBase = $completed + $noShow;

        $newPatients = Patient::query()
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $visits = Visit::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get(['started_at', 'ended_at']);

        $avgVisitMinutes = $visits
            ->filter(fn ($v) => $v->started_at && $v->ended_at)
            ->avg(fn ($v) => $v->started_at->diffInMinutes($v->ended_at));

        $invoiceQuery = Invoice::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        $invoiced = (float) (clone $invoiceQuery)->whereNotIn('status', ['void', 'draft'])->sum('total');
        $outstanding = (float) Invoice::query()
            ->whereNotIn('status', ['void', 'draft'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->sum('balance_due');

        $payments = (float) Payment::query()
            ->whereBetween('received_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'completed')
            ->sum('amount');

        $refunds = (float) Refund::query()
            ->whereBetween('refunded_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->whereHas('payment', fn ($p) => $p->where('branch_id', $branchId)))
            ->sum('amount');

        return $this->ok([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'currency' => $this->ctx()->tenant->currency,
            'appointments' => [
                'total' => $totalAppointments,
                'completed' => $completed,
                'no_show' => $noShow,
                'cancelled' => (int) ($appointments['cancelled'] ?? 0),
                'attendance_rate' => $attendanceBase > 0 ? round($completed / $attendanceBase * 100, 1) : null,
                'by_status' => $appointments,
            ],
            'patients' => ['new' => $newPatients],
            'visits' => ['total' => $visits->count(), 'avg_duration_minutes' => $avgVisitMinutes ? round($avgVisitMinutes, 1) : null],
            'finance' => [
                'invoiced' => round($invoiced, 2),
                'collected' => round($payments, 2),
                'refunds' => round($refunds, 2),
                'net_collected' => round($payments - $refunds, 2),
                'outstanding' => round($outstanding, 2),
            ],
        ]);
    }

    public function appointments(Request $request): JsonResponse
    {
        [$from, $to, $branchId] = $this->period($request);

        $base = fn () => Appointment::query()
            ->whereBetween('starts_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        $byStatus = $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $byDay = $base()
            ->selectRaw("to_char(starts_at at time zone 'UTC', 'YYYY-MM-DD') as day, count(*) as total")
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $byDoctor = $base()
            ->selectRaw("doctor_user_id, count(*) as total, count(*) filter (where status = 'completed') as completed, count(*) filter (where status = 'no_show') as no_show")
            ->groupBy('doctor_user_id')
            ->get()
            ->map(function ($row) {
                $doctor = \App\Models\User::query()->find($row->doctor_user_id);

                return [
                    'doctor_user_id' => $row->doctor_user_id,
                    'doctor_name' => $doctor?->name,
                    'total' => (int) $row->total,
                    'completed' => (int) $row->completed,
                    'no_show' => (int) $row->no_show,
                ];
            });

        return $this->ok([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'by_status' => $byStatus,
            'by_day' => $byDay,
            'by_doctor' => $byDoctor,
        ]);
    }

    public function clinicalActivity(Request $request): JsonResponse
    {
        [$from, $to, $branchId] = $this->period($request);

        $visits = Visit::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw("doctor_user_id, count(*) as total, count(*) filter (where status in ('signed','closed')) as signed")
            ->groupBy('doctor_user_id')
            ->get()
            ->map(function ($row) {
                $doctor = \App\Models\User::query()->find($row->doctor_user_id);

                return [
                    'doctor_user_id' => $row->doctor_user_id,
                    'doctor_name' => $doctor?->name,
                    'visits' => (int) $row->total,
                    'signed' => (int) $row->signed,
                ];
            });

        $completedProcedures = TreatmentPlanItem::query()
            ->where('status', 'completed')
            ->whereBetween('updated_at', [$from, $to])
            ->count();

        $odontogramEvents = OdontogramEvent::query()
            ->whereBetween('effective_at', [$from, $to])
            ->count();

        return $this->ok([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'visits_by_doctor' => $visits,
            'completed_procedures' => $completedProcedures,
            'odontogram_events' => $odontogramEvents,
        ]);
    }

    public function revenue(Request $request): JsonResponse
    {
        [$from, $to, $branchId] = $this->period($request);

        $payments = Payment::query()
            ->whereBetween('received_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'completed');

        $byMethod = (clone $payments)->selectRaw('method, count(*) as count, sum(amount) as total')->groupBy('method')->get();

        $byDay = (clone $payments)
            ->selectRaw("to_char(received_at at time zone 'UTC', 'YYYY-MM-DD') as day, sum(amount) as total")
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $byBranch = (clone $payments)
            ->selectRaw('branch_id, sum(amount) as total')
            ->groupBy('branch_id')
            ->get()
            ->map(function ($row) {
                $branch = \App\Models\Branch::query()->find($row->branch_id);

                return ['branch_id' => $row->branch_id, 'branch_name' => $branch?->name, 'total' => (float) $row->total];
            });

        $refunds = (float) Refund::query()
            ->whereBetween('refunded_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->whereHas('payment', fn ($p) => $p->where('branch_id', $branchId)))
            ->sum('amount');

        $invoices = Invoice::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereNotIn('status', ['void', 'draft']);

        return $this->ok([
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'currency' => $this->ctx()->tenant->currency,
            'totals' => [
                'invoiced' => round((float) (clone $invoices)->sum('total'), 2),
                'discounts' => round((float) (clone $invoices)->sum('discount_total'), 2),
                'collected' => round((float) (clone $payments)->sum('amount'), 2),
                'refunds' => round($refunds, 2),
                'net_collected' => round((float) (clone $payments)->sum('amount') - $refunds, 2),
                'outstanding' => round((float) Invoice::query()->whereNotIn('status', ['void', 'draft'])->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->sum('balance_due'), 2),
            ],
            'by_method' => $byMethod,
            'by_day' => $byDay,
            'by_branch' => $byBranch,
        ]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $branchId = $this->requestedBranch($request);

        $stock = InventoryBatch::query()
            ->selectRaw('item_id, sum(quantity_remaining) as quantity, sum(quantity_remaining * unit_cost) as value')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->groupBy('item_id')
            ->get();

        $items = InventoryItem::query()->get()->keyBy('id');

        $lowStock = $stock->filter(fn ($row) => (float) $row->quantity <= (float) ($items->get($row->item_id)?->reorder_level ?? 0))
            ->map(fn ($row) => [
                'item_id' => $row->item_id,
                'name' => $items->get($row->item_id)?->name,
                'quantity' => (float) $row->quantity,
                'reorder_level' => (float) ($items->get($row->item_id)?->reorder_level ?? 0),
            ])->values();

        return $this->ok([
            'stock_value' => round((float) $stock->sum(fn ($row) => (float) $row->value), 2),
            'items_count' => $stock->count(),
            'low_stock' => $lowStock,
            'expiring' => InventoryBatch::query()
                ->where('quantity_remaining', '>', 0)
                ->whereNotNull('expires_on')
                ->where('expires_on', '<=', now()->addDays(30)->toDateString())
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->with('item:id,name')
                ->orderBy('expires_on')
                ->get(),
        ]);
    }

    public function export(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'in:patients,invoices,payments,appointments,revenue,inventory,clinical'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'branch_id' => ['nullable', 'uuid'],
        ]);

        [$from, $to, $branchId] = $this->period($request);
        [$filename, $headers, $rows] = $this->exportRows($data['type'], $from, $to, $branchId);

        AuditLogger::log('report.exported', null, [
            'type' => $data['type'],
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'rows' => count($rows),
        ], $branchId);

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, $headers);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function exportRows(string $type, CarbonImmutable $from, CarbonImmutable $to, ?string $branchId): array
    {
        return match ($type) {
            'patients' => ['patients-'.$from->format('Ymd').'.csv', ['medical_record_no', 'name', 'phone', 'created_at'], Patient::query()
                ->whereBetween('created_at', [$from, $to])->get()
                ->map(fn ($p) => [$p->medical_record_no, trim($p->first_name.' '.$p->middle_name.' '.$p->last_name), $p->phone, $p->created_at])->all()],
            'invoices' => ['invoices-'.$from->format('Ymd').'.csv', ['invoice_number', 'patient', 'total', 'paid_total', 'balance_due', 'status', 'created_at'], Invoice::query()
                ->with('patient:id,first_name,middle_name,last_name')->whereBetween('created_at', [$from, $to])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get()
                ->map(fn ($i) => [$i->invoice_number, trim(($i->patient->first_name ?? '').' '.($i->patient->last_name ?? '')), $i->total, $i->paid_total, $i->balance_due, $i->status, $i->created_at])->all()],
            'payments' => ['payments-'.$from->format('Ymd').'.csv', ['payment_number', 'invoice', 'amount', 'method', 'received_at'], Payment::query()
                ->with('invoice:id,invoice_number')->whereBetween('received_at', [$from, $to])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get()
                ->map(fn ($p) => [$p->payment_number, $p->invoice?->invoice_number, $p->amount, $p->method, $p->received_at])->all()],
            'appointments' => ['appointments-'.$from->format('Ymd').'.csv', ['appointment_number', 'patient', 'doctor', 'starts_at', 'status'], Appointment::query()
                ->with(['patient:id,first_name,last_name', 'doctor:id,name'])->whereBetween('starts_at', [$from, $to])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get()
                ->map(fn ($a) => [$a->appointment_number, trim(($a->patient->first_name ?? '').' '.($a->patient->last_name ?? '')), $a->doctor?->name, $a->starts_at, $a->status])->all()],
            'revenue' => ['revenue-'.$from->format('Ymd').'.csv', ['day', 'total'], Payment::query()
                ->whereBetween('received_at', [$from, $to])->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->selectRaw("to_char(received_at at time zone 'UTC', 'YYYY-MM-DD') as day, sum(amount) as total")
                ->groupBy('day')->orderBy('day')->get()->map(fn ($r) => [$r->day, $r->total])->all()],
            'inventory' => ['inventory-'.$from->format('Ymd').'.csv', ['sku', 'name', 'quantity', 'value'], InventoryBatch::query()
                ->selectRaw('item_id, sum(quantity_remaining) as quantity, sum(quantity_remaining * unit_cost) as value')
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->groupBy('item_id')->get()
                ->map(function ($r) {
                    $item = InventoryItem::query()->find($r->item_id);

                    return [$item?->sku, $item?->name, $r->quantity, $r->value];
                })->all()],
            'clinical' => ['clinical-'.$from->format('Ymd').'.csv', ['visit_number', 'patient', 'doctor', 'status', 'signed_at'], Visit::query()
                ->with(['patient:id,first_name,last_name', 'doctor:id,name'])->whereBetween('created_at', [$from, $to])
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get()
                ->map(fn ($v) => [$v->visit_number, trim(($v->patient->first_name ?? '').' '.($v->patient->last_name ?? '')), $v->doctor?->name, $v->status, $v->signed_at])->all()],
        };
    }

    private function period(Request $request): array
    {
        $from = $request->filled('from')
            ? CarbonImmutable::parse($request->string('from'))->startOfDay()
            : CarbonImmutable::now()->subDays(30)->startOfDay();
        $to = $request->filled('to')
            ? CarbonImmutable::parse($request->string('to'))->endOfDay()
            : CarbonImmutable::now()->endOfDay();

        abort_if($from > $to, 422, 'VALIDATION_ERROR');

        return [$from, $to, $this->requestedBranch($request)];
    }
}
