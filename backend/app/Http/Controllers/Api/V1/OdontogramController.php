<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\OdontogramCondition;
use App\Models\OdontogramEvent;
use App\Models\OdontogramSnapshot;
use App\Models\Patient;
use App\Models\ToothDefinition;
use App\Models\TreatmentPlanItem;
use App\Models\Visit;
use App\Models\VisitDiagnosis;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OdontogramController extends ApiController
{
    public function conditions(): JsonResponse
    {
        $conditions = OdontogramCondition::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $this->tenantId()))
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return $this->ok($conditions);
    }

    public function teeth(): JsonResponse
    {
        return $this->ok(ToothDefinition::query()
            ->where('is_active', true)
            ->orderBy('dentition')
            ->orderBy('arch')
            ->orderBy('position')
            ->get());
    }

    public function show(Patient $patient): JsonResponse
    {
        $this->ctx()->assertBranch($patient->primary_branch_id);

        $eventCounts = OdontogramEvent::query()
            ->where('patient_id', $patient->id)
            ->whereNotNull('visit_id')
            ->select('visit_id', DB::raw('count(*) as aggregate'))
            ->groupBy('visit_id')
            ->pluck('aggregate', 'visit_id');

        $visits = Visit::query()
            ->where('patient_id', $patient->id)
            ->orderByDesc('started_at')
            ->get(['id', 'visit_number', 'status', 'started_at', 'signed_at'])
            ->each(fn (Visit $visit) => $visit->setAttribute(
                'odontogram_events_count',
                (int) ($eventCounts[$visit->id] ?? 0)
            ));

        return $this->ok([
            'patient' => $patient->only(['id', 'medical_record_no', 'first_name', 'middle_name', 'last_name']),
            'teeth' => ToothDefinition::query()->where('is_active', true)->orderBy('code')->get(),
            'conditions' => $this->conditionList(),
            'state' => $this->currentState($patient),
            'visits' => $visits,
            'last_updated_at' => OdontogramEvent::query()->where('patient_id', $patient->id)->max('effective_at'),
        ]);
    }

    public function history(Patient $patient): JsonResponse
    {
        $this->ctx()->assertBranch($patient->primary_branch_id);

        $events = OdontogramEvent::query()
            ->where('patient_id', $patient->id)
            ->with([
                'condition',
                'recorder:id,name',
                'visit:id,visit_number,started_at,status',
                'visitDiagnosis.diagnosis:id,code,name',
                'treatmentPlanItem:id,plan_id,description,tooth_code,surface_code',
                'treatmentPlanItem.plan:id,plan_number,title,status',
            ])
            ->orderByDesc('effective_at')
            ->orderByDesc('created_at')
            ->limit(500)
            ->get();

        return $this->ok($events);
    }

    public function storeEvents(Request $request, Patient $patient): JsonResponse
    {
        $this->ctx()->assertBranch($patient->primary_branch_id);

        $data = $request->validate([
            'visit_id' => ['nullable', 'uuid'],
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.tooth_code' => ['required', 'string', 'max:4'],
            'events.*.surface_code' => ['nullable', 'string', 'max:8'],
            'events.*.condition_id' => ['nullable', 'uuid'],
            'events.*.visit_diagnosis_id' => ['nullable', 'uuid'],
            'events.*.treatment_plan_item_id' => ['nullable', 'uuid'],
            'events.*.event_type' => ['required', 'in:set,clear,note'],
            'events.*.notes' => ['nullable', 'string', 'max:1000'],
            'events.*.effective_at' => ['nullable', 'date'],
        ]);

        $visit = null;
        if (! empty($data['visit_id'])) {
            $visit = Visit::query()->findOrFail($data['visit_id']);
            abort_unless($visit->patient_id === $patient->id, 422, 'VALIDATION_ERROR');
            abort_if($visit->status !== 'draft', 422, 'VISIT_SIGNED');
            $this->ctx()->assertBranch($visit->branch_id);
        }

        $conditions = OdontogramCondition::query()
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $this->tenantId()))
            ->get()
            ->keyBy('id');

        $toothCodes = ToothDefinition::query()->pluck('code')->all();

        foreach ($data['events'] as $index => $event) {
            abort_unless(in_array($event['tooth_code'], $toothCodes, true), 422, 'INVALID_TOOTH_CODE');
            $this->assertSurface($event['tooth_code'], $event['surface_code'] ?? null);

            if ($event['event_type'] === 'set') {
                abort_unless(! empty($event['condition_id']) && $conditions->has($event['condition_id']), 422, 'INVALID_CONDITION');
            } elseif (! empty($event['condition_id'])) {
                abort_unless($conditions->has($event['condition_id']), 422, 'INVALID_CONDITION');
            }

            if (! empty($event['visit_diagnosis_id'])) {
                abort_if($visit === null, 422, 'VISIT_REQUIRED');
                $diagnosis = VisitDiagnosis::query()
                    ->whereKey($event['visit_diagnosis_id'])
                    ->where('visit_id', $visit->id)
                    ->exists();
                abort_unless($diagnosis, 422, 'INVALID_VISIT_DIAGNOSIS');
            }

            if (! empty($event['treatment_plan_item_id'])) {
                $item = TreatmentPlanItem::query()
                    ->with('plan:id,patient_id,branch_id')
                    ->whereKey($event['treatment_plan_item_id'])
                    ->first();
                abort_unless($item !== null && $item->plan?->patient_id === $patient->id, 422, 'INVALID_TREATMENT_PLAN_ITEM');
                $this->ctx()->assertBranch($item->plan->branch_id);
            }
        }

        DB::transaction(function () use ($data, $patient, $visit) {
            $active = $this->activeMarksBySlot($patient);

            foreach ($data['events'] as $event) {
                $tooth = $event['tooth_code'];
                $surface = $event['surface_code'] ?? null;
                $slot = $tooth.'|'.($surface ?? 'whole');
                $effectiveAt = isset($event['effective_at']) ? CarbonImmutable::parse($event['effective_at']) : now();

                if ($event['event_type'] === 'set') {
                    $slotsToClear = $surface === null
                        ? array_values(array_filter(array_keys($active), fn (string $key) => str_starts_with($key, $tooth.'|')))
                        : array_unique([$tooth.'|whole', $slot]);

                    foreach ($slotsToClear as $clearSlot) {
                        foreach ($active[$clearSlot] ?? [] as $mark) {
                            $this->recordEvent($patient, $visit, [
                                'tooth_code' => $mark['tooth_code'],
                                'surface_code' => $mark['surface_code'],
                                'condition_id' => $mark['condition_id'],
                                'event_type' => 'clear',
                            ], $effectiveAt);
                        }
                        unset($active[$clearSlot]);
                    }
                }

                $this->recordEvent($patient, $visit, $event, $effectiveAt);

                if ($event['event_type'] === 'set') {
                    $active[$slot] = [[
                        'tooth_code' => $tooth,
                        'surface_code' => $surface,
                        'condition_id' => $event['condition_id'],
                    ]];
                }

                if ($event['event_type'] === 'clear') {
                    $clearSlots = $surface === null
                        ? array_values(array_filter(array_keys($active), fn (string $key) => str_starts_with($key, $tooth.'|')))
                        : [$slot];

                    foreach ($clearSlots as $clearSlot) {
                        $active[$clearSlot] = array_values(array_filter(
                            $active[$clearSlot] ?? [],
                            fn (array $mark) => ! empty($event['condition_id']) && $mark['condition_id'] !== $event['condition_id']
                        ));
                        if (empty($active[$clearSlot])) {
                            unset($active[$clearSlot]);
                        }
                    }
                }
            }
        });

        AuditLogger::log('odontogram.events_recorded', $patient, [
            'count' => count($data['events']),
            'visit_id' => $visit?->id,
            'teeth' => collect($data['events'])->pluck('tooth_code')->unique()->values()->all(),
        ], $visit?->branch_id);

        return $this->ok([
            'state' => $this->currentState($patient->fresh()),
            'events_recorded' => count($data['events']),
        ]);
    }

    public function compare(Request $request, Patient $patient): JsonResponse
    {
        $this->ctx()->assertBranch($patient->primary_branch_id);

        $data = $request->validate([
            'from_visit_id' => ['required', 'uuid'],
            'to_visit_id' => ['required', 'uuid'],
        ]);

        $visits = Visit::query()
            ->whereIn('id', [$data['from_visit_id'], $data['to_visit_id']])
            ->get()
            ->keyBy('id');

        abort_unless($visits->count() === 2, 422, 'INVALID_COMPARE_VISITS');
        abort_unless($visits->every(fn (Visit $visit) => $visit->patient_id === $patient->id), 422, 'INVALID_COMPARE_VISITS');

        foreach ($visits as $visit) {
            $this->ctx()->assertBranch($visit->branch_id);
        }

        $from = $visits[$data['from_visit_id']];
        $to = $visits[$data['to_visit_id']];
        $fromAt = $this->visitCutoff($from);
        $toAt = $this->visitCutoff($to);

        $fromState = $this->stateAt($patient, $fromAt);
        $toState = $this->stateAt($patient, $toAt);
        $fromByKey = collect($fromState)->keyBy(fn (array $state) => $this->stateKey($state));
        $toByKey = collect($toState)->keyBy(fn (array $state) => $this->stateKey($state));

        $changes = [];
        foreach (array_unique([...$fromByKey->keys()->all(), ...$toByKey->keys()->all()]) as $key) {
            $before = $fromByKey->get($key);
            $after = $toByKey->get($key);
            if ($before !== null && $after !== null) {
                continue;
            }
            $changes[] = [
                'key' => $key,
                'type' => $before === null ? 'added' : 'removed',
                'tooth_code' => $after['tooth_code'] ?? $before['tooth_code'] ?? null,
                'surface_code' => $after['surface_code'] ?? $before['surface_code'] ?? null,
                'from' => $before,
                'to' => $after,
            ];
        }

        return $this->ok([
            'from' => [
                'visit' => $from->only(['id', 'visit_number', 'status', 'started_at', 'signed_at']),
                'at' => $fromAt->toIso8601String(),
                'state' => array_values($fromState),
            ],
            'to' => [
                'visit' => $to->only(['id', 'visit_number', 'status', 'started_at', 'signed_at']),
                'at' => $toAt->toIso8601String(),
                'state' => array_values($toState),
            ],
            'changes' => $changes,
        ]);
    }

    public function snapshot(Request $request, Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);

        $patient = Patient::query()->findOrFail($visit->patient_id);
        $snapshot = OdontogramSnapshot::query()->create([
            'tenant_id' => $this->tenantId(),
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
            'snapshot' => $this->currentState($patient),
            'created_by' => $this->ctx()->userId(),
        ]);

        AuditLogger::log('odontogram.snapshot', $visit, ['snapshot_id' => $snapshot->id], $visit->branch_id);

        return $this->created($snapshot);
    }

    private function conditionList()
    {
        return OdontogramCondition::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $this->tenantId()))
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    /** @return array<int, array<string, mixed>> */
    private function currentState(Patient $patient): array
    {
        return $this->stateAt($patient);
    }

    /** @return array<int, array<string, mixed>> */
    private function stateAt(Patient $patient, ?CarbonInterface $cutoff = null): array
    {
        $query = OdontogramEvent::query()
            ->where('patient_id', $patient->id)
            ->with('condition')
            ->orderBy('effective_at')
            ->orderBy('created_at');

        if ($cutoff !== null) {
            $query->where('effective_at', '<=', $cutoff);
        }

        $state = [];

        foreach ($query->get() as $event) {
            $slot = $event->tooth_code.'|'.($event->surface_code ?? 'whole');

            if ($event->event_type === 'clear') {
                if (empty($event->condition_id)) {
                    unset($state[$slot]);
                } elseif (($state[$slot]['condition_id'] ?? null) === $event->condition_id) {
                    unset($state[$slot]);
                }

                continue;
            }

            if ($event->event_type === 'note') {
                $state[$slot.'|note'] = [
                    'tooth_code' => $event->tooth_code,
                    'surface_code' => $event->surface_code,
                    'condition_id' => null,
                    'condition_code' => null,
                    'condition_name' => null,
                    'condition_name_en' => null,
                    'condition_symbol' => null,
                    'condition_color' => null,
                    'condition_category' => null,
                    'event_type' => 'note',
                    'notes' => $event->notes,
                    'visit_id' => $event->visit_id,
                    'visit_diagnosis_id' => $event->visit_diagnosis_id,
                    'treatment_plan_item_id' => $event->treatment_plan_item_id,
                    'effective_at' => $event->effective_at?->toIso8601String(),
                    'recorded_by' => $event->recorded_by,
                ];

                continue;
            }

            $state[$slot] = [
                'tooth_code' => $event->tooth_code,
                'surface_code' => $event->surface_code,
                'condition_id' => $event->condition_id,
                'condition_code' => $event->condition?->code,
                'condition_name' => $event->condition?->name,
                'condition_name_en' => $event->condition?->name_en,
                'condition_symbol' => $event->condition?->display_symbol,
                'condition_color' => $event->condition?->display_color,
                'condition_category' => $event->condition?->category,
                'event_type' => 'set',
                'notes' => $event->notes,
                'visit_id' => $event->visit_id,
                'visit_diagnosis_id' => $event->visit_diagnosis_id,
                'treatment_plan_item_id' => $event->treatment_plan_item_id,
                'effective_at' => $event->effective_at?->toIso8601String(),
                'recorded_by' => $event->recorded_by,
            ];
        }

        return array_values($state);
    }


    private function recordEvent(Patient $patient, ?Visit $visit, array $event, CarbonInterface $effectiveAt): void
    {
        OdontogramEvent::query()->create([
            'tenant_id' => $this->tenantId(),
            'patient_id' => $patient->id,
            'visit_id' => $visit?->id,
            'visit_diagnosis_id' => $event['visit_diagnosis_id'] ?? null,
            'treatment_plan_item_id' => $event['treatment_plan_item_id'] ?? null,
            'tooth_code' => $event['tooth_code'],
            'surface_code' => $event['surface_code'] ?? null,
            'condition_id' => $event['condition_id'] ?? null,
            'event_type' => $event['event_type'],
            'notes' => $event['notes'] ?? null,
            'effective_at' => $effectiveAt,
            'recorded_by' => $this->ctx()->userId(),
        ]);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function activeMarksBySlot(Patient $patient): array
    {
        $slots = [];

        foreach ($this->stateAt($patient) as $mark) {
            if (($mark['event_type'] ?? null) !== 'set') {
                continue;
            }
            $slot = $mark['tooth_code'].'|'.($mark['surface_code'] ?? 'whole');
            $slots[$slot][] = $mark;
        }

        return $slots;
    }

    private function visitCutoff(Visit $visit): CarbonImmutable
    {
        $latest = OdontogramEvent::query()->where('visit_id', $visit->id)->max('effective_at');

        return CarbonImmutable::parse($latest ?? $visit->started_at ?? now());
    }

    /** @param array<string, mixed> $state */
    private function stateKey(array $state): string
    {
        return $state['tooth_code'].'|'.($state['surface_code'] ?? 'whole').'|'.($state['condition_id'] ?? $state['event_type']);
    }

    private function assertSurface(string $toothCode, ?string $surface): void
    {
        if ($surface === null) {
            return;
        }

        $tooth = ToothDefinition::query()->where('code', $toothCode)->firstOrFail();
        $allowed = ['mesial', 'distal', 'buccal', 'lingual', 'palatal'];
        $allowed[] = $tooth->position >= 4 ? 'occlusal' : 'incisal';

        abort_unless(in_array($surface, $allowed, true), 422, 'INVALID_SURFACE_CODE');
    }
}
