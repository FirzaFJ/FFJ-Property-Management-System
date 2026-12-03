<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\User;
use App\Services\MidtransPaymentStatusService;
use App\Services\MidtransService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Invoice::with(['lease.unit.property', 'lease.tenant', 'payments']);

        // Filter berdasarkan Role User
        if ($user->role === 'tenant') {
            $query->whereHas('lease', function ($q) use ($user) {
                $q->where('tenant_id', $user->id);
            });
        } elseif ($user->role === 'landlord') {
            $query->whereHas('lease.unit.property', function ($q) use ($user) {
                $q->where('landlord_id', $user->id);
            });
        }

        // 1. Dukungan Filter Multi-Select (Array dari Frontend)
        if ($request->has('statuses') && is_array($request->statuses)) {
            $query->whereIn('status', $request->statuses);
        }
        // 2. Dukungan Filter Single (String tunggal jika tidak mengirim array)
        elseif ($request->has('status') && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        $invoices = $query->orderBy('created_at', 'desc')->get();

        return response()->json([
            'success' => true,
            'data' => $invoices,
        ]);
    }

    public function getSnapToken(Request $request, Invoice $invoice, MidtransService $midtransService)
    {
        $this->ensureInvoiceAccess($invoice, $request->user());

        abort_unless($invoice->status === 'UNPAID', 422, 'Tagihan ini tidak berstatus belum dibayar.');
        $invoice->loadMissing('lease.unit.property.landlord');
        $landlord = $invoice->lease?->unit?->property?->landlord;
        $clientKey = $landlord?->midtransClientKey();

        abort_unless($clientKey, 422, 'Client Key Midtrans belum dikonfigurasi oleh pengelola.');
        $isProduction = $landlord->midtransIsProduction();

        try {
            // 1. Jika invoice sudah punya token valid & status UNPAID, kembalikan token tersebut
            if ($invoice->snap_token && $invoice->status === 'UNPAID') {
                return response()->json([
                    'success' => true,
                    'snap_token' => $invoice->snap_token,
                    'payment_url' => $invoice->payment_url,
                    'client_key' => $clientKey,
                    'is_production' => $isProduction,
                ]);
            }

            // 2. Generate snap token baru
            $paymentData = $midtransService->createSnapToken($invoice);

            // 3. Simpan token ke database
            $invoice->update([
                'snap_token' => $paymentData['snap_token'],
                'payment_url' => $paymentData['payment_url'],
            ]);

            return response()->json([
                'success' => true,
                'snap_token' => $paymentData['snap_token'],
                'payment_url' => $paymentData['payment_url'],
                'client_key' => $clientKey,
                'is_production' => $isProduction,
            ]);
        } catch (Exception $e) {
            Log::error('Gagal membuat token pembayaran Midtrans.', [
                'invoice_id' => $invoice->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyiapkan pembayaran. Silakan coba lagi atau hubungi pengelola.',
            ], 500);
        }
    }

    public function syncPaymentStatus(
        Request $request,
        Invoice $invoice,
        MidtransService $midtransService,
        MidtransPaymentStatusService $statusService
    ) {
        $this->ensureInvoiceAccess($invoice, $request->user());

        if ($invoice->status === 'PAID') {
            return response()->json([
                'success' => true,
                'invoice_status' => 'PAID',
            ]);
        }

        try {
            $transaction = $midtransService->getTransactionStatus($invoice);
            $status = $statusService->synchronize($invoice, $transaction);

            return response()->json([
                'success' => true,
                'invoice_status' => $status,
                'transaction_status' => $transaction->transaction_status ?? null,
            ]);
        } catch (Exception $e) {
            Log::warning('Gagal menyinkronkan status pembayaran Midtrans.', [
                'invoice_id' => $invoice->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Status pembayaran belum dapat diverifikasi. Silakan coba lagi beberapa saat.',
            ], 502);
        }
    }

    public function markAsPaid(Request $request, int $id)
    {
        $payment = DB::transaction(function () use ($request, $id) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($id);
            $this->ensureInvoiceAccess($invoice, $request->user());

            abort_unless(
                in_array($invoice->status, ['UNPAID', 'EXPIRED'], true),
                422,
                'Tagihan ini tidak dapat dicatat sebagai pembayaran.'
            );

            $grossAmount = round((float) $invoice->amount + (float) $invoice->penalty_amount, 2);
            $paymentAttributes = [
                'recorded_by' => $request->user()->id,
                'payment_type' => 'cash',
                'gross_amount' => $grossAmount,
                'paid_at' => now(),
                'status' => 'settlement',
            ];
            $payment = Payment::query()
                ->where('invoice_id', $invoice->id)
                ->where('transaction_id', 'like', 'MANUAL-CASH-'.$invoice->id.'-%')
                ->where('status', 'reversed')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($payment) {
                $rawResponse = json_decode($payment->raw_response ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $reversalHistory = $rawResponse['reversal_history'] ?? [];

                if (isset($rawResponse['reversed_at'])) {
                    $reversalHistory[] = [
                        'reversed_at' => $rawResponse['reversed_at'],
                        'reversed_by' => $rawResponse['reversed_by'] ?? null,
                    ];
                }

                unset($rawResponse['reversed_at'], $rawResponse['reversed_by']);
                $rawResponse['source'] = 'manual';
                $rawResponse['payment_method'] = 'cash';
                $rawResponse['recorded_by'] = $request->user()->id;
                $rawResponse['reversal_history'] = $reversalHistory;
                $rawResponse['reinstated_at'] = now()->toIso8601String();
                $paymentAttributes['raw_response'] = json_encode($rawResponse, JSON_THROW_ON_ERROR);
                $payment->update($paymentAttributes);
            } else {
                $payment = Payment::create([
                    'invoice_id' => $invoice->id,
                    'transaction_id' => 'MANUAL-CASH-'.$invoice->id.'-'.Str::uuid(),
                    ...$paymentAttributes,
                    'raw_response' => json_encode([
                        'source' => 'manual',
                        'payment_method' => 'cash',
                        'recorded_by' => $request->user()->id,
                        'reversal_history' => [],
                    ], JSON_THROW_ON_ERROR),
                ]);
            }

            $invoice->update(['status' => 'PAID']);

            return $payment;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Pembayaran tunai berhasil dicatat dan tagihan ditandai lunas.',
            'data' => $payment,
        ]);
    }

    public function unpay(Request $request, int $id)
    {
        $invoice = DB::transaction(function () use ($request, $id) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($id);
            $this->ensureInvoiceAccess($invoice, $request->user());

            $invoice->update(['status' => 'UNPAID']);

            if ($invoice->lease_id) {
                $lease = Lease::find($invoice->lease_id);
                if ($lease && in_array(strtolower($lease->status), ['complete', 'completed'])) {
                    $lease->update(['status' => 'active']);
                }
            }

            Payment::query()
                ->where('invoice_id', $invoice->id)
                ->where('transaction_id', 'like', 'MANUAL-CASH-'.$invoice->id.'-%')
                ->where('status', 'settlement')
                ->get()
                ->each(function (Payment $payment) use ($request) {
                    $rawResponse = json_decode($payment->raw_response ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                    $rawResponse['reversal_history'] ??= [];
                    $rawResponse['reversal_history'][] = [
                        'reversed_at' => now()->toIso8601String(),
                        'reversed_by' => $request->user()->id,
                    ];

                    $payment->update([
                        'status' => 'reversed',
                        'paid_at' => null,
                        'raw_response' => json_encode($rawResponse, JSON_THROW_ON_ERROR),
                    ]);
                });

            return $invoice->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Status tagihan berhasil dikonfirmasi kembali menjadi BELUM DIBAYAR.',
            'data' => $invoice,
        ]);
    }

    public function renew(Request $request, $id)
    {
        $request->validate([
            'new_end_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
        ]);

        $newInvoice = DB::transaction(function () use ($request, $id) {
            $oldInvoice = Invoice::with('lease.unit')->findOrFail($id);
            $this->ensureInvoiceAccess($oldInvoice, $request->user());
            $oldLease = $oldInvoice->lease;

            $newStartDate = Carbon::parse($oldLease->end_date)->addDay();
            $newEndDate = Carbon::parse($request->new_end_date);
            if ($newEndDate->lt($newStartDate)) {
                throw ValidationException::withMessages([
                    'new_end_date' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai periode baru.',
                ]);
            }
            $billingDate = $newStartDate->copy()->addDays(
                intdiv((int) $newStartDate->diffInDays($newEndDate), 2)
            );

            $oldInvoice->update([
                'status' => 'COMPLETE',
            ]);

            $oldLease->update([
                'status' => 'complete',
            ]);

            $newLease = Lease::create([
                'unit_id' => $oldLease->unit_id,
                'tenant_id' => $oldLease->tenant_id,
                'start_date' => $newStartDate->toDateString(),
                'end_date' => $newEndDate->toDateString(),
                'billing_day' => $billingDate->day,
                'status' => 'active',
            ]);

            return Invoice::create([
                'lease_id' => $newLease->id,
                'invoice_number' => 'INV-'.date('Ym').'-'.rand(10000, 99999),
                'amount' => $request->amount,
                'penalty_amount' => 0,
                'due_date' => $billingDate->toDateString(),
                'status' => 'UNPAID',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Kontrak baru berhasil dibuat dan tagihan periode berikutnya telah diterbitkan!',
            'data' => $newInvoice,
        ]);
    }

    public function checkOut(Request $request, int $id)
    {
        $validated = $request->validate([
            'checkout_date' => ['sometimes', 'date'],
        ]);
        $checkoutDate = $validated['checkout_date'] ?? now()->toDateString();
        $today = now()->toDateString();

        $message = DB::transaction(function () use ($request, $id, $checkoutDate, $today) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($id);
            $this->ensureInvoiceAccess($invoice, $request->user());
            $lease = Lease::query()->lockForUpdate()->find($invoice->lease_id);

            abort_if(! $lease, 404, 'Kontrak terkait tagihan tidak ditemukan.');
            abort_unless($lease->status === 'active', 422, 'Kontrak sewa ini tidak lagi aktif.');

            if ($invoice->status === 'EXPIRED') {
                abort_unless(
                    $checkoutDate <= $today,
                    422,
                    'Tagihan EXPIRED hanya dapat diproses untuk check-out hari ini atau tanggal yang sudah lewat.'
                );

                $lease->update(['status' => 'expired']);
                $lease->unit()->update(['status' => 'available']);

                return 'Sewa berakhir karena tagihan EXPIRED. Unit tersedia kembali dan riwayat tagihan tetap tersimpan.';
            }

            if ($checkoutDate <= $today) {
                $lease->update([
                    'status' => 'complete',
                    'end_date' => $checkoutDate,
                    'checkout_date' => $checkoutDate,
                ]);
                $lease->unit()->update(['status' => 'available']);
                $lease->invoices()
                    ->where('status', 'PAID')
                    ->update(['status' => 'COMPLETE']);

                return 'Sewa diakhiri. Unit tersedia kembali dan tagihan belum dibayar tetap tersimpan.';
            }

            $lease->update(['checkout_date' => $checkoutDate]);

            return 'Jadwal check-out berhasil disimpan. Status unit & kontrak akan otomatis berubah pada tanggal '.$checkoutDate.'.';
        });

        return response()->json([
            'success' => true,
            'message' => $message,
        ]);
    }

    public function show(Request $request, $id)
    {
        $invoice = Invoice::with(['lease.unit.property', 'lease.tenant'])->findOrFail($id);
        $this->ensureInvoiceAccess($invoice, $request->user());

        return response()->json([
            'status' => 'success',
            'data' => $invoice,
        ]);
    }

    public function downloadPdf(Request $request, $id)
    {
        $invoice = Invoice::with(['lease.unit.property', 'lease.tenant'])->findOrFail($id);
        $this->ensureInvoiceAccess($invoice, $request->user());
        $pdf = Pdf::loadView('pdf.invoice', compact('invoice'));

        return $pdf->download('kwitansi-'.$invoice->invoice_number.'.pdf');
    }

    private function ensureInvoiceAccess(Invoice $invoice, User $user): void
    {
        $belongsToUser = match ($user->role) {
            'tenant' => $invoice->lease()
                ->where('tenant_id', $user->id)
                ->exists(),
            'landlord' => $invoice->lease()
                ->whereHas('unit.property', fn ($query) => $query->where('landlord_id', $user->id))
                ->exists(),
            default => false,
        };

        abort_unless($belongsToUser, 404);
    }
}
