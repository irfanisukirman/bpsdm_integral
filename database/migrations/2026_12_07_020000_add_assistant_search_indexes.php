<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'users' => ['ai_users_name_idx' => ['name']],
        'participants' => [
            'ai_participants_name_idx' => ['name'],
            'ai_participants_training_status_idx' => ['training_id', 'registration_status'],
        ],
        'schedules' => ['ai_schedules_date_start_idx' => ['date', 'start_time']],
        'trainings' => [
            'ai_trainings_start_idx' => ['tgl_mulai'],
            'ai_trainings_scope_start_idx' => ['learning_organizer_id', 'bidang', 'tgl_mulai'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach (array_keys($indexes) as $name) {
                    $blueprint->dropIndex($name);
                }
            });
        }
    }
};
