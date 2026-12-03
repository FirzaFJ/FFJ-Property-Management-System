<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\MidtransPaymentStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Notification;

class MidtransNotificationController extends Controller
{
    public function handle(Request $request, MidtransPaymentStatusService $statusService)
    {
        try {
            $invoice = Invoice::with('lease.unit.property.landlord')
                ->where('invoice_number', $request->input('order_id'))
                ->first();

            if (! $invoice) {
                return response()->json(['message' => 'Invoice tidak ditemukan'], 404);
            }

            $landlord = $invoice->lease?->unit?->property?->landlord;
            $serverKey = $landlord?->midtransServerKey();
            if (! $serverKey) {
                return response()->json(['message' => 'Kunci Server Midtrans belum dikonfigurasi.'], 503);
            }

            Config::$serverKey = $serverKey;
            Config::$isProduction = $landlord->midtransIsProduction();
            Config::$isSanitized = true;

            $notif = new Notification;
            $status = $statusService->synchronize($invoice, $notif->getResponse());

            return response()->json([
                'success' => true,
                'message' => 'Notifikasi berhasil diproses',
                'invoice_status' => $status,
            ]);
        } catch (\Exception $e) {
            Log::error('Gagal memproses notifikasi Midtrans.', [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Notifikasi pembayaran gagal diproses.',
            ], 500);
        }
    }
}
