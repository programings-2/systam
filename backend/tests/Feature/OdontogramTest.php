<?php

namespace Tests\Feature;

use App\Models\OdontogramCondition;
use App\Models\Patient;
use App\Models\Visit;
use App\Services\TenantProvisioner;
use Database\Seeders\OdontogramConditionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\ToothDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OdontogramTest extends TestCase
{
    use RefreshDatabase;

    private array $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            PermissionSeeder::class,
            PlanSeeder::class,
            ToothDefinitionSeeder::class,
            OdontogramConditionSeeder::class,
        ]);

        $this->clinic = app(TenantProvisioner::class)->provision([
            'name' => 'عيادة المخطط',
            'slug' => 'odontogram-clinic',
            'owner_name' => 'مالك العيادة',
            'owner_email' => 'odontogram-owner@example.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
    }

    private function actingAsOwner(?array $clinic = null): array
    {
        $clinic ??= $this->clinic;
        Sanctum::actingAs($clinic['user']);

        return ['X-Tenant-Id' => $clinic['tenant']->id];
    }

    private function patient(?array $clinic = null, string $name = 'مريض'): Patient
    {
        $clinic ??= $this->clinic;

        return Patient::query()->create([
            'tenant_id' => $clinic['tenant']->id,
            'primary_branch_id' => $clinic['branch']->id,
            'medical_record_no' => 'MR-'.uniqid(),
            'first_name' => $name,
            'last_name' => 'اختبار',
            'sex' => 'male',
            'phone' => '+96770000'.rand(1000, 9999),
            'status' => 'active',
        ]);
    }

    private function visit(Patient $patient, string $number, string $startedAt, string $status = 'draft'): Visit
    {
        return Visit::query()->create([
            'tenant_id' => $patient->tenant_id,
            'branch_id' => $patient->primary_branch_id,
            'patient_id' => $patient->id,
            'doctor_user_id' => $this->clinic['user']->id,
            'visit_number' => $number,
            'status' => $status,
            'started_at' => $startedAt,
            'created_by' => $this->clinic['user']->id,
        ]);
    }

    private function condition(string $code): OdontogramCondition
    {
        return OdontogramCondition::query()->where('code', $code)->firstOrFail();
    }

    public function test_patient_odontogram_returns_dictionary_state_and_visits(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();

        $this->withHeaders($headers)
            ->getJson("/api/v1/patients/{$patient->id}/odontogram")
            ->assertOk()
            ->assertJsonPath('data.patient.id', $patient->id)
            ->assertJsonCount(52, 'data.teeth')
            ->assertJsonCount(12, 'data.conditions')
            ->assertJsonCount(0, 'data.state')
            ->assertJsonStructure(['data' => ['teeth', 'conditions', 'state', 'visits', 'last_updated_at']]);
    }

    public function test_events_are_recorded_and_current_state_is_derived_from_event_log(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $visit = $this->visit($patient, 'VIS-001', '2026-01-01T09:00:00Z');
        $caries = $this->condition('caries');

        $this->withHeaders($headers)
            ->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
                'visit_id' => $visit->id,
                'events' => [[
                    'tooth_code' => '16',
                    'surface_code' => 'occlusal',
                    'condition_id' => $caries->id,
                    'event_type' => 'set',
                    'notes' => 'تسوس عميق',
                    'effective_at' => '2026-01-01T09:10:00Z',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.events_recorded', 1)
            ->assertJsonPath('data.state.0.tooth_code', '16')
            ->assertJsonPath('data.state.0.condition_code', 'caries');

        $this->withHeaders($headers)
            ->getJson("/api/v1/patients/{$patient->id}/odontogram/history")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.surface_code', 'occlusal')
            ->assertJsonPath('data.0.condition.code', 'caries');

        $this->withHeaders($headers)
            ->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
                'events' => [[
                    'tooth_code' => '16',
                    'surface_code' => 'occlusal',
                    'condition_id' => $caries->id,
                    'event_type' => 'clear',
                    'effective_at' => '2026-01-02T09:00:00Z',
                ]],
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data.state');

        $this->withHeaders($headers)
            ->getJson("/api/v1/patients/{$patient->id}/odontogram/history")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_new_condition_replaces_conflicting_condition_on_the_same_surface(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $visit = $this->visit($patient, 'VIS-010', '2026-01-01T09:00:00Z');
        $caries = $this->condition('caries');
        $crown = $this->condition('crown');

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'visit_id' => $visit->id,
            'events' => [[
                'tooth_code' => '16',
                'surface_code' => 'occlusal',
                'condition_id' => $caries->id,
                'event_type' => 'set',
            ]],
        ])->assertOk();

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'visit_id' => $visit->id,
            'events' => [[
                'tooth_code' => '16',
                'surface_code' => 'occlusal',
                'condition_id' => $crown->id,
                'event_type' => 'set',
            ]],
        ])->assertOk()
            ->assertJsonCount(1, 'data.state')
            ->assertJsonPath('data.state.0.condition_code', 'crown');

        $this->assertDatabaseHas('odontogram_events', [
            'patient_id' => $patient->id,
            'visit_id' => $visit->id,
            'tooth_code' => '16',
            'condition_id' => $caries->id,
            'event_type' => 'clear',
            'recorded_by' => $this->clinic['user']->id,
        ]);

        $this->withHeaders($headers)->getJson("/api/v1/patients/{$patient->id}/odontogram/history")
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_whole_tooth_condition_clears_surface_findings_and_surface_finding_clears_whole_condition(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $caries = $this->condition('caries');
        $missing = $this->condition('missing');

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'events' => [
                ['tooth_code' => '46', 'surface_code' => 'occlusal', 'condition_id' => $caries->id, 'event_type' => 'set'],
                ['tooth_code' => '46', 'surface_code' => 'mesial', 'condition_id' => $caries->id, 'event_type' => 'set'],
            ],
        ])->assertOk()->assertJsonCount(2, 'data.state');

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'events' => [['tooth_code' => '46', 'condition_id' => $missing->id, 'event_type' => 'set']],
        ])->assertOk()
            ->assertJsonCount(1, 'data.state')
            ->assertJsonPath('data.state.0.condition_code', 'missing')
            ->assertJsonPath('data.state.0.surface_code', null);

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'events' => [['tooth_code' => '46', 'surface_code' => 'distal', 'condition_id' => $caries->id, 'event_type' => 'set']],
        ])->assertOk()
            ->assertJsonCount(1, 'data.state')
            ->assertJsonPath('data.state.0.condition_code', 'caries')
            ->assertJsonPath('data.state.0.surface_code', 'distal');
    }

    public function test_surface_codes_are_validated_against_the_tooth_type(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $caries = $this->condition('caries');

        $this->withHeaders($headers)
            ->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
                'events' => [[
                    'tooth_code' => '11',
                    'surface_code' => 'occlusal',
                    'condition_id' => $caries->id,
                    'event_type' => 'set',
                ]],
            ])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
                'events' => [[
                    'tooth_code' => '99',
                    'condition_id' => $caries->id,
                    'event_type' => 'set',
                ]],
            ])
            ->assertStatus(422);
    }

    public function test_signed_visit_rejects_odontogram_writes(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $visit = $this->visit($patient, 'VIS-002', '2026-01-01T09:00:00Z', 'signed');
        $caries = $this->condition('caries');

        $this->withHeaders($headers)
            ->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
                'visit_id' => $visit->id,
                'events' => [[
                    'tooth_code' => '16',
                    'condition_id' => $caries->id,
                    'event_type' => 'set',
                ]],
            ])
            ->assertStatus(422);
    }

    public function test_compare_returns_changes_between_two_visits(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $first = $this->visit($patient, 'VIS-003', '2026-01-01T09:00:00Z');
        $second = $this->visit($patient, 'VIS-004', '2026-02-01T09:00:00Z');
        $caries = $this->condition('caries');
        $crown = $this->condition('crown');

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'visit_id' => $first->id,
            'events' => [
                ['tooth_code' => '16', 'surface_code' => 'occlusal', 'condition_id' => $caries->id, 'event_type' => 'set', 'effective_at' => '2026-01-01T09:10:00Z'],
                ['tooth_code' => '11', 'condition_id' => $caries->id, 'event_type' => 'set', 'effective_at' => '2026-01-01T09:20:00Z'],
            ],
        ])->assertOk();

        $this->withHeaders($headers)->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
            'visit_id' => $second->id,
            'events' => [
                ['tooth_code' => '16', 'surface_code' => 'occlusal', 'condition_id' => $caries->id, 'event_type' => 'clear', 'effective_at' => '2026-02-01T09:10:00Z'],
                ['tooth_code' => '11', 'condition_id' => $caries->id, 'event_type' => 'clear', 'effective_at' => '2026-02-01T09:20:00Z'],
                ['tooth_code' => '11', 'condition_id' => $crown->id, 'event_type' => 'set', 'effective_at' => '2026-02-01T09:21:00Z'],
            ],
        ])->assertOk();

        $response = $this->withHeaders($headers)
            ->getJson("/api/v1/patients/{$patient->id}/odontogram/compare?from_visit_id={$first->id}&to_visit_id={$second->id}")
            ->assertOk()
            ->assertJsonPath('data.from.visit.id', $first->id)
            ->assertJsonPath('data.to.visit.id', $second->id)
            ->assertJsonCount(3, 'data.changes');

        $changes = collect($response->json('data.changes'));
        $this->assertTrue($changes->contains(fn (array $change) => $change['tooth_code'] === '16' && $change['type'] === 'removed'));
        $this->assertTrue($changes->contains(fn (array $change) => $change['tooth_code'] === '11' && $change['type'] === 'removed'));
        $this->assertTrue($changes->contains(fn (array $change) => $change['tooth_code'] === '11' && $change['type'] === 'added'));
    }

    public function test_another_tenant_cannot_read_or_write_a_patient_odontogram(): void
    {
        $patient = $this->patient();

        $other = app(TenantProvisioner::class)->provision([
            'name' => 'عيادة أخرى',
            'slug' => 'odontogram-other',
            'owner_name' => 'مالك أخرى',
            'owner_email' => 'other-owner@example.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
        $otherHeaders = $this->actingAsOwner($other);
        $caries = $this->condition('caries');

        $this->withHeaders($otherHeaders)
            ->getJson("/api/v1/patients/{$patient->id}/odontogram")
            ->assertStatus(404);

        $this->withHeaders($otherHeaders)
            ->postJson("/api/v1/patients/{$patient->id}/odontogram/events", [
                'events' => [[
                    'tooth_code' => '16',
                    'condition_id' => $caries->id,
                    'event_type' => 'set',
                ]],
            ])
            ->assertStatus(404);

        $this->assertDatabaseMissing('odontogram_events', ['patient_id' => $patient->id]);
    }

    public function test_compare_rejects_a_visit_from_another_patient(): void
    {
        $headers = $this->actingAsOwner();
        $patient = $this->patient();
        $otherPatient = $this->patient(null, 'مريض آخر');
        $visit = $this->visit($patient, 'VIS-005', '2026-01-01T09:00:00Z');
        $foreignVisit = $this->visit($otherPatient, 'VIS-006', '2026-01-01T09:00:00Z');

        $this->withHeaders($headers)
            ->getJson("/api/v1/patients/{$patient->id}/odontogram/compare?from_visit_id={$visit->id}&to_visit_id={$foreignVisit->id}")
            ->assertStatus(422);
    }

    public function test_tenant_specific_condition_is_only_visible_to_its_tenant(): void
    {
        $headers = $this->actingAsOwner();

        $this->withHeaders($headers)
            ->getJson('/api/v1/odontogram/conditions')
            ->assertOk()
            ->assertJsonCount(12, 'data');

        OdontogramCondition::query()->create([
            'tenant_id' => $this->clinic['tenant']->id,
            'code' => 'clinic_specific',
            'name' => 'حالة خاصة',
            'name_en' => 'Clinic specific',
            'category' => 'finding',
            'display_color' => '#0EA5E9',
            'display_symbol' => 'S',
            'is_active' => true,
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/odontogram/conditions')
            ->assertOk()
            ->assertJsonCount(13, 'data');
    }
}
