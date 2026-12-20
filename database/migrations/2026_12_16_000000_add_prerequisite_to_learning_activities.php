<?php

use App\Models\LearningActivity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (new LearningActivity)->getTable();
        Schema::table($table, function (Blueprint $blueprint) use ($table) {
            $blueprint->foreignId('prerequisite_activity_id')->nullable();
            $blueprint->foreign('prerequisite_activity_id', 'learning_prerequisite_fk')
                ->references('id')->on($table)->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table((new LearningActivity)->getTable(), function (Blueprint $blueprint) {
            $blueprint->dropForeign('learning_prerequisite_fk');
            $blueprint->dropColumn('prerequisite_activity_id');
        });
    }
};
