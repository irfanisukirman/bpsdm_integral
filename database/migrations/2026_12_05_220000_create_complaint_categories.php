<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $categories = [
            'account' => 'Akun & Login',
            'attendance' => 'Presensi',
            'training' => 'Jadwal & Pelaksanaan Pelatihan',
            'evaluation' => 'Evaluasi & Sertifikat',
            'application' => 'Kendala Aplikasi',
            'other' => 'Lainnya',
        ];

        foreach ($categories as $code => $name) {
            DB::table('complaint_categories')->insert([
                'code' => $code,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_categories');
    }
};
