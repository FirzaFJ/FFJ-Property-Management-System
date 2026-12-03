<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    public function index(Request $request)
    {
        // Ambil properti milik landlord yang sedang login beserta unitnya
        $properties = $request->user()->properties()->with('units')->get();

        return response()->json([
            'success' => true,
            'data' => $properties
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'type' => 'required|in:kost,apartment,contract_house',
        ]);

        $property = $request->user()->properties()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Properti berhasil ditambahkan',
            'data' => $property
        ], 201);
    }

    public function show(Property $property)
    {
        $property->load('units');

        return response()->json([
            'success' => true,
            'data' => $property
        ]);
    }

    public function update(Request $request, Property $property)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'address' => 'sometimes|required|string',
            'type' => 'sometimes|required|in:kost,apartment,contract_house',
        ]);

        $property->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Properti berhasil diperbarui',
            'data' => $property
        ]);
    }

    public function destroy(Property $property)
    {
        $property->delete();

        return response()->json([
            'success' => true,
            'message' => 'Properti berhasil dihapus'
        ]);
    }
}
