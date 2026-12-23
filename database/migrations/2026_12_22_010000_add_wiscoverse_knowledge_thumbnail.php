<?php

use App\Models\WiscoverseKnowledge;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new WiscoverseKnowledge)->getTable(), function (Blueprint $table) {
            $table->string('thumbnail_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table((new WiscoverseKnowledge)->getTable(), fn (Blueprint $table) => $table->dropColumn('thumbnail_path'));
    }
};