<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('company_name')->nullable()->after('password');
            $table->string('logo_path')->nullable()->after('company_name');
            $table->string('company_address')->nullable()->after('logo_path');
            $table->string('midtrans_server_key')->nullable()->after('company_address');
            $table->string('midtrans_client_key')->nullable()->after('midtrans_server_key');
            $table->boolean('midtrans_is_production')->default(false)->after('midtrans_client_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'company_name',
                'logo_path',
                'company_address',
                'midtrans_server_key',
                'midtrans_client_key',
                'midtrans_is_production',
            ]);
        });
    }
};
