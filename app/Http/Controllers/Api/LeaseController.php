<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LeaseController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'exists:units,id'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'phone_number' => ['required', 'string'],
            'identity_card_number' => ['nullable', 'string'],
            'emergency_contact' => ['nullable', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $lease = DB::transaction(function () use ($validated) {
            $tenant = User::query()
                ->where('email', $validated['email'])
                ->lockForUpdate()
                ->first();

            if ($tenant && $tenant->role !== 'tenant') {
                throw ValidationException::withMessages([
                    'email' => 'Email ini bukan akun penyewa.',
                ]);
            }

            if (! $tenant) {
                $tenant = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone_number' => $validated['phone_number'],
                    'identity_card_number' => $validated['identity_card_number'] ?? null,
                    'emergency_contact' => $validated['emergency_contact'] ?? null,
                    'role' => 'tenant',
                    'password' => Hash::make('123'),
                ]);
            } else {
                $tenant = User::query()->lockForUpdate()->findOrFail($tenant->id);
            }

            if (Lease::query()->where('tenant_id', $tenant->id)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Penyewa ini masih memiliki sewa aktif. Selesaikan sewa saat ini sebelum membuat sewa baru.',
                ]);
            }

            $unit = Unit::query()->lockForUpdate()->findOrFail($validated['unit_id']);
            if ($unit->status !== 'available') {
                throw ValidationException::withMessages([
                    'unit_id' => 'Unit ini tidak tersedia untuk disewakan.',
                ]);
            }

            if ($tenant->exists) {
                $tenant->update([
                    'phone_number' => $validated['phone_number'],
                    'identity_card_number' => $validated['identity_card_number'] ?? $tenant->identity_card_number,
                    'emergency_contact' => $validated['emergency_contact'] ?? $tenant->emergency_contact,
                ]);
            }

            $startDate = Carbon::parse($validated['start_date']);
            $endDate = Carbon::parse($validated['end_date']);
            $totalDays = (int) $startDate->diffInDays($endDate);
            $billingDate = $startDate->copy()->addDays(intdiv($totalDays, 2));
            $months = floor($totalDays / 30);
            $remainingDays = $totalDays % 30;
            $monthlyPrice = $unit->monthly_price;
            $dailyPrice = $monthlyPrice / 30;
            $totalAmount = ($months * $monthlyPrice) + ($remainingDays * $dailyPrice);

            if ($totalAmount <= 0) {
                $totalAmount = $monthlyPrice;
            }

            $lease = Lease::create([
                'unit_id' => $unit->id,
                'tenant_id' => $tenant->id,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'billing_day' => $billingDate->day,
                'status' => 'active',
            ]);

            Invoice::create([
                'lease_id' => $lease->id,
                'invoice_number' => 'INV-'.date('Ym').'-'.str_pad((string) rand(1, 99999), 5, '0', STR_PAD_LEFT),
                'amount' => round($totalAmount),
                'due_date' => $billingDate->toDateString(),
                'status' => 'UNPAID',
            ]);

            $unit->update(['status' => 'occupied']);

            return $lease;
        });

        return response()->json([
            'message' => 'Unit berhasil disewakan dan invoice dibuat!',
            'data' => $lease,
        ], 201);
    }

    public function terminateByUnit($unitId)
    {
        $unit = Unit::findOrFail($unitId);

        // Cari kontrak sewa yang sedang aktif pada unit ini
        $lease = Lease::where('unit_id', $unitId)
            ->where('status', 'active')
            ->first();

        if ($lease) {
            // Ubah status lease menjadi terminated
            $lease->update(['status' => 'terminated']);

            // Hapus invoice yang masih belum dibayar (UNPAID) atau semua invoice terkait kontrak ini
            Invoice::where('lease_id', $lease->id)
                ->where('status', 'UNPAID')
                ->delete();
        }

        // Kembalikan status unit kamar menjadi 'available' (tersedia)
        $unit->update(['status' => 'available']);

        return response()->json([
            'status' => 'success',
            'message' => 'Sewa berhasil dibatalkan, unit kembali tersedia, dan tagihan terkait telah dihapus.',
        ]);
    }
}
