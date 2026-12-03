<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_update_saves_business_and_gateway_values_without_exposing_credentials(): void
    {
        $user = $this->createLandlord();

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/settings', [
                'name' => $user->name,
                'email' => $user->email,
                'company_name' => 'Kost Melati',
                'company_address' => 'Jl. Melati No. 1',
                'midtrans_server_key' => 'SB-Mid-server-private',
                'midtrans_client_key' => 'SB-Mid-client-private',
                'midtrans_is_production' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.company_name', 'Kost Melati')
            ->assertJsonPath('data.midtrans_server_key_configured', true)
            ->assertJsonPath('data.midtrans_client_key_configured', true)
            ->assertJsonMissingPath('data.midtrans_server_key')
            ->assertJsonMissingPath('data.midtrans_client_key');

        $user->refresh();
        $this->assertSame('Kost Melati', $user->company_name);
        $this->assertSame('Jl. Melati No. 1', $user->company_address);
        $this->assertSame('SB-Mid-server-private', $user->midtrans_server_key);
        $this->assertSame('SB-Mid-client-private', $user->midtrans_client_key);
        $this->assertTrue($user->midtrans_is_production);
        $this->assertNotSame(
            'SB-Mid-server-private',
            DB::table('users')->where('id', $user->id)->value('midtrans_server_key')
        );
    }

    public function test_settings_update_can_upload_a_logo(): void
    {
        Storage::fake('public');
        $user = $this->createLandlord();

        $this->actingAs($user, 'sanctum')
            ->post('/api/settings', [
                '_method' => 'PUT',
                'name' => $user->name,
                'email' => $user->email,
                'logo' => UploadedFile::fake()->image('logo.png'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $user->refresh();
        $this->assertStringStartsWith('logos/', $user->logo_path);
        Storage::disk('public')->assertExists($user->logo_path);
    }

    public function test_settings_update_changes_password_when_confirmation_matches(): void
    {
        $user = $this->createLandlord();

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/settings', [
                'name' => $user->name,
                'email' => $user->email,
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
    }

    public function test_blank_gateway_credentials_clear_saved_keys(): void
    {
        $user = $this->createLandlord([
            'midtrans_server_key' => 'SB-Mid-server-private',
            'midtrans_client_key' => 'SB-Mid-client-private',
        ]);

        $this->actingAs($user, 'sanctum')
            ->post('/api/settings', [
                '_method' => 'PUT',
                'name' => $user->name,
                'email' => $user->email,
                'midtrans_server_key' => '',
                'midtrans_client_key' => '',
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.midtrans_server_key_configured', false)
            ->assertJsonPath('data.midtrans_client_key_configured', false);

        $user->refresh();
        $this->assertNull($user->midtrans_server_key);
        $this->assertNull($user->midtrans_client_key);
    }

    private function createLandlord(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Landlord Example',
            'email' => 'landlord@example.com',
            'password' => 'old-password',
            'role' => 'landlord',
        ], $attributes));
    }
}
