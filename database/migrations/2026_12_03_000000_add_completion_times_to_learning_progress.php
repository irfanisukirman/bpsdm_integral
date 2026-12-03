<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_progress', function (Blueprint $table) {
            $table->timestamp('automatic_completed_at')->nullable();
            $table->timestamp('manual_completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('learning_progress', fn (Blueprint $table) => $table->dropColumn([
            'automatic_completed_at', 'manual_completed_at',
        ]));
    }
};
