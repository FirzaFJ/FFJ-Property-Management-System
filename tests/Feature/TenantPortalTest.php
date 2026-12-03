<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class TenantPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_endpoints_are_restricted_to_tenant_role(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');

        $this->actingAs($landlord, 'sanctum')
            ->getJson('/api/tenant/dashboard')
            ->assertForbidden();
    }

    public function test_tenant_dashboard_includes_latest_payment_without_exposing_other_tenants_payments(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $otherTenant = $this->createUser('other@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, 'INV-TENANT-DASHBOARD-00001');
        $otherInvoice = $this->createInvoice($otherTenant, 'INV-OTHER-DASHBOARD-00001');
        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'transaction_id' => 'tenant-dashboard-payment',
            'payment_type' => 'bank_transfer',
            'gross_amount' => 1000000,
            'paid_at' => '2026-10-30 10:00:00',
            'status' => 'settlement',
        ]);
        Payment::create([
            'invoice_id' => $otherInvoice->id,
            'transaction_id' => 'other-dashboard-payment',
            'payment_type' => 'cash',
            'gross_amount' => 500000,
            'paid_at' => '2026-10-30 11:00:00',
            'status' => 'settlement',
        ]);

        $this->actingAs($tenant, 'sanctum')
            ->getJson('/api/tenant/dashboard')
            ->assertOk()
            ->assertJsonPath('data.latest_payment.id', $payment->id)
            ->assertJsonPath('data.latest_payment.invoice.invoice_number', 'INV-TENANT-DASHBOARD-00001')
            ->assertJsonMissingPath('data.latest_payment.raw_response');
    }

    public function test_tenant_cannot_read_or_pay_an_invoice_owned_by_another_tenant(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $otherTenant = $this->createUser('other@example.com', 'tenant');
        $invoice = $this->createInvoice($otherTenant);

        $this->actingAs($tenant, 'sanctum')
            ->getJson("/api/invoices/{$invoice->id}")
            ->assertForbidden();

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/snap-token")
            ->assertNotFound();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'UNPAID',
        ]);
    }

    public function test_landlord_cannot_read_or_create_a_payment_for_another_landlords_invoice(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $otherLandlord = $this->createUser('other-landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, 'INV-OTHER-LANDLORD-00001', $otherLandlord->email);
        $invoiceLandlord = $invoice->lease->unit->property->landlord;
        $this->assertNotSame($landlord->id, $invoiceLandlord->id);
        $this->assertSame($otherLandlord->id, $invoiceLandlord->id);

        $this->actingAs($landlord, 'sanctum')
            ->getJson("/api/invoices/{$invoice->id}")
            ->assertNotFound();

        $this->actingAs($landlord, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/snap-token")
            ->assertNotFound();

        $this->actingAs($landlord, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertNotFound();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'UNPAID',
        ]);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_tenant_cannot_call_landlord_invoice_actions(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);

        $this->actingAs($tenant, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertForbidden();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'UNPAID',
        ]);
    }

    public function test_landlord_manual_cash_payment_marks_invoice_paid_and_records_payment(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);
        $invoice->update(['penalty_amount' => 50000]);

        $this->actingAs($landlord, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.payment_type', 'cash')
            ->assertJsonPath('data.gross_amount', 1050000);

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'payment_type' => 'cash',
            'gross_amount' => '1050000.00',
            'status' => 'settlement',
            'recorded_by' => $landlord->id,
        ]);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_landlord_can_record_payment_for_an_expired_invoice(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);
        $invoice->update(['status' => 'EXPIRED']);

        $this->actingAs($landlord, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertOk()
            ->assertJsonPath('data.payment_type', 'cash')
            ->assertJsonPath('data.status', 'settlement');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'payment_type' => 'cash',
            'status' => 'settlement',
        ]);
    }

    public function test_landlord_cannot_record_manual_payment_twice_for_paid_invoice(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);

        $this->actingAs($landlord, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertOk();

        $this->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Tagihan ini tidak dapat dicatat sebagai pembayaran.');

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_unpay_reverses_the_manual_cash_payment_record(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);

        $this->actingAs($landlord, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertOk();

        $this->putJson("/api/invoices/{$invoice->id}/unpay")
            ->assertOk();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'UNPAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'payment_type' => 'cash',
            'status' => 'reversed',
            'paid_at' => null,
        ]);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_landlord_can_end_an_expired_invoice_lease_without_changing_other_records(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);
        $invoice->update(['status' => 'EXPIRED']);
        $lease = $invoice->lease;
        $unit = $lease->unit;
        $paidInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-PAID-UNCHANGED-001',
            'amount' => 1000000,
            'due_date' => '2026-02-16',
            'status' => 'PAID',
        ]);

        $this->travelTo('2026-10-26 12:00:00');

        $this->actingAs($landlord, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/checkout", [
                'checkout_date' => '2026-10-26',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'expired',
            'end_date' => '2026-12-31',
            'checkout_date' => null,
        ]);
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'EXPIRED',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $paidInvoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseCount('payments', 0);

        $this->deleteJson("/api/invoices/{$invoice->id}")
            ->assertMethodNotAllowed();

        $this->assertModelExists($invoice);
        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'expired',
        ]);
    }

    public function test_landlord_cannot_schedule_a_future_checkout_from_an_expired_invoice(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);
        $invoice->update(['status' => 'EXPIRED']);
        $lease = $invoice->lease;
        $unit = $lease->unit;
        $this->travelTo('2026-10-26 12:00:00');

        $this->actingAs($landlord, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/checkout", [
                'checkout_date' => '2026-10-27',
            ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Tagihan EXPIRED hanya dapat diproses untuk check-out hari ini atau tanggal yang sudah lewat.'
            );

        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'active',
            'checkout_date' => null,
        ]);
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'status' => 'occupied',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'EXPIRED',
        ]);
    }

    public function test_repaying_reactivates_the_reversed_manual_payment_record(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant, landlordEmail: $landlord->email);

        $this->actingAs($landlord, 'sanctum')
            ->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertOk();
        $originalPayment = Payment::query()->where('invoice_id', $invoice->id)->sole();

        $this->putJson("/api/invoices/{$invoice->id}/unpay")
            ->assertOk();
        $this->putJson("/api/invoices/{$invoice->id}/pay")
            ->assertOk()
            ->assertJsonPath('data.id', $originalPayment->id)
            ->assertJsonPath('data.transaction_id', $originalPayment->transaction_id)
            ->assertJsonPath('data.status', 'settlement');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $originalPayment->id,
            'invoice_id' => $invoice->id,
            'status' => 'settlement',
        ]);
        $this->assertDatabaseCount('payments', 1);

        $reactivatedPayment = Payment::findOrFail($originalPayment->id);
        $rawResponse = json_decode($reactivatedPayment->raw_response, true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotNull($reactivatedPayment->paid_at);
        $this->assertCount(1, $rawResponse['reversal_history']);
    }

    public function test_tenant_can_get_a_snap_token_only_for_their_unpaid_invoice(): void
    {
        config([
            'services.midtrans.client_key' => 'SB-Mid-client-test',
            'services.midtrans.is_production' => false,
        ]);
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);
        $midtrans = $this->mock(MidtransService::class);
        $midtrans->shouldReceive('createSnapToken')
            ->once()
            ->withArgs(fn (Invoice $requestedInvoice) => $requestedInvoice->is($invoice))
            ->andReturn([
                'snap_token' => 'snap-token',
                'payment_url' => 'https://example.test/payment',
            ]);

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/snap-token")
            ->assertOk()
            ->assertJsonPath('snap_token', 'snap-token')
            ->assertJsonPath('client_key', 'SB-Mid-client-test')
            ->assertJsonPath('is_production', false);

        $invoice->update(['status' => 'PAID']);

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/snap-token")
            ->assertUnprocessable();
    }

    public function test_payment_token_request_requires_a_midtrans_client_key(): void
    {
        config(['services.midtrans.client_key' => null]);
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/snap-token")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Client Key Midtrans belum dikonfigurasi oleh pengelola.');
    }

    public function test_tenant_payment_status_sync_marks_settled_invoice_paid_and_records_payment(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);
        $midtrans = $this->mock(MidtransService::class);
        $midtrans->shouldReceive('getTransactionStatus')
            ->once()
            ->withArgs(fn (Invoice $requestedInvoice) => $requestedInvoice->is($invoice))
            ->andReturn((object) [
                'order_id' => $invoice->invoice_number,
                'transaction_id' => 'midtrans-transaction-001',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'gross_amount' => '1000000.00',
                'payment_type' => 'bank_transfer',
            ]);

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/sync-payment")
            ->assertOk()
            ->assertJsonPath('invoice_status', 'PAID');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'transaction_id' => 'midtrans-transaction-001',
            'status' => 'settlement',
            'gross_amount' => 1000000,
        ]);
    }

    public function test_tenant_cannot_sync_another_tenants_payment_status(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $otherTenant = $this->createUser('other@example.com', 'tenant');
        $invoice = $this->createInvoice($otherTenant);

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/sync-payment")
            ->assertNotFound();
    }

    public function test_payment_status_sync_rejects_a_midtrans_amount_that_differs_from_invoice(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);
        $midtrans = $this->mock(MidtransService::class);
        $midtrans->shouldReceive('getTransactionStatus')
            ->once()
            ->andReturn((object) [
                'order_id' => $invoice->invoice_number,
                'transaction_id' => 'midtrans-transaction-mismatch',
                'transaction_status' => 'settlement',
                'gross_amount' => '1.00',
                'payment_type' => 'bank_transfer',
            ]);

        $this->actingAs($tenant, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/sync-payment")
            ->assertStatus(502)
            ->assertJsonPath(
                'message',
                'Status pembayaran belum dapat diverifikasi. Silakan coba lagi beberapa saat.'
            );

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'UNPAID',
        ]);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_valid_midtrans_webhook_marks_invoice_paid_and_records_payment(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);
        $serverKey = 'test-midtrans-server-key';
        $invoice->lease->unit->property->landlord->update([
            'midtrans_server_key' => $serverKey,
        ]);
        $grossAmount = '1000000.00';
        $payload = [
            'order_id' => $invoice->invoice_number,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => hash(
                'sha512',
                $invoice->invoice_number.'200'.$grossAmount.$serverKey
            ),
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'midtrans-webhook-transaction-001',
            'payment_type' => 'bank_transfer',
        ];

        $this->postJson('/api/webhooks/payment', $payload)
            ->assertOk()
            ->assertJsonPath('invoice_status', 'PAID');

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'transaction_id' => 'midtrans-webhook-transaction-001',
            'payment_type' => 'bank_transfer',
            'gross_amount' => 1000000,
            'status' => 'settlement',
        ]);
    }

    public function test_midtrans_webhook_with_invalid_signature_does_not_update_invoice_or_payment(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $invoice = $this->createInvoice($tenant);
        $invoice->lease->unit->property->landlord->update([
            'midtrans_server_key' => 'test-midtrans-server-key',
        ]);

        $this->postJson('/api/webhooks/payment', [
            'order_id' => $invoice->invoice_number,
            'status_code' => '200',
            'gross_amount' => '1000000.00',
            'signature_key' => 'invalid-signature',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'midtrans-invalid-signature-001',
            'payment_type' => 'bank_transfer',
        ])->assertForbidden();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'UNPAID',
        ]);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_tenant_invoice_list_contains_only_their_records_and_is_paginated(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $otherTenant = $this->createUser('other@example.com', 'tenant');
        $ownInvoice = $this->createInvoice($tenant);
        $this->createInvoice($otherTenant, 'INV-OTHER-00001');

        $this->actingAs($tenant, 'sanctum')
            ->getJson('/api/tenant/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $ownInvoice->id)
            ->assertJsonPath('data.current_page', 1);
    }

    public function test_tenant_can_report_maintenance_only_for_an_active_lease_unit(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $otherTenant = $this->createUser('other@example.com', 'tenant');
        $unit = $this->createUnitFor($tenant, 'landlord@example.com');
        $otherUnit = $this->createUnitFor($otherTenant, 'other-landlord@example.com');
        Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);

        $this->actingAs($tenant, 'sanctum')
            ->postJson('/api/tenant/maintenance', [
                'unit_id' => $unit->id,
                'title' => 'Keran bocor',
                'description' => 'Keran kamar mandi bocor.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'Open');

        $this->actingAs($tenant, 'sanctum')
            ->postJson('/api/tenant/maintenance', [
                'unit_id' => $otherUnit->id,
                'title' => 'Laporan tidak sah',
                'description' => 'Unit milik tenant lain.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('unit_id');

        $this->assertDatabaseCount('maintenance_requests', 1);
    }

    public function test_login_is_rate_limited_after_repeated_attempts(): void
    {
        RateLimiter::clear('nonexistent@example.com|127.0.0.1');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'nonexistent@example.com',
                'password' => 'invalid-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'nonexistent@example.com',
            'password' => 'invalid-password',
        ])->assertTooManyRequests();
    }

    public function test_logout_revokes_the_current_personal_access_token(): void
    {
        $tenant = $this->createUser('tenant@example.com', 'tenant');
        $token = $tenant->createToken('test-token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    private function createInvoice(
        User $tenant,
        ?string $invoiceNumber = null,
        ?string $landlordEmail = null
    ): Invoice {
        $unit = $this->createUnitFor(
            $tenant,
            $landlordEmail ?? $tenant->email.'.landlord@example.com'
        );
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
            'invoice_number' => $invoiceNumber ?? 'INV-'.$tenant->id.'-'.uniqid(),
            'amount' => 1000000,
            'penalty_amount' => 0,
            'due_date' => '2026-02-16',
            'status' => 'UNPAID',
        ]);
    }

    private function createUnitFor(User $tenant, string $landlordEmail): Unit
    {
        $landlord = User::where('email', $landlordEmail)->first()
            ?? $this->createUser($landlordEmail, 'landlord');
        $property = Property::create([
            'landlord_id' => $landlord->id,
            'name' => 'Kost Example',
            'address' => 'Jl. Contoh',
            'type' => 'kost',
        ]);

        return Unit::create([
            'property_id' => $property->id,
            'unit_number' => '101',
            'type' => 'Standard',
            'monthly_price' => 1000000,
            'status' => 'occupied',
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
