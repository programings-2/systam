<?php

namespace Tests\Feature;

use App\Services\TenantProvisioner;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BillingFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $clinic;
    private string $patientId;
    private string $invoiceId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, PlanSeeder::class]);
        $this->clinic = app(TenantProvisioner::class)->provision([
            'name' => 'عيادة الفواتير',
            'slug' => 'billing-clinic',
            'owner_name' => 'المالك',
            'owner_email' => 'owner@billing.test',
            'owner_password' => 'Secret123!',
            'plan_code' => 'professional',
        ]);
        Sanctum::actingAs($this->clinic['user']);

        $this->patientId = $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id)
            ->postJson('/api/v1/patients', [
                'first_name' => 'مريض',
                'last_name' => 'الفاتورة',
                'sex' => 'male',
                'phone' => '+967700000001',
            ])->assertCreated()->json('data.id');

        $this->invoiceId = $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id)
            ->postJson('/api/v1/invoices', [
                'patient_id' => $this->patientId,
                'branch_id' => $this->clinic['branch']->id,
                'issue' => true,
                'items' => [['description' => 'حشوة', 'quantity' => 2, 'unit_price' => 5000]],
            ])->assertCreated()->json('data.id');
    }

    private function tenantHeader()
    {
        return $this->withHeader('X-Tenant-Id', $this->clinic['tenant']->id);
    }

    public function test_invoice_totals_and_balance(): void
    {
        $this->tenantHeader()->getJson('/api/v1/invoices/'.$this->invoiceId)
            ->assertOk()
            ->assertJsonPath('data.total', '10000.00')
            ->assertJsonPath('data.paid_total', '0.00')
            ->assertJsonPath('data.balance_due', '10000.00')
            ->assertJsonPath('data.status', 'issued');
    }

    public function test_payment_reduces_balance_and_is_idempotent(): void
    {
        $payload = [
            'invoice_id' => $this->invoiceId,
            'amount' => 4000,
            'method' => 'cash',
            'idempotency_key' => 'test-idem-1',
        ];

        $paymentId = $this->tenantHeader()->postJson('/api/v1/payments', $payload)
            ->assertCreated()
            ->json('data.id');

        $this->tenantHeader()->postJson('/api/v1/payments', $payload)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $this->assertSame(1, \DB::table('payments')->where('invoice_id', $this->invoiceId)->count());

        $this->tenantHeader()->getJson('/api/v1/invoices/'.$this->invoiceId)
            ->assertOk()
            ->assertJsonPath('data.paid_total', '4000.00')
            ->assertJsonPath('data.balance_due', '6000.00')
            ->assertJsonPath('data.status', 'partially_paid');
    }

    public function test_payment_cannot_exceed_balance(): void
    {
        $this->tenantHeader()->postJson('/api/v1/payments', [
            'invoice_id' => $this->invoiceId,
            'amount' => 10001,
            'method' => 'cash',
        ])->assertStatus(422);
    }

    public function test_refund_updates_balance_and_cannot_exceed_payment(): void
    {
        $paymentId = $this->tenantHeader()->postJson('/api/v1/payments', [
            'invoice_id' => $this->invoiceId,
            'amount' => 4000,
            'method' => 'cash',
        ])->assertCreated()->json('data.id');

        $this->tenantHeader()->postJson('/api/v1/payments/'.$paymentId.'/refunds', [
            'amount' => 1000,
            'reason' => 'تصحيح',
        ])->assertCreated();

        $this->tenantHeader()->getJson('/api/v1/invoices/'.$this->invoiceId)
            ->assertOk()
            ->assertJsonPath('data.paid_total', '3000.00')
            ->assertJsonPath('data.balance_due', '7000.00');

        $this->tenantHeader()->postJson('/api/v1/payments/'.$paymentId.'/refunds', [
            'amount' => 3500,
            'reason' => 'تصحيح',
        ])->assertStatus(422);
    }

    public function test_voided_invoice_cannot_receive_payment(): void
    {
        $this->tenantHeader()->postJson('/api/v1/invoices/'.$this->invoiceId.'/void', [
            'reason' => 'خطأ في الإدخال',
        ])->assertOk();

        $this->tenantHeader()->postJson('/api/v1/payments', [
            'invoice_id' => $this->invoiceId,
            'amount' => 100,
            'method' => 'cash',
        ])->assertStatus(422);
    }
}
