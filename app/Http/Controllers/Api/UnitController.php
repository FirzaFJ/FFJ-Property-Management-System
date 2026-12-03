<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index(Property $property)
    {
        $units = $property->units()->with('activeLease.tenant')->get();

        return response()->json([
            'success' => true,
            'data' => $units
        ]);
    }

    public function store(Request $request, Property $property)
    {
        $validated = $request->validate([
            'unit_number' => 'required|string|max:50',
            'type' => 'required|string|max:50',
            'monthly_price' => 'required|numeric|min:0',
            'status' => 'sometimes|in:available,occupied,maintenance,pending_payment',
        ]);

        $unit = $property->units()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Unit kamar berhasil ditambahkan',
            'data' => $unit
        ], 201);
    }

    public function show(Property $property, Unit $unit)
    {
        $unit->load('activeLease.tenant', 'leases');

        return response()->json([
            'success' => true,
            'data' => $unit
        ]);
    }

    public function update(Request $request, Property $property, Unit $unit)
    {
        $validated = $request->validate([
            'unit_number' => 'sometimes|required|string|max:50',
            'type' => 'sometimes|required|string|max:50',
            'monthly_price' => 'sometimes|required|numeric|min:0',
            'status' => 'sometimes|in:available,occupied,maintenance,pending_payment',
        ]);

        $unit->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Unit kamar berhasil diperbarui',
            'data' => $unit
        ]);
    }

    public function destroy(Property $property, Unit $unit)
    {
        $unit->delete();

        return response()->json([
            'success' => true,
            'message' => 'Unit kamar berhasil dihapus'
        ]);
    }
}
