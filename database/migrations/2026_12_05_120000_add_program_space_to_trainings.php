<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', fn (Blueprint $table) => $table->string('program_space', 30)->default('pelatihan')->index());
    }

    public function down(): void
    {
        Schema::table('trainings', function (Blueprint $table) {
            $table->dropIndex(['program_space']);
            $table->dropColumn('program_space');
        });
    }
};
