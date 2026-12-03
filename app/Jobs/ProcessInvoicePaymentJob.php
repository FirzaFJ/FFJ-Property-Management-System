<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\MidtransService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessInvoicePaymentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Invoice $invoice) {}

    public function handle(MidtransService $midtransService): void
    {
        try {
            $paymentData = $midtransService->createSnapToken($this->invoice);

            $this->invoice->update([
                'snap_token' => $paymentData['snap_token'],
                'payment_url' => $paymentData['payment_url'],
            ]);

            // Di sini kamu bisa trigger Mailable atau WhatsApp API Event
            // Mail::to($this->invoice->lease->tenant)->send(new InvoiceCreatedMail($this->invoice));

        } catch (\Exception $e) {
            Log::error("Failed to generate Snap Token for Invoice #{$this->invoice->id}: " . $e->getMessage());
        }
    }
}
