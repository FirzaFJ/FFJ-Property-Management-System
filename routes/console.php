<?php

use App\Models\Invoice;
use App\Models\Lease;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Invoice yang melewati jatuh tempo ditandai expired tanpa mengakhiri masa sewa.
Schedule::call(function () {
    Invoice::query()
        ->where('status', 'UNPAID')
        ->where('due_date', '<', Carbon::today()->toDateString())
        ->update(['status' => 'EXPIRED']);
})->everyMinute();

// Akhiri sewa sehari setelah end_date bila belum ada jadwal check-out.
Schedule::call(function () {
    $today = Carbon::today()->toDateString();

    Lease::query()
        ->where('status', 'active')
        ->where('end_date', '<', $today)
        ->whereNull('checkout_date')
        ->chunkById(100, function ($leases) use ($today) {
            foreach ($leases as $lease) {
                DB::transaction(function () use ($lease, $today) {
                    $lockedLease = Lease::query()->lockForUpdate()->find($lease->id);

                    if (
                        ! $lockedLease
                        || $lockedLease->status !== 'active'
                        || $lockedLease->checkout_date !== null
                        || $lockedLease->end_date >= $today
                    ) {
                        return;
                    }

                    $lockedLease->update(['status' => 'complete']);
                    $lockedLease->unit()->update(['status' => 'available']);
                    $lockedLease->invoices()
                        ->where('status', 'PAID')
                        ->update(['status' => 'COMPLETE']);
                });
            }
        });
})->everyMinute();

// Proses check-out yang sudah dijadwalkan.
Schedule::call(function () {
    $today = Carbon::today()->toDateString();

    Lease::query()
        ->where('status', 'active')
        ->whereNotNull('checkout_date')
        ->where('checkout_date', '<=', $today)
        ->whereDoesntHave('invoices', function ($query) {
            $query->whereIn('status', ['UNPAID', 'EXPIRED']);
        })
        ->chunkById(100, function ($leases) use ($today) {
            foreach ($leases as $lease) {
                DB::transaction(function () use ($lease, $today) {
                    $lockedLease = Lease::query()->lockForUpdate()->find($lease->id);

                    if (
                        ! $lockedLease
                        || $lockedLease->status !== 'active'
                        || $lockedLease->checkout_date === null
                        || $lockedLease->checkout_date > $today
                    ) {
                        return;
                    }

                    if ($lockedLease->invoices()->whereIn('status', ['UNPAID', 'EXPIRED'])->exists()) {
                        return;
                    }

                    $lockedLease->update([
                        'status' => 'complete',
                        'end_date' => $lockedLease->checkout_date,
                    ]);
                    $lockedLease->unit()->update(['status' => 'available']);
                    $lockedLease->invoices()
                        ->where('status', 'PAID')
                        ->update(['status' => 'COMPLETE']);
                });
            }
        });
})->everyMinute();
