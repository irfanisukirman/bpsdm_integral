<?php

use App\Models\LearningActivity;
use App\Models\Training;
use App\Services\LearningAttendance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (LearningActivity::where('type', 'attendance')->whereNotNull('attendance_date')->lazyById() as $activity) {
            DB::transaction(function () use ($activity) {
                $training = Training::lockForUpdate()->find($activity->training_id);
                if ($training && !$training->isPublicProgram()) {
                    app(LearningAttendance::class)->syncDaily($training, $activity->attendance_date->toDateString());
                }
            });
        }
    }

    public function down(): void
    {
        // Presensi yang diselaraskan tetap merupakan data kehadiran peserta.
    }
};
