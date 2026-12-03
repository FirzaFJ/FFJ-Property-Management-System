<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('midtrans_server_key')->nullable()->change();
            $table->text('midtrans_client_key')->nullable()->change();
        });

        DB::table('users')
            ->select(['id', 'midtrans_server_key', 'midtrans_client_key'])
            ->where(function ($query) {
                $query->whereNotNull('midtrans_server_key')
                    ->orWhereNotNull('midtrans_client_key');
            })
            ->orderBy('id')
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'midtrans_server_key' => $user->midtrans_server_key
                                ? Crypt::encryptString($user->midtrans_server_key)
                                : null,
                            'midtrans_client_key' => $user->midtrans_client_key
                                ? Crypt::encryptString($user->midtrans_client_key)
                                : null,
                        ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('users')
            ->select(['id', 'midtrans_server_key', 'midtrans_client_key'])
            ->where(function ($query) {
                $query->whereNotNull('midtrans_server_key')
                    ->orWhereNotNull('midtrans_client_key');
            })
            ->orderBy('id')
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update([
                            'midtrans_server_key' => $user->midtrans_server_key
                                ? Crypt::decryptString($user->midtrans_server_key)
                                : null,
                            'midtrans_client_key' => $user->midtrans_client_key
                                ? Crypt::decryptString($user->midtrans_client_key)
                                : null,
                        ]);
                }
            });

        Schema::table('users', function (Blueprint $table) {
            $table->string('midtrans_server_key')->nullable()->change();
            $table->string('midtrans_client_key')->nullable()->change();
        });
    }
};
