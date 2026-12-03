<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    public function show()
    {
        /** @var User $user */
        $user = Auth::user();

        return response()->json([
            'status' => 'success',
            'data' => [
                ...$user->toArray(),
                'midtrans_server_key_configured' => filled($user->midtrans_server_key),
                'midtrans_client_key_configured' => filled($user->midtrans_client_key),
            ],
        ]);
    }

    public function update(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'midtrans_server_key' => ['nullable', 'string', 'max:255'],
            'midtrans_client_key' => ['nullable', 'string', 'max:255'],
            'midtrans_is_production' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone_number' => $validated['phone_number'] ?? null,
            'company_name' => $validated['company_name'] ?? null,
            'company_address' => $validated['company_address'] ?? null,
        ];

        if (array_key_exists('midtrans_is_production', $validated)) {
            $data['midtrans_is_production'] = $validated['midtrans_is_production'];
        }

        foreach (['midtrans_server_key', 'midtrans_client_key'] as $credential) {
            if (array_key_exists($credential, $validated)) {
                $value = $validated[$credential];
                $data[$credential] = filled($value) ? trim($value) : null;
            }
        }

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('logos', 'public');

            if ($user->logo_path && Storage::disk('public')->exists($user->logo_path)) {
                Storage::disk('public')->delete($user->logo_path);
            }

            $data['logo_path'] = $path;
        }

        if (filled($validated['password'] ?? null)) {
            $data['password'] = $validated['password'];
        }

        $user->update($data);
        $user->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan dan logo berhasil diperbarui.',
            'data' => [
                ...$user->toArray(),
                'midtrans_server_key_configured' => filled($user->midtrans_server_key),
                'midtrans_client_key_configured' => filled($user->midtrans_client_key),
            ],
        ]);
    }
}
