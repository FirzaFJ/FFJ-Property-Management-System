<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class LeaseBillingDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_invoice_and_billing_day_use_the_midpoint_of_the_lease(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $unit = $this->createUnit($landlord);

        $this->actingAs($landlord, 'sanctum')
            ->postJson('/api/leases', [
                'unit_id' => $unit->id,
                'name' => 'Tenant Example',
                'email' => 'tenant@example.com',
                'phone_number' => '081234567890',
                'start_date' => '2026-01-01',
                'end_date' => '2026-01-31',
            ])
            ->assertCreated()
            ->assertJsonPath('data.billing_day', 16);

        $lease = Lease::firstOrFail();
        $this->assertDatabaseHas('invoices', [
            'lease_id' => $lease->id,
            'due_date' => '2026-01-16',
        ]);
    }

    public function test_tenant_with_an_active_lease_cannot_be_assigned_to_another_unit(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $currentUnit = $this->createUnit($landlord);
        $newUnit = $this->createUnit($landlord);
        Lease::create([
            'unit_id' => $currentUnit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $currentUnit->update(['status' => 'occupied']);

        $this->actingAs($landlord, 'sanctum')
            ->postJson('/api/leases', [
                'unit_id' => $newUnit->id,
                'name' => $tenant->name,
                'email' => $tenant->email,
                'phone_number' => '081234567890',
                'start_date' => '2026-02-01',
                'end_date' => '2026-02-28',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email')
            ->assertJsonPath(
                'errors.email.0',
                'Penyewa ini masih memiliki sewa aktif. Selesaikan sewa saat ini sebelum membuat sewa baru.'
            );

        $this->assertDatabaseCount('leases', 1);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseHas('units', [
            'id' => $newUnit->id,
            'status' => 'available',
        ]);
    }

    public function test_tenant_can_be_assigned_a_new_lease_after_the_previous_lease_ends(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $previousUnit = $this->createUnit($landlord);
        $newUnit = $this->createUnit($landlord);
        Lease::create([
            'unit_id' => $previousUnit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'billing_day' => 16,
            'status' => 'complete',
        ]);

        $this->actingAs($landlord, 'sanctum')
            ->postJson('/api/leases', [
                'unit_id' => $newUnit->id,
                'name' => $tenant->name,
                'email' => $tenant->email,
                'phone_number' => '081234567890',
                'start_date' => '2026-02-01',
                'end_date' => '2026-02-28',
            ])
            ->assertCreated()
            ->assertJsonPath('data.tenant_id', $tenant->id)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseCount('leases', 2);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('units', [
            'id' => $newUnit->id,
            'status' => 'occupied',
        ]);
    }

    public function test_landlord_tenant_list_includes_active_lease_unit_for_selection_feedback(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);

        $this->actingAs($landlord, 'sanctum')
            ->getJson('/api/tenants')
            ->assertOk()
            ->assertJsonPath('data.0.id', $tenant->id)
            ->assertJsonPath('data.0.leases.0.id', $lease->id)
            ->assertJsonPath('data.0.leases.0.unit.unit_number', $unit->unit_number)
            ->assertJsonPath('data.0.leases.0.unit.property.name', $unit->property->name);
    }

    public function test_recurring_invoice_uses_month_end_when_billing_day_is_not_in_the_month(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $unit = $this->createUnit($landlord);
        $tenant = $this->createUser('tenant@example.com');
        Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'billing_day' => 31,
            'status' => 'active',
        ]);

        Bus::fake();
        $this->travelTo(now()->setDate(2026, 2, 23)->startOfDay());

        $this->artisan('billing:generate-recurring')->assertSuccessful();

        $this->assertDatabaseHas('invoices', [
            'due_date' => '2026-02-28',
            'status' => 'UNPAID',
        ]);
    }

    public function test_renewed_lease_and_invoice_use_the_midpoint_as_billing_date(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-202601-00001',
            'amount' => 1000000,
            'due_date' => '2026-01-16',
            'status' => 'PAID',
        ]);

        $this->actingAs($landlord, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/renew", [
                'new_end_date' => '2026-03-03',
                'amount' => 1000000,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('leases', [
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-02-01',
            'end_date' => '2026-03-03',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('invoices', [
            'due_date' => '2026-02-16',
            'status' => 'UNPAID',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'COMPLETE',
        ]);
    }

    public function test_renewal_rejects_an_end_date_before_the_new_start_date(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-202601-00001',
            'amount' => 1000000,
            'due_date' => '2026-01-16',
            'status' => 'PAID',
        ]);

        $this->actingAs($landlord, 'sanctum')
            ->postJson("/api/invoices/{$invoice->id}/renew", [
                'new_end_date' => '2026-01-31',
                'amount' => 1000000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('new_end_date');

        $this->assertDatabaseCount('leases', 1);
        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'PAID',
        ]);
    }

    public function test_overdue_invoice_expires_without_ending_the_active_lease_or_vacating_its_unit(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $unit->update(['status' => 'occupied']);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $invoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-OVERDUE-001',
            'amount' => 1000000,
            'due_date' => '2026-10-25',
            'status' => 'UNPAID',
        ]);
        $this->travelTo(Carbon::parse('2026-10-26 00:00:00', 'Asia/Jakarta'));

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'EXPIRED',
        ]);
        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'status' => 'occupied',
        ]);
    }

    public function test_lease_automatically_completes_after_end_date_and_archives_only_paid_invoices(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $unit->update(['status' => 'occupied']);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-10-25',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $paidInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-END-PAID-001',
            'amount' => 1000000,
            'due_date' => '2026-10-16',
            'status' => 'PAID',
        ]);
        $overdueInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-END-OVERDUE-001',
            'amount' => 1000000,
            'due_date' => '2026-10-20',
            'status' => 'UNPAID',
        ]);
        $currentInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-END-CURRENT-001',
            'amount' => 1000000,
            'due_date' => '2026-10-30',
            'status' => 'UNPAID',
        ]);
        $this->travelTo(Carbon::parse('2026-10-26 00:00:00', 'Asia/Jakarta'));

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'complete',
        ]);
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $paidInvoice->id,
            'status' => 'COMPLETE',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $overdueInvoice->id,
            'status' => 'EXPIRED',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $currentInvoice->id,
            'status' => 'UNPAID',
        ]);
    }

    public function test_scheduled_checkout_is_skipped_when_lease_has_an_unpaid_invoice(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $unit->update(['status' => 'occupied']);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'checkout_date' => '2026-10-26',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $paidInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-CHECKOUT-PAID-001',
            'amount' => 1000000,
            'due_date' => '2026-10-16',
            'status' => 'PAID',
        ]);
        $unpaidInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-CHECKOUT-UNPAID-001',
            'amount' => 1000000,
            'due_date' => '2026-10-30',
            'status' => 'UNPAID',
        ]);
        $expiredInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-CHECKOUT-EXPIRED-001',
            'amount' => 1000000,
            'due_date' => '2026-10-20',
            'status' => 'EXPIRED',
        ]);
        $this->travelTo(Carbon::parse('2026-10-26 00:00:00', 'Asia/Jakarta'));

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'active',
            'end_date' => '2026-12-31',
            'checkout_date' => '2026-10-26',
        ]);
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'status' => 'occupied',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $paidInvoice->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $unpaidInvoice->id,
            'status' => 'UNPAID',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $expiredInvoice->id,
            'status' => 'EXPIRED',
        ]);
    }

    public function test_scheduled_checkout_completes_lease_when_all_invoices_are_paid(): void
    {
        $landlord = $this->createUser('landlord@example.com', 'landlord');
        $tenant = $this->createUser('tenant@example.com');
        $unit = $this->createUnit($landlord);
        $unit->update(['status' => 'occupied']);
        $lease = Lease::create([
            'unit_id' => $unit->id,
            'tenant_id' => $tenant->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'checkout_date' => '2026-10-26',
            'billing_day' => 16,
            'status' => 'active',
        ]);
        $paidInvoice = Invoice::create([
            'lease_id' => $lease->id,
            'invoice_number' => 'INV-CHECKOUT-PAID-ONLY-001',
            'amount' => 1000000,
            'due_date' => '2026-10-16',
            'status' => 'PAID',
        ]);
        $this->travelTo(Carbon::parse('2026-10-26 00:00:00', 'Asia/Jakarta'));

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertDatabaseHas('leases', [
            'id' => $lease->id,
            'status' => 'complete',
            'end_date' => '2026-10-26',
        ]);
        $this->assertDatabaseHas('units', [
            'id' => $unit->id,
            'status' => 'available',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $paidInvoice->id,
            'status' => 'COMPLETE',
        ]);
    }

    private function createUnit(User $landlord): Unit
    {
        $property = Property::create([
            'landlord_id' => $landlord->id,
            'name' => 'Property Example',
            'address' => 'Example address',
            'type' => 'kost',
        ]);

        return Unit::create([
            'property_id' => $property->id,
            'unit_number' => '101',
            'type' => 'Standard',
            'monthly_price' => 1000000,
            'status' => 'available',
        ]);
    }

    private function createUser(string $email, string $role = 'tenant'): User
    {
        return User::create([
            'name' => ucfirst($role).' Example',
            'email' => $email,
            'password' => 'password',
            'role' => $role,
        ]);
    }
}
