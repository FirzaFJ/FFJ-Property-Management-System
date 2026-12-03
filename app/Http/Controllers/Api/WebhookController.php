<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\MidtransPaymentStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function handleMidtransNotification(Request $request, MidtransPaymentStatusService $statusService)
    {
        $payload = $request->validate([
            'order_id' => ['required', 'string'],
            'status_code' => ['required', 'string'],
            'gross_amount' => ['required', 'numeric'],
            'signature_key' => ['required', 'string'],
            'transaction_status' => ['required', 'string'],
            'fraud_status' => ['nullable', 'string'],
            'transaction_id' => ['required', 'string'],
            'payment_type' => ['nullable', 'string'],
        ]);

        $invoice = Invoice::with('lease.unit.property.landlord')
            ->where('invoice_number', $payload['order_id'])
            ->first();
        if (! $invoice) {
            return response()->json(['message' => 'Invoice not found'], 404);
        }

        $serverKey = $invoice->lease?->unit?->property?->landlord?->midtransServerKey();
        if (! $serverKey) {
            return response()->json(['message' => 'Midtrans server key is not configured'], 503);
        }

        $signatureKey = hash('sha512', $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey);
        if (! hash_equals($signatureKey, $payload['signature_key'])) {
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        try {
            $status = $statusService->synchronize($invoice, $payload);
        } catch (\Throwable $exception) {
            Log::error('Gagal memproses notifikasi pembayaran Midtrans.', [
                'invoice_id' => $invoice->id,
                'exception' => $exception,
            ]);

            return response()->json(['message' => 'Webhook could not be processed'], 500);
        }

        return response()->json([
            'message' => 'Webhook processed successfully',
            'invoice_status' => $status,
        ]);
    }
}
