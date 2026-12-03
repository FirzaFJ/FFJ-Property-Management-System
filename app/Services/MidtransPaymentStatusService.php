<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class MidtransPaymentStatusService
{
    public function synchronize(Invoice $invoice, object|array $transaction): string
    {
        $data = (array) $transaction;

        if (($data['order_id'] ?? null) !== $invoice->invoice_number) {
            throw new UnexpectedValueException('Transaksi Midtrans tidak cocok dengan tagihan.');
        }

        $expectedAmount = (int) round((float) $invoice->amount + (float) $invoice->penalty_amount);
        if (isset($data['gross_amount']) && (int) round((float) $data['gross_amount']) !== $expectedAmount) {
            throw new UnexpectedValueException('Jumlah transaksi Midtrans tidak cocok dengan tagihan.');
        }

        $transactionId = $data['transaction_id'] ?? null;
        $transactionStatus = $data['transaction_status'] ?? null;
        if (! is_string($transactionId) || $transactionId === '' || ! is_string($transactionStatus)) {
            throw new UnexpectedValueException('Respons status transaksi Midtrans tidak lengkap.');
        }

        $mappedStatus = $this->mapInvoiceStatus(
            $transactionStatus,
            $data['fraud_status'] ?? null
        );

        return DB::transaction(function () use ($invoice, $data, $transactionId, $transactionStatus, $mappedStatus, $expectedAmount) {
            $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $nextStatus = $mappedStatus;

            if ($lockedInvoice->status === 'PAID' && in_array($mappedStatus, ['UNPAID', 'EXPIRED'], true)) {
                $nextStatus = 'PAID';
            }

            if ($nextStatus !== null && $lockedInvoice->status !== $nextStatus) {
                $lockedInvoice->update(['status' => $nextStatus]);
            }

            Payment::updateOrCreate(
                ['transaction_id' => $transactionId],
                [
                    'invoice_id' => $lockedInvoice->id,
                    'payment_type' => $data['payment_type'] ?? 'unknown',
                    'gross_amount' => $data['gross_amount'] ?? $expectedAmount,
                    'paid_at' => $nextStatus === 'PAID' ? now() : null,
                    'status' => $transactionStatus,
                    'raw_response' => json_encode($data, JSON_THROW_ON_ERROR),
                ]
            );

            return $lockedInvoice->fresh()->status;
        });
    }

    private function mapInvoiceStatus(string $transactionStatus, ?string $fraudStatus): ?string
    {
        return match ($transactionStatus) {
            'settlement' => 'PAID',
            'capture' => $fraudStatus === 'accept' ? 'PAID' : 'UNPAID',
            'pending', 'authorize' => 'UNPAID',
            'cancel', 'deny', 'expire' => 'EXPIRED',
            'refund', 'partial_refund', 'chargeback' => 'CANCELLED',
            default => null,
        };
    }
}
