<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FinancialReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $query = $this->paymentsQuery($request->user(), $filters);
        $driver = DB::connection()->getDriverName();
        $monthExpression = match ($driver) {
            'sqlite' => "strftime('%Y-%m', payments.paid_at)",
            'pgsql' => "to_char(payments.paid_at, 'YYYY-MM')",
            default => "DATE_FORMAT(payments.paid_at, '%Y-%m')",
        };

        $monthlyTotals = (clone $query)
            ->selectRaw("$monthExpression as month, SUM(payments.gross_amount) as total, COUNT(payments.id) as transaction_count")
            ->groupByRaw($monthExpression)
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $monthly = [];
        $month = Carbon::parse($filters['start_date'])->startOfMonth();
        $endMonth = Carbon::parse($filters['end_date'])->startOfMonth();
        while ($month->lte($endMonth)) {
            $monthKey = $month->format('Y-m');
            $aggregate = $monthlyTotals->get($monthKey);
            $monthly[] = [
                'month' => $monthKey,
                'total' => (float) ($aggregate->total ?? 0),
                'transaction_count' => (int) ($aggregate->transaction_count ?? 0),
            ];
            $month->addMonth();
        }

        $summary = (clone $query)
            ->selectRaw('COALESCE(SUM(payments.gross_amount), 0) as total')
            ->selectRaw('COUNT(payments.id) as transaction_count')
            ->first();

        $payments = (clone $query)
            ->select([
                'payments.id',
                'payments.invoice_id',
                'payments.transaction_id',
                'payments.payment_type',
                'payments.gross_amount',
                'payments.paid_at',
                'payments.status',
                'invoices.invoice_number',
                'tenants.name as tenant_name',
                'properties.name as property_name',
                'units.unit_number',
            ])
            ->orderByDesc('payments.paid_at')
            ->orderByDesc('payments.id')
            ->paginate(20);

        $properties = $request->user()
            ->properties()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => [
                    'total' => (float) $summary->total,
                    'transaction_count' => (int) $summary->transaction_count,
                    'average' => $summary->transaction_count > 0
                        ? (float) $summary->total / (int) $summary->transaction_count
                        : 0,
                ],
                'monthly' => $monthly,
                'payments' => $payments,
                'properties' => $properties,
            ],
        ]);
    }

    public function export(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $query = $this->paymentsQuery($request->user(), $filters);

        $summary = (clone $query)
            ->selectRaw('COALESCE(SUM(payments.gross_amount), 0) as total')
            ->selectRaw('COUNT(payments.id) as transaction_count')
            ->first();

        $payments = (clone $query)
            ->select([
                'payments.paid_at',
                'invoices.invoice_number',
                'tenants.name as tenant_name',
                'properties.name as property_name',
                'units.unit_number',
                'payments.payment_type',
                'payments.gross_amount',
                'payments.status',
            ])
            ->orderBy('payments.paid_at', 'desc')
            ->orderBy('payments.id', 'desc')
            ->get();

        $filename = 'laporan-pemasukan-' . $filters['start_date'] . '-sampai-' . $filters['end_date'] . '.xls';

        return response()->streamDownload(function () use ($payments, $filters, $summary): void {
            echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
            echo '<head><meta charset="UTF-8"></head>';
            echo '<body>';

            echo '<table cellspacing="0" cellpadding="0" style="font-family: Arial, sans-serif; font-size: 11pt; border-collapse: collapse;">';

            // Judul Laporan
            echo '<tr><td colspan="8" style="font-size: 16pt; font-weight: bold; color: #1e3a8a; padding-bottom: 10px;">LAPORAN KEUANGAN PEMASUKAN</td></tr>';
            echo '<tr><td colspan="2" style="font-weight: bold; color: #475569;">Periode Filter:</td><td colspan="6">' . $filters['start_date'] . ' s.d. ' . $filters['end_date'] . '</td></tr>';
            echo '<tr><td colspan="2" style="font-weight: bold; color: #475569;">Total Transaksi:</td><td colspan="6">' . $summary->transaction_count . ' transaksi</td></tr>';
            echo '<tr><td colspan="2" style="font-weight: bold; color: #475569;">Total Pemasukan:</td><td colspan="6" style="font-weight: bold; color: #047857;">Rp ' . number_format((float)$summary->total, 0, ',', '.') . '</td></tr>';
            echo '<tr><td colspan="8"></td></tr>';

            // Header Tabel
            echo '<tr>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Tanggal Pembayaran</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">No. Invoice</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Nama Penyewa</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Properti</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Unit</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Metode Pembayaran</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Nominal (IDR)</th>';
            echo '<th style="background-color: #2563eb; color: #ffffff; font-weight: bold; padding: 10px; border: 1px solid #1d4ed8; text-align: center;">Status</th>';
            echo '</tr>';

            // Data Baris Tabel
            $no = 0;
            foreach ($payments as $payment) {
                $no++;
                $bgColor = ($no % 2 == 0) ? '#f8fafc' : '#ffffff';
                $formattedDate = $payment->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('Y-m-d H:i') : '';
                $statusLabel = in_array($payment->status, ['settlement', 'capture']) ? 'Berhasil' : $payment->status;

                echo '<tr style="background-color: ' . $bgColor . ';">';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1; mso-number-format:\@;">' . $formattedDate . '</td>';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1; font-weight: bold; color: #2563eb; mso-number-format:\@;">' . htmlspecialchars($payment->invoice_number) . '</td>';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars($payment->tenant_name) . '</td>';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1;">' . htmlspecialchars($payment->property_name) . '</td>';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1; text-align: center;">' . htmlspecialchars($payment->unit_number) . '</td>';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1; text-transform: capitalize;">' . htmlspecialchars($payment->payment_type) . '</td>';
                // Format angka menggunakan mata uang Rupiah
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1; text-align: right; mso-number-format:&quot;Rp\\ #,##0&quot;;">' . (float)$payment->gross_amount . '</td>';
                echo '<td style="padding: 8px; border: 1px solid #cbd5e1; text-align: center; color: #047857; font-weight: bold;">' . $statusLabel . '</td>';
                echo '</tr>';
            }

            echo '</table>';
            echo '</body>';
            echo '</html>';
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }

    /**
     * @param  array{start_date: string, end_date: string, property_id?: int|null}  $filters
     */
    private function paymentsQuery(User $landlord, array $filters): Builder
    {
        return DB::table('payments')
            ->join('invoices', 'payments.invoice_id', '=', 'invoices.id')
            ->join('leases', 'invoices.lease_id', '=', 'leases.id')
            ->join('units', 'leases.unit_id', '=', 'units.id')
            ->join('properties', 'units.property_id', '=', 'properties.id')
            ->join('users as tenants', 'leases.tenant_id', '=', 'tenants.id')
            ->where('properties.landlord_id', $landlord->id)
            ->where(function (Builder $query): void {
                $query->where('payments.status', 'settlement')
                    ->orWhere(function (Builder $captureQuery): void {
                        $captureQuery->where('payments.status', 'capture')
                            ->whereJsonContains('payments.raw_response->fraud_status', 'accept');
                    });
            })
            ->whereNotNull('payments.paid_at')
            ->whereDate('payments.paid_at', '>=', $filters['start_date'])
            ->whereDate('payments.paid_at', '<=', $filters['end_date'])
            ->when(
                ! empty($filters['property_id']),
                fn (Builder $query) => $query->where('properties.id', $filters['property_id'])
            );
    }

    /**
     * @return array{start_date: string, end_date: string, property_id?: int|null}
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'property_id' => [
                'nullable',
                'integer',
                Rule::exists('properties', 'id')->where('landlord_id', $request->user()->id),
            ],
        ]);
    }

    private function safeCsvValue(?string $value): string
    {
        if ($value !== null && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value ?? '';
    }
}
