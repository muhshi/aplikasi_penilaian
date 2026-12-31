<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ckp_kipapp', function (Blueprint $table): void {
            $table->index(['tahun', 'bulan'], 'ckp_kipapp_tahun_bulan_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ckp_kipapp', function (Blueprint $table): void {
            $table->dropIndex('ckp_kipapp_tahun_bulan_idx');
        });
    }
};
