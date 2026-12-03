<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Menangkap rute utama dan semua sub-rute untuk dilempar ke Vue
Route::get('{any}', function () {
    return view('welcome');
})->where('any', '.*');
