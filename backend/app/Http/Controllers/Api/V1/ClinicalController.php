<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Diagnosis;
use App\Models\ToothDefinition;
use App\Models\Visit;
use App\Models\VisitDiagnosis;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClinicalController extends ApiController
{
    public function dictionary(Request $request): JsonResponse
    {
        $query = Diagnosis::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $this->tenantId()));

        if ($request->filled('search')) {
            $search = '%'.mb_strtolower($request->string('search')).'%';
            $query->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$search])->orWhereRaw('lower(code) like ?', [$search]));
        }

        return $this->ok($query->orderBy('code')->get());
    }

    public function diagnoses(Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);

        return $this->ok($visit->visitDiagnoses()->with('diagnosis')->get());
    }

    public function storeDiagnosis(Request $request, Visit $visit): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        abort_if($visit->status !== 'draft', 422, 'VISIT_SIGNED');

        $data = $request->validate([
            'diagnosis_id' => ['required', 'uuid'],
            'tooth_code' => ['nullable', 'string', 'max:4'],
            'surface_code' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $diagnosis = Diagnosis::query()
            ->whereKey($data['diagnosis_id'])
            ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', $this->tenantId()))
            ->firstOrFail();

        $this->assertToothAndSurface($data['tooth_code'] ?? null, $data['surface_code'] ?? null);

        $entry = VisitDiagnosis::query()->create([
            ...$data,
            'tenant_id' => $this->tenantId(),
            'visit_id' => $visit->id,
            'created_by' => $this->ctx()->userId(),
        ]);

        AuditLogger::log('visit.diagnosis_added', $visit, [
            'diagnosis_code' => $diagnosis->code,
            'tooth_code' => $data['tooth_code'] ?? null,
        ], $visit->branch_id);

        return $this->created($entry->load('diagnosis'));
    }

    public function destroyDiagnosis(Visit $visit, VisitDiagnosis $visitDiagnosis): JsonResponse
    {
        $this->ctx()->assertBranch($visit->branch_id);
        abort_if($visit->status !== 'draft', 422, 'VISIT_SIGNED');
        abort_unless($visitDiagnosis->visit_id === $visit->id, 404);

        $visitDiagnosis->delete();
        AuditLogger::log('visit.diagnosis_removed', $visit, ['visit_diagnosis_id' => $visitDiagnosis->id], $visit->branch_id);

        return $this->ok(['message' => 'تم حذف التشخيص']);
    }

    private function assertToothAndSurface(?string $toothCode, ?string $surfaceCode): void
    {
        if ($toothCode === null) {
            return;
        }

        $tooth = ToothDefinition::query()->where('code', $toothCode)->first();
        abort_if($tooth === null, 422, 'INVALID_TOOTH_CODE');

        if ($surfaceCode === null) {
            return;
        }

        $allowed = ['mesial', 'distal', 'buccal', 'lingual', 'palatal'];
        if ($tooth->position >= 4) {
            $allowed[] = 'occlusal';
        } else {
            $allowed[] = 'incisal';
        }

        abort_unless(in_array($surfaceCode, $allowed, true), 422, 'INVALID_SURFACE_CODE');
    }
}
