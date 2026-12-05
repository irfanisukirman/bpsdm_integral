<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_progress', fn (Blueprint $table) => $table->json('submission_reset')->nullable());
    }

    public function down(): void
    {
        Schema::table('learning_progress', fn (Blueprint $table) => $table->dropColumn('submission_reset'));
    }
};
