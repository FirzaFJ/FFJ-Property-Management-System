<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceRequest extends Model
{
    protected $guarded = ['id'];

    public function unit() {
        return $this->belongsTo(Unit::class);
    }

    public function tenant() {
        return $this->belongsTo(User::class, 'tenant_id');
    }
}
