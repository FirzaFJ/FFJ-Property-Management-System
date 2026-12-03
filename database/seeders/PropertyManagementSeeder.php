<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Property;
use App\Models\Unit;
use App\Models\Lease;
use App\Models\Invoice;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class PropertyManagementSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Buat Users (Landlord & Tenant)
        $landlord1 = User::updateOrCreate(
            ['email' => 'budi@kost.com'],
            [
                'name' => 'Budi Pemilik Kost',
                'identity_card_number' => '1234567890123456', // Contoh NIK
                'emergency_contact' => '081234567890',
                'password' => Hash::make('123'),
                'role' => 'landlord',
                'phone_number' => '081234567890'
            ]
        );

        $landlord2 = User::updateOrCreate(
            ['email' => 'siti@apartment.com'],
            [
                'name' => 'Siti Pemilik Apartemen',
                'identity_card_number' => '6543210987654321', // Contoh NIK
                'emergency_contact' => '081298765432',
                'password' => Hash::make('123'),
                'role' => 'landlord',
                'phone_number' => '081298765432'
            ]
        );

        $tenant1 = User::updateOrCreate(
            ['email' => 'joko@gmail.com'],
            [
                'name' => 'Joko Penyewa',
                'identity_card_number' => '1111111111111111', // Contoh NIK
                'emergency_contact' => '089876543210',
                'password' => Hash::make('123'),
                'role' => 'tenant',
                'phone_number' => '089876543210'
            ]
        );

        $tenant2 = User::updateOrCreate(
            ['email' => 'ani@gmail.com'],
            [
                'name' => 'Ani Penyewa',
                'identity_card_number' => '2222222222222222', // Contoh NIK
                'emergency_contact' => '089811223344',
                'password' => Hash::make('123'),
                'role' => 'tenant',
                'phone_number' => '089811223344'
            ]
        );

        // 2. Buat Properties
        $propertyKost = Property::updateOrCreate(
            ['name' => 'Kost Melati Indah'],
            [
                'landlord_id' => $landlord1->id,
                'address' => 'Jl. Mawar No. 10, Jakarta Selatan',
                'type' => 'kost'
            ]
        );

        $propertyApt = Property::updateOrCreate(
            ['name' => 'Grand Esia Apartment'],
            [
                'landlord_id' => $landlord2->id,
                'address' => 'Jl. Sudirman Kav. 52, Jakarta Pusat',
                'type' => 'apartment'
            ]
        );

        // 3. Buat Units untuk Kost Melati Indah
        $unit101 = Unit::updateOrCreate(
            ['property_id' => $propertyKost->id, 'unit_number' => '101'],
            ['type' => 'Deluxe', 'monthly_price' => 1500000, 'status' => 'available']
        );

        $unit102 = Unit::updateOrCreate(
            ['property_id' => $propertyKost->id, 'unit_number' => '102'],
            ['type' => 'Standard', 'monthly_price' => 1000000, 'status' => 'occupied']
        );

        $unit103 = Unit::updateOrCreate(
            ['property_id' => $propertyKost->id, 'unit_number' => '103'],
            ['type' => 'Standard', 'monthly_price' => 1000000, 'status' => 'maintenance']
        );

        // 4. Buat Units untuk Grand Esia Apartment
        $unitAptA = Unit::updateOrCreate(
            ['property_id' => $propertyApt->id, 'unit_number' => 'Tower A - 12A'],
            ['type' => '2BR Luxury', 'monthly_price' => 5500000, 'status' => 'occupied']
        );

        $unitAptB = Unit::updateOrCreate(
            ['property_id' => $propertyApt->id, 'unit_number' => 'Tower B - 05C'],
            ['type' => 'Studio', 'monthly_price' => 3200000, 'status' => 'available']
        );

        // 5. Buat Leases (Kontrak Aktif)
        $lease1 = Lease::updateOrCreate(
            ['unit_id' => $unit102->id, 'tenant_id' => $tenant1->id],
            [
                'start_date' => Carbon::now()->startOfMonth(),
                'end_date' => Carbon::now()->addYear(),
                'billing_day' => 5,
                'status' => 'active'
            ]
        );

        $lease2 = Lease::updateOrCreate(
            ['unit_id' => $unitAptA->id, 'tenant_id' => $tenant2->id],
            [
                'start_date' => Carbon::now()->startOfMonth(),
                'end_date' => Carbon::now()->addYear(),
                'billing_day' => 10,
                'status' => 'active'
            ]
        );

        // 6. Buat Invoices (Tagihan dengan format order_id valid untuk Midtrans)
        Invoice::updateOrCreate(
            ['invoice_number' => 'INV-202610-00001'],
            [
                'lease_id' => $lease1->id,
                'amount' => 1000000,
                'penalty_amount' => 0,
                'due_date' => Carbon::now()->addDays(5),
                'status' => 'UNPAID',
                'snap_token' => null,
                'payment_url' => null
            ]
        );

        Invoice::updateOrCreate(
            ['invoice_number' => 'INV-202610-00002'],
            [
                'lease_id' => $lease2->id,
                'amount' => 5500000,
                'penalty_amount' => 0,
                'due_date' => Carbon::now()->addDays(10),
                'status' => 'UNPAID',
                'snap_token' => null,
                'payment_url' => null
            ]
        );
    }
}
