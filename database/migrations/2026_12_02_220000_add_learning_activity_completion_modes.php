<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_activities', fn (Blueprint $table) => $table->string('completion_mode', 10)->nullable());
        Schema::table('learning_progress', function (Blueprint $table) {
            $table->boolean('manual_checked')->default(false);
            $table->boolean('automatic_checked')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('learning_progress', fn (Blueprint $table) => $table->dropColumn(['manual_checked', 'automatic_checked']));
        Schema::table('learning_activities', fn (Blueprint $table) => $table->dropColumn('completion_mode'));
    }
};
