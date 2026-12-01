<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Support\AuditLogger;
use App\Support\NumberSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryController extends ApiController
{
    public function items(Request $request): JsonResponse
    {
        $query = InventoryItem::query()->orderBy('name');

        if ($request->filled('search')) {
            $search = '%'.mb_strtolower($request->string('search')).'%';
            $query->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$search])->orWhereRaw('lower(sku) like ?', [$search]));
        }

        return $this->ok($query->get());
    }

    public function storeItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'unit' => ['required', 'string', 'max:16'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
        ]);

        abort_if(InventoryItem::query()->where('sku', strtoupper($data['sku']))->exists(), 422, 'CONFLICT');

        $item = InventoryItem::query()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'sku' => strtoupper($data['sku']),
            'reorder_level' => $data['reorder_level'] ?? 0,
            'is_active' => true,
        ]);

        AuditLogger::log('inventory.item_created', $item, ['sku' => $item->sku]);

        return $this->created($item);
    }

    public function updateItem(Request $request, InventoryItem $inventoryItem): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'category' => ['sometimes', 'nullable', 'string', 'max:80'],
            'unit' => ['sometimes', 'string', 'max:16'],
            'reorder_level' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $inventoryItem->update($data);

        return $this->ok($inventoryItem->fresh());
    }

    public function stock(Request $request): JsonResponse
    {
        $branchId = $this->requestedBranch($request);

        $query = InventoryBatch::query()
            ->selectRaw('item_id, branch_id, sum(quantity_remaining) as quantity, sum(quantity_remaining * unit_cost) as value')
            ->groupBy('item_id', 'branch_id');

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $rows = $query->get();
        $items = InventoryItem::query()->get()->keyBy('id');

        $result = $rows->map(function ($row) use ($items) {
            $item = $items->get($row->item_id);

            return [
                'item_id' => $row->item_id,
                'sku' => $item?->sku,
                'name' => $item?->name,
                'unit' => $item?->unit,
                'branch_id' => $row->branch_id,
                'quantity' => (float) $row->quantity,
                'value' => round((float) $row->value, 2),
                'reorder_level' => (float) ($item?->reorder_level ?? 0),
                'below_reorder' => (float) $row->quantity <= (float) ($item?->reorder_level ?? 0),
            ];
        })->values();

        $expiring = InventoryBatch::query()
            ->where('quantity_remaining', '>', 0)
            ->whereNotNull('expires_on')
            ->where('expires_on', '<=', now()->addDays(30)->toDateString())
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->with('item:id,name,sku')
            ->orderBy('expires_on')
            ->get();

        return $this->ok([
            'stock' => $result,
            'low_stock_count' => $result->where('below_reorder', true)->count(),
            'expiring_batches' => $expiring,
        ]);
    }

    public function movements(Request $request): JsonResponse
    {
        $query = InventoryMovement::query()->with(['item:id,name,sku', 'branch:id,name']);

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }
        if ($request->filled('item_id')) {
            $query->where('item_id', $request->string('item_id'));
        }

        return $this->paginate($query->orderByDesc('created_at')->paginate($this->perPage($request)));
    }

    public function storeMovement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'item_id' => ['required', 'uuid'],
            'movement_type' => ['required', 'in:receive,issue,transfer_out,transfer_in,adjustment_in,adjustment_out,return_in,return_out'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:64'],
            'expires_on' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ctx()->assertBranch($data['branch_id']);
        $item = InventoryItem::query()->findOrFail($data['item_id']);

        $movement = DB::transaction(function () use ($data, $item) {
            $inbound = in_array($data['movement_type'], ['receive', 'transfer_in', 'return_in', 'adjustment_in'], true);

            if ($inbound) {
                $batch = InventoryBatch::query()->create([
                    'tenant_id' => $this->tenantId(),
                    'item_id' => $item->id,
                    'branch_id' => $data['branch_id'],
                    'batch_number' => $data['batch_number'] ?? null,
                    'quantity_received' => $data['quantity'],
                    'quantity_remaining' => $data['quantity'],
                    'unit_cost' => $data['unit_cost'] ?? 0,
                    'expires_on' => $data['expires_on'] ?? null,
                    'received_at' => now(),
                ]);

                return InventoryMovement::query()->create([
                    'tenant_id' => $this->tenantId(),
                    'branch_id' => $data['branch_id'],
                    'item_id' => $item->id,
                    'batch_id' => $batch->id,
                    'movement_type' => $data['movement_type'],
                    'quantity' => $data['quantity'],
                    'unit_cost' => $data['unit_cost'] ?? 0,
                    'reason' => $data['reason'] ?? null,
                    'created_by' => $this->ctx()->userId(),
                    'created_at' => now(),
                ]);
            }

            $remaining = (float) $data['quantity'];
            $batches = InventoryBatch::query()
                ->where('item_id', $item->id)
                ->where('branch_id', $data['branch_id'])
                ->where('quantity_remaining', '>', 0)
                ->orderByRaw('expires_on ASC NULLS LAST')
                ->orderBy('received_at')
                ->lockForUpdate()
                ->get();

            $available = $batches->sum(fn ($batch) => (float) $batch->quantity_remaining);
            if ($available + 0.0001 < $remaining) {
                throw ValidationException::withMessages(['quantity' => ['الكمية المتاحة في المخزون غير كافية']]);
            }

            $firstBatchId = null;
            foreach ($batches as $batch) {
                if ($remaining <= 0) {
                    break;
                }
                $take = min($remaining, (float) $batch->quantity_remaining);
                $batch->update(['quantity_remaining' => round((float) $batch->quantity_remaining - $take, 2)]);
                $firstBatchId ??= $batch->id;
                $remaining = round($remaining - $take, 2);
            }

            return InventoryMovement::query()->create([
                'tenant_id' => $this->tenantId(),
                'branch_id' => $data['branch_id'],
                'item_id' => $item->id,
                'batch_id' => $firstBatchId,
                'movement_type' => $data['movement_type'],
                'quantity' => $data['quantity'],
                'unit_cost' => $data['unit_cost'] ?? null,
                'reason' => $data['reason'] ?? null,
                'created_by' => $this->ctx()->userId(),
                'created_at' => now(),
            ]);
        });

        AuditLogger::log('inventory.movement', $movement, [
            'type' => $movement->movement_type,
            'quantity' => $movement->quantity,
            'item_id' => $movement->item_id,
        ], $movement->branch_id);

        return $this->created($movement->load('item:id,name,sku'));
    }

    public function suppliers(): JsonResponse
    {
        return $this->ok(Supplier::query()->orderBy('name')->get());
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $supplier = Supplier::query()->create([...$data, 'tenant_id' => $this->tenantId(), 'status' => 'active']);

        return $this->created($supplier);
    }

    public function updateSupplier(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $supplier->update($data);

        return $this->ok($supplier->fresh());
    }

    public function purchaseOrders(Request $request): JsonResponse
    {
        $query = PurchaseOrder::query()->with(['supplier:id,name', 'items.item:id,name,sku']);

        if ($branchId = $this->requestedBranch($request)) {
            $query->where('branch_id', $branchId);
        }

        return $this->paginate($query->orderByDesc('created_at')->paginate($this->perPage($request)));
    }

    public function storePurchaseOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'supplier_id' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        $this->ctx()->assertBranch($data['branch_id']);

        $order = DB::transaction(function () use ($data) {
            $order = PurchaseOrder::query()->create([
                'tenant_id' => $this->tenantId(),
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'order_number' => NumberSequence::next($this->tenantId(), 'PO', 'purchase_orders', 'order_number'),
                'status' => 'ordered',
                'ordered_at' => now(),
                'created_by' => $this->ctx()->userId(),
            ]);

            $total = 0.0;
            foreach ($data['items'] as $item) {
                $line = round((float) $item['quantity'] * (float) $item['unit_cost'], 2);
                $total += $line;
                $order->items()->create([
                    'tenant_id' => $this->tenantId(),
                    'item_id' => $item['item_id'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'received_quantity' => 0,
                ]);
            }

            $order->update(['subtotal' => $total, 'total' => $total]);

            return $order;
        });

        AuditLogger::log('purchase_order.created', $order, ['total' => $order->total], $order->branch_id);

        return $this->created($order->load(['items.item', 'supplier']));
    }

    public function receivePurchaseOrder(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->ctx()->assertBranch($purchaseOrder->branch_id);
        abort_if(in_array($purchaseOrder->status, ['received', 'cancelled'], true), 422, 'INVALID_STATE_TRANSITION');

        $data = $request->validate([
            'items' => ['sometimes', 'array'],
            'items.*.purchase_order_item_id' => ['required_with:items', 'uuid'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.01'],
            'batch_number' => ['nullable', 'string', 'max:64'],
            'expires_on' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($purchaseOrder, $data) {
            $lines = $purchaseOrder->items()->lockForUpdate()->get();

            foreach ($lines as $line) {
                $requested = collect($data['items'] ?? [])->firstWhere('purchase_order_item_id', $line->id);
                $quantity = $requested['quantity'] ?? round((float) $line->quantity - (float) $line->received_quantity, 2);

                if ($quantity <= 0) {
                    continue;
                }

                $batch = InventoryBatch::query()->create([
                    'tenant_id' => $purchaseOrder->tenant_id,
                    'item_id' => $line->item_id,
                    'branch_id' => $purchaseOrder->branch_id,
                    'batch_number' => $data['batch_number'] ?? $purchaseOrder->order_number,
                    'quantity_received' => $quantity,
                    'quantity_remaining' => $quantity,
                    'unit_cost' => $line->unit_cost,
                    'expires_on' => $data['expires_on'] ?? null,
                    'received_at' => now(),
                ]);

                InventoryMovement::query()->create([
                    'tenant_id' => $purchaseOrder->tenant_id,
                    'branch_id' => $purchaseOrder->branch_id,
                    'item_id' => $line->item_id,
                    'batch_id' => $batch->id,
                    'movement_type' => 'receive',
                    'quantity' => $quantity,
                    'unit_cost' => $line->unit_cost,
                    'reference_type' => 'purchase_order',
                    'reference_id' => $purchaseOrder->id,
                    'created_by' => $this->ctx()->userId(),
                    'created_at' => now(),
                ]);

                $line->update(['received_quantity' => round((float) $line->received_quantity + $quantity, 2)]);
            }

            $allReceived = $purchaseOrder->items()->get()->every(fn ($line) => (float) $line->received_quantity >= (float) $line->quantity);

            $purchaseOrder->update([
                'status' => $allReceived ? 'received' : 'partially_received',
                'received_at' => $allReceived ? now() : null,
            ]);
        });

        AuditLogger::log('purchase_order.received', $purchaseOrder, [], $purchaseOrder->branch_id);

        return $this->ok($purchaseOrder->fresh(['items.item']));
    }
}
