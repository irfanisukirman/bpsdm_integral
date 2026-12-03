<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajars', function (Blueprint $table) {
            $table->text('pengalaman_mengajar')->nullable();
            $table->text('riwayat_sertifikasi')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pengajars', function (Blueprint $table) {
            $table->dropColumn(['pengalaman_mengajar', 'riwayat_sertifikasi']);
        });
    }
};
