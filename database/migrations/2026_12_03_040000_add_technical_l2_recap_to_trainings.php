<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trainings', fn (Blueprint $table) => $table->json('technical_l2_recap')->nullable());
    }

    public function down(): void
    {
        Schema::table('trainings', fn (Blueprint $table) => $table->dropColumn('technical_l2_recap'));
    }
};
