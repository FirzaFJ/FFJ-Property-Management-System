<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_landlord_financial_report_aggregates_only_successful_payments_for_owned_properties(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($landlord, $tenant);
        $this->createPayment($invoice, 'report-settlement-jan', 'settlement', '100.00', '2026-01-15 10:00:00');
        $this->createPayment(
            $invoice,
            'report-capture-mar',
            'capture',
            '250.00',
            '2026-03-10 10:00:00',
            ['fraud_status' => 'accept']
        );
        $this->createPayment(
            $invoice,
            'report-capture-rejected-mar',
            'capture',
            '600.00',
            '2026-03-11 10:00:00',
            ['fraud_status' => 'challenge']
        );
        $this->createPayment($invoice, 'report-pending-mar', 'pending', '900.00', '2026-03-12 10:00:00');
        $this->createPayment($invoice, 'report-reversed-feb', 'reversed', '700.00', '2026-02-10 10:00:00');
        $this->createPayment($invoice, 'report-unpaid-date', 'settlement', '800.00', null);

        $otherLandlord = $this->createUser('other-landlord@example.com', 'landlord');
        $otherTenant = $this->createUser('other-tenant@example.com', 'tenant');
        $otherInvoice = $this->createInvoice($otherLandlord, $otherTenant, 'INV-OTHER-REPORT-001');
        $this->createPayment($otherInvoice, 'report-other-landlord', 'settlement', '5000.00', '2026-02-10 10:00:00');

        $this->actingAs($landlord, 'sanctum')
            ->getJson('/api/reports/financial?start_date=2026-01-01&end_date=2026-03-31')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 350)
            ->assertJsonPath('data.summary.transaction_count', 2)
            ->assertJsonPath('data.summary.average', 175)
            ->assertJsonPath('data.monthly.0.month', '2026-01')
            ->assertJsonPath('data.monthly.0.total', 100)
            ->assertJsonPath('data.monthly.1.total', 0)
            ->assertJsonPath('data.monthly.2.total', 250)
            ->assertJsonCount(2, 'data.payments.data')
            ->assertJsonPath('data.payments.data.0.transaction_id', 'report-capture-mar')
            ->assertJsonPath('data.payments.data.0.invoice_number', $invoice->invoice_number)
            ->assertJsonPath('data.payments.data.0.tenant_name', $tenant->name)
            ->assertJsonMissingPath('data.payments.data.0.raw_response');
    }

    public function test_landlord_can_filter_financial_report_by_owned_property_only(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $property = $this->createProperty($landlord);
        $firstInvoice = $this->createInvoice($landlord, $tenant, 'INV-FILTER-001', $property);
        $secondInvoice = $this->createInvoice($landlord, $tenant, 'INV-FILTER-002');
        $this->createPayment($firstInvoice, 'report-filter-first', 'settlement', '100.00', '2026-02-10 10:00:00');
        $this->createPayment($secondInvoice, 'report-filter-second', 'settlement', '200.00', '2026-02-11 10:00:00');

        $this->actingAs($landlord, 'sanctum')
            ->getJson("/api/reports/financial?start_date=2026-02-01&end_date=2026-02-28&property_id={$property->id}")
            ->assertOk()
            ->assertJsonPath('data.summary.total', 100)
            ->assertJsonCount(1, 'data.payments.data');

        $otherLandlord = $this->createUser('other-landlord@example.com', 'landlord');
        $otherProperty = $this->createProperty($otherLandlord);

        $this->getJson("/api/reports/financial?start_date=2026-02-01&end_date=2026-02-28&property_id={$otherProperty->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('property_id');
    }

    public function test_landlord_can_export_filtered_successful_transactions_as_csv(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $tenant->update(['name' => '=SUM(1,1)']);
        $invoice = $this->createInvoice($landlord, $tenant, 'INV-EXPORT-001');
        $this->createPayment($invoice, 'report-export-success', 'settlement', '125.00', '2026-02-10 10:00:00');
        $this->createPayment($invoice, 'report-export-pending', 'pending', '900.00', '2026-02-11 10:00:00');

        $response = $this->actingAs($landlord, 'sanctum')
            ->get('/api/reports/financial/export?start_date=2026-02-01&end_date=2026-02-28');

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition', 'attachment; filename=laporan-pemasukan.csv');

        $content = $response->streamedContent();
        $this->assertStringContainsString('INV-EXPORT-001', $content);
        $this->assertStringContainsString("'=SUM(1,1)", $content);
        $this->assertStringNotContainsString('900.00', $content);
    }

    public function test_tenant_cannot_access_landlord_financial_report_endpoints(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');

        $this->actingAs($tenant, 'sanctum')
            ->getJson('/api/reports/financial?start_date=2026-01-01&end_date=2026-01-31')
            ->assertForbidden();

        $this->getJson('/api/reports/financial/export?start_date=2026-01-01&end_date=2026-01-31')
            ->assertForbidden();
    }

    public function test_financial_report_requires_authentication_and_valid_date_range(): void
    {
        $this->getJson('/api/reports/financial?start_date=2026-02-01&end_date=2026-01-31')
            ->assertUnauthorized();

        $landlord = $this->createUser('landlord@example.com', 'landlord');

        $this->actingAs($landlord, 'sanctum')
            ->getJson('/api/reports/financial?start_date=2026-02-01&end_date=2026-01-31')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    private function createInvoice(
        User $landlord,
        User $tenant,
        ?string $invoiceNumber = null,
        ?Property $property = null
    ): Invoice {
        $property ??= $this->createProperty($landlord);
        $unit = Unit::create([
            'property_id' => $property->id,
            'unit_number' => '101',
            'type' => 'Standard',
            'monthly_price' => 1000000,
            'status' => 'occupied',
        ]);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);

        return Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => $invoiceNumber ?? 'INV-REPORT-'.$tenant->id.'-'.uniqid(),
            'amount' => 1000000,
            'penalty_amount' => 0,
            'due_date' => '2026-02-16',
            'status' => 'PAID',
        ]);
    }

    private function createPayment(
        Invoice $invoice,
        string $transactionId,
        string $status,
        string $amount,
        ?string $paidAt,
        ?array $rawResponse = null
    ): Payment {
        return Payment::create([
            'invoice_id' => $invoice->id,
            'transaction_id' => $transactionId,
            'payment_type' => 'bank_transfer',
            'gross_amount' => $amount,
            'paid_at' => $paidAt,
            'status' => $status,
            'raw_response' => $rawResponse === null ? null : json_encode($rawResponse, JSON_THROW_ON_ERROR),
        ]);
    }

    private function createProperty(User $landlord): Property
    {
        return Property::create([
            'landlord_id' => $landlord->id,
            'name' => 'Kost Report '.$landlord->id.' '.uniqid(),
            'address' => 'Jl. Contoh',
            'type' => 'kost',
        ]);
    }

    private function createUser(string $email, string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Example',
            'email' => $email,
            'password' => 'password',
            'role' => $role,
        ]);
    }
}
