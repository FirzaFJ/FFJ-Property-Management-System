<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lease extends Model
{
    protected $guarded = ['id'];

    public function unit() {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function tenant() {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function invoices() {
        return $this->hasMany(Invoice::class);
    }
}
