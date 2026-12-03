<?php

namespace App\Services;

use App\Models\Invoice;
use Exception;
use Midtrans\Config;
use Midtrans\Snap;
use Midtrans\Transaction;
use RuntimeException;

class MidtransService
{
    public function createSnapToken(Invoice $invoice): array
    {
        $landlord = $this->configureForInvoice($invoice);
        $isProduction = $landlord->midtransIsProduction();
        $invoice->loadMissing(['lease.unit', 'lease.tenant']);

        // Susun Payload Midtrans
        $params = [
            'transaction_details' => [
                'order_id' => $invoice->invoice_number,
                'gross_amount' => (int) round($invoice->amount + $invoice->penalty_amount),
            ],
            'customer_details' => [
                'first_name' => $invoice->lease->tenant->name ?? 'Penyewa',
                'email' => $invoice->lease->tenant->email ?? 'penyewa@example.com',
                'phone' => $invoice->lease->tenant->phone_number ?? '08123456789',
            ],
            'item_details' => [
                [
                    'id' => 'RENT-'.$invoice->lease->unit_id,
                    'price' => (int) round($invoice->amount + $invoice->penalty_amount),
                    'quantity' => 1,
                    'name' => 'Sewa Unit '.($invoice->lease->unit->unit_number ?? 'Kamar'),
                ],
            ],
        ];

        try {
            $snapToken = Snap::getSnapToken($params);

            return [
                'snap_token' => $snapToken,
                'payment_url' => 'https://app.'.($isProduction ? '' : 'sandbox.').'midtrans.com/snap/v2/vtweb/'.$snapToken,
            ];
        } catch (Exception $e) {
            throw new Exception('Midtrans Error: '.$e->getMessage());
        }
    }

    public function getTransactionStatus(Invoice $invoice): object
    {
        $this->configureForInvoice($invoice);

        return Transaction::status($invoice->invoice_number);
    }

    private function configureForInvoice(Invoice $invoice): object
    {
        $invoice->loadMissing('lease.unit.property.landlord');
        $landlord = $invoice->lease?->unit?->property?->landlord;
        $serverKey = $landlord?->midtransServerKey();

        if (! $landlord || ! $serverKey) {
            throw new RuntimeException('Kunci Server Midtrans belum dikonfigurasi.');
        }

        Config::$serverKey = $serverKey;
        Config::$isProduction = $landlord->midtransIsProduction();
        Config::$isSanitized = true;
        Config::$is3ds = true;
        Config::$overrideNotifUrl = config('services.midtrans.notification_url') ?: null;

        return $landlord;
    }
}
