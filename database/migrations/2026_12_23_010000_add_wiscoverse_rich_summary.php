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
            $table->longText('summary_html')->nullable();
            $table->json('summary_images')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table((new WiscoverseKnowledge)->getTable(), fn (Blueprint $table) => $table->dropColumn(['summary_html','summary_images']));
    }
};