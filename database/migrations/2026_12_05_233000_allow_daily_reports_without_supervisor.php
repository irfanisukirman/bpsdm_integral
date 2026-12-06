<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_report_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('supervisor_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('daily_report_assignments')->whereNull('supervisor_user_id')->exists()) {
            throw new RuntimeException('Tetapkan Kasubag untuk penugasan laporan harian sebelum rollback.');
        }

        Schema::table('daily_report_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('supervisor_user_id')->nullable(false)->change();
        });
    }
};
