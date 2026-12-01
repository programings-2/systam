<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashSessionController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = CashSession::query()
            ->with(['branch:id,name', 'openedBy:id,name', 'closedBy:id,name'])
            ->orderByDesc('opened_at');

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return $this->paginate($query->paginate($this->perPage($request, 50)));
    }

    public function current(Request $request): JsonResponse
    {
        $branchId = $this->requestedBranch($request) ?? $this->ctx()->activeBranchId;

        $session = CashSession::query()
            ->where('branch_id', $branchId)
            ->where('status', 'open')
            ->with(['movements', 'openedBy:id,name'])
            ->first();

        return $this->ok([
            'branch_id' => $branchId,
            'session' => $session,
            'expected_amount' => $session ? $this->expectedAmount($session) : null,
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'opening_amount' => ['required', 'numeric', 'min:0'],
        ]);

        $this->ctx()->assertBranch($data['branch_id']);

        $session = DB::transaction(function () use ($data) {
            $exists = CashSession::query()
                ->where('branch_id', $data['branch_id'])
                ->where('status', 'open')
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['branch_id' => ['يوجد صندوق مفتوح لهذا الفرع بالفعل']]);
            }

            return CashSession::query()->create([
                'tenant_id' => $this->tenantId(),
                'branch_id' => $data['branch_id'],
                'opened_by' => $this->ctx()->userId(),
                'opening_amount' => $data['opening_amount'],
                'status' => 'open',
                'opened_at' => now(),
            ]);
        });

        AuditLogger::log('cash_session.opened', $session, ['opening_amount' => $session->opening_amount], $session->branch_id);

        return $this->created($session);
    }

    public function show(CashSession $cashSession): JsonResponse
    {
        $this->ctx()->assertBranch($cashSession->branch_id);

        return $this->ok([
            ...$cashSession->load(['movements', 'openedBy:id,name', 'closedBy:id,name'])->toArray(),
            'expected_amount' => $this->expectedAmount($cashSession),
        ]);
    }

    public function close(Request $request, CashSession $cashSession): JsonResponse
    {
        $this->ctx()->assertBranch($cashSession->branch_id);
        abort_if($cashSession->status !== 'open', 422, 'CASH_SESSION_CLOSED');

        $data = $request->validate([
            'counted_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $session = DB::transaction(function () use ($cashSession, $data) {
            $locked = CashSession::query()->whereKey($cashSession->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->status !== 'open', 422, 'CASH_SESSION_CLOSED');

            $expected = $this->expectedAmount($locked);
            $difference = round((float) $data['counted_amount'] - $expected, 2);

            if (abs($difference) > 0.009 && blank($data['notes'] ?? null)) {
                throw ValidationException::withMessages(['notes' => ['يجب توضيح سبب فرق الصندوق.']]);
            }

            $locked->update([
                'expected_amount' => $expected,
                'counted_amount' => $data['counted_amount'],
                'difference_amount' => $difference,
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => $this->ctx()->userId(),
                'closing_notes' => $data['notes'] ?? null,
            ]);

            return $locked;
        });

        AuditLogger::log('cash_session.closed', $session, [
            'expected' => $session->expected_amount,
            'counted' => $session->counted_amount,
            'difference' => $session->difference_amount,
        ], $session->branch_id);

        return $this->ok($session->fresh(['movements']));
    }

    public function addMovement(Request $request, CashSession $cashSession): JsonResponse
    {
        $this->ctx()->assertBranch($cashSession->branch_id);
        abort_if($cashSession->status !== 'open', 422, 'CASH_SESSION_CLOSED');

        $data = $request->validate([
            'movement_type' => ['required', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $movement = CashMovement::query()->create([
            'tenant_id' => $this->tenantId(),
            'cash_session_id' => $cashSession->id,
            'movement_type' => $data['movement_type'],
            'amount' => $data['amount'],
            'description' => $data['description'],
            'created_by' => $this->ctx()->userId(),
            'created_at' => now(),
        ]);

        AuditLogger::log('cash_session.movement_added', $movement, ['type' => $data['movement_type'], 'amount' => $data['amount']], $cashSession->branch_id);

        return $this->created($movement);
    }

    private function expectedAmount(CashSession $session): float
    {
        $movements = CashMovement::query()->where('cash_session_id', $session->id)->get();

        $in = $movements->whereIn('movement_type', ['payment', 'cash_in'])->sum(fn ($m) => (float) $m->amount);
        $out = $movements->whereIn('movement_type', ['refund', 'cash_out'])->sum(fn ($m) => (float) $m->amount);

        return round((float) $session->opening_amount + $in - $out, 2);
    }
}
