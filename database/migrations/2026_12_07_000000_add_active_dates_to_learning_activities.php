<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table($this->activitiesTable(), function (Blueprint $table) {
            $table->date('active_from')->nullable();
            $table->date('active_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table($this->activitiesTable(), function (Blueprint $table) {
            $table->dropColumn(['active_from', 'active_until']);
        });
    }

    private function activitiesTable(): string
    {
        $table = 'learning_activities';

        // A fresh install runs this migration before the schema split.
        return Schema::hasTable($table) ? $table : (new \App\Models\LearningActivity)->getTable();
    }
};
