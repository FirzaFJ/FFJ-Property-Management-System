<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MaintenanceController extends Controller
{
    public function index(Request $request)
    {
        $landlordId = Auth::id();
        $statuses = $request->input('statuses', ['Open', 'In Progress', 'Resolved']);

        $requests = MaintenanceRequest::whereIn('status', $statuses)
            ->whereHas('unit.property', function ($q) use ($landlordId) {
                $q->where('landlord_id', $landlordId);
            })
            ->with(['unit.property', 'tenant'])
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $requests,
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:Open,In Progress,Resolved',
        ]);

        $maintenance = MaintenanceRequest::findOrFail($id);
        $maintenance->update([
            'status' => $request->status,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Status perbaikan berhasil diperbarui.',
        ]);
    }

    public function destroy($id)
    {
        $maintenance = MaintenanceRequest::findOrFail($id);

        if ($maintenance->image_path && Storage::disk('public')->exists($maintenance->image_path)) {
            Storage::disk('public')->delete($maintenance->image_path);
        }

        $maintenance->delete();

        return response()->json([
            'success' => true,
            'message' => 'Laporan perbaikan berhasil dihapus.',
        ]);
    }
}
