<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens; // <-- 1. Import Trait Sanctum
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable; // <-- 2. Daftarkan di sini

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'phone_number',
        'identity_card_number',
        'emergency_contact',
        'company_name',
        'logo_path',
        'company_address',
        'midtrans_server_key',
        'midtrans_client_key',
        'midtrans_is_production',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'midtrans_server_key',
        'midtrans_client_key',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'midtrans_is_production' => 'boolean',
            'midtrans_server_key' => 'encrypted',
            'midtrans_client_key' => 'encrypted',
        ];
    }

    public function midtransServerKey(): ?string
    {
        return $this->midtrans_server_key ?: config('services.midtrans.server_key');
    }

    public function midtransClientKey(): ?string
    {
        return $this->midtrans_client_key ?: config('services.midtrans.client_key');
    }

    public function midtransIsProduction(): bool
    {
        if ($this->midtrans_server_key) {
            return (bool) $this->midtrans_is_production;
        }

        return (bool) config('services.midtrans.is_production', false);
    }

    // Relasi Model
    public function properties()
    {
        return $this->hasMany(Property::class, 'landlord_id');
    }

    public function leases()
    {
        return $this->hasMany(Lease::class, 'tenant_id');
    }

    public function maintenanceRequests()
    {
        return $this->hasMany(MaintenanceRequest::class, 'tenant_id');
    }
}
