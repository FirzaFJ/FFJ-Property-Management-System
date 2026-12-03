<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    // Halaman Lanlord
    public function index()
    {
        // Ambil semua user yang memiliki role tenant
        $tenants = User::where('role', 'tenant')
            ->select('id', 'name', 'email', 'phone_number', 'identity_card_number', 'emergency_contact')
            ->with(['leases' => function ($query) {
                $query->where('status', 'active')
                    ->select('id', 'tenant_id', 'unit_id', 'status')
                    ->with('unit:id,property_id,unit_number', 'unit.property:id,name');
            }])
            ->latest()
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $tenants,
        ]);
    }

    public function tenantsActive()
    {
        $landlordId = Auth::id();

        // Definisikan status lease yang ingin ditampilkan
        $allowedStatuses = ['active', 'complete', 'expired'];

        $tenants = User::where('role', 'tenant')
            // 1. Ambil tenant yang memiliki lease dengan status active atau complete
            ->whereHas('leases', function ($query) use ($landlordId, $allowedStatuses) {
                $query->whereIn('status', $allowedStatuses)
                    ->whereHas('unit.property', function ($q) use ($landlordId) {
                        $q->where('landlord_id', $landlordId);
                    });
            })
            // 2. Load lease yang sesuai dengan status tersebut dan terikat pada properti landlord
            ->with(['leases' => function ($query) use ($landlordId, $allowedStatuses) {
                $query->whereIn('status', $allowedStatuses)
                    ->whereHas('unit.property', function ($q) use ($landlordId) {
                        $q->where('landlord_id', $landlordId);
                    })
                    ->with(['unit.property', 'invoices'])
                    ->orderBy('id', 'desc'); // Mengurutkan lease berdasarkan ID terbaru
            }])
            ->orderBy('id', 'desc') // Mengurutkan daftar tenant utama berdasarkan ID terbesar/terakhir di awal
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $tenants,
        ]);
    }
    // End Halaman Lanlord

    // Halaman Tenant
    public function dashboardData()
    {
        $tenantId = Auth::id();

        // Ambil data sewa / kontrak yang sedang aktif
        $activeLease = Lease::where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->with(['unit.property'])
            ->latest('id')
            ->first();

        $unpaidInvoices = Invoice::where('status', 'UNPAID')
            ->whereHas('lease', fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderBy('due_date')
            ->limit(5)
            ->get();

        $latestPayment = Payment::query()
            ->whereHas('invoice.lease', fn ($query) => $query->where('tenant_id', $tenantId))
            ->with('invoice:id,invoice_number,lease_id')
            ->select([
                'id',
                'invoice_id',
                'payment_type',
                'gross_amount',
                'paid_at',
                'status',
                'created_at',
            ])
            ->latest('id')
            ->first();

        // Ambil tiket perbaikan yang dikirim oleh tenant ini
        $maintenanceRequests = MaintenanceRequest::where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->limit(5)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'tenant' => Auth::user(),
                'active_lease' => $activeLease,
                'unpaid_invoices' => $unpaidInvoices,
                'latest_payment' => $latestPayment,
                'maintenance_requests' => $maintenanceRequests,
            ],
        ]);
    }

    public function tenantInvoices()
    {
        $tenantId = Auth::id();

        $invoices = Invoice::whereHas('lease', function ($query) use ($tenantId) {
            $query->where('tenant_id', $tenantId);
        })
            ->with(['lease.unit.property'])
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $invoices,
        ]);
    }

    public function tenantMaintenance()
    {
        $requests = MaintenanceRequest::where('tenant_id', Auth::id())
            ->with('unit.property')
            ->latest('id')
            ->paginate(20);
        $activeLeases = Lease::where('tenant_id', Auth::id())
            ->where('status', 'active')
            ->with('unit.property')
            ->latest('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'requests' => $requests,
                'active_leases' => $activeLeases,
            ],
        ]);
    }

    public function storeMaintenance(Request $request)
    {
        $tenant = $request->user();
        $validated = $request->validate([
            'unit_id' => [
                'required',
                Rule::exists('leases', 'unit_id')
                    ->where(fn ($query) => $query
                        ->where('tenant_id', $tenant->id)
                        ->where('status', 'active')),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        $maintenance = MaintenanceRequest::create([
            'unit_id' => $validated['unit_id'],
            'tenant_id' => $tenant->id,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'status' => 'Open',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Laporan perbaikan berhasil dikirim.',
            'data' => $maintenance,
        ], 201);
    }
}
