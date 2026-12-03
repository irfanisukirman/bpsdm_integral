<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_activities', function (Blueprint $table) {
            $table->string('quiz_phase', 12)->nullable();
            $table->unique(['training_id', 'quiz_phase']);
        });
    }

    public function down(): void
    {
        Schema::table('learning_activities', function (Blueprint $table) {
            $table->dropUnique(['training_id', 'quiz_phase']);
            $table->dropColumn('quiz_phase');
        });
    }
};
