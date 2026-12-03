<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $guarded = ['id'];

    public function lease() {
        return $this->belongsTo(Lease::class);
    }

    public function payments() {
        return $this->hasMany(Payment::class);
    }
}
