<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Lease;
use App\Models\Invoice;
use App\Jobs\ProcessInvoicePaymentJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GenerateRecurringInvoices extends Command
{
    protected $signature = 'billing:generate-recurring';
    protected $description = 'Generate monthly invoices for active leases 5 days before due date';

    public function handle()
    {
        $today = Carbon::today();
        $targetDueDate = $today->copy()->addDays(5);

        Lease::where('status', 'active')
            ->whereRaw(
                'CASE WHEN billing_day > ? THEN ? ELSE billing_day END = ?',
                [$targetDueDate->daysInMonth, $targetDueDate->daysInMonth, $targetDueDate->day]
            )
            ->chunkById(100, function ($activeLeases) use ($targetDueDate) {
                foreach ($activeLeases as $lease) {
                    $exists = Invoice::where('lease_id', $lease->id)
                        ->whereBetween('due_date', [
                            $targetDueDate->copy()->startOfMonth(),
                            $targetDueDate->copy()->endOfMonth()
                        ])->exists();

                    if (!$exists) {
                        DB::transaction(function () use ($lease, $targetDueDate) {
                            $invoice = Invoice::create([
                                'lease_id'       => $lease->id,
                                'invoice_number' => 'INV/' . $targetDueDate->format('Ym') . '/' . sprintf('%05d', $lease->id),
                                'amount'         => $lease->unit->monthly_price,
                                'due_date'       => $targetDueDate->format('Y-m-d'),
                                'status'         => 'UNPAID',
                            ]);

                            ProcessInvoicePaymentJob::dispatch($invoice);
                        });
                    }
                }
            });

        $this->info('Recurring invoices processed successfully.');
    }
}
