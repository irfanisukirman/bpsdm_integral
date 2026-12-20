<?php

use App\Models\LearningActivity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new LearningActivity)->getTable(), function (Blueprint $table) {
            $table->boolean('coaching_requires_approval')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table((new LearningActivity)->getTable(), function (Blueprint $table) {
            $table->dropColumn('coaching_requires_approval');
        });
    }
};
