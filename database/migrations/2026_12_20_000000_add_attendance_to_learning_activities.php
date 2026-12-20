<?php

use App\Models\LearningActivity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table((new LearningActivity)->getTable(), function (Blueprint $table) {
            $table->date('attendance_date')->nullable();
            $table->time('attendance_open')->nullable();
            $table->time('attendance_close')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table((new LearningActivity)->getTable(), fn (Blueprint $table) => $table->dropColumn(['attendance_date', 'attendance_open', 'attendance_close']));
    }
};
