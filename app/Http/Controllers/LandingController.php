<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\LearningOrganizer;
use Illuminate\Http\Request;
use App\Models\EvaluationResultL2;
use App\Models\LearningProgress;
use App\Services\EvaluationL34DashboardService;
use App\Services\TechnicalLevel2Recap;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class LandingController extends Controller
{
    public function index(Request $request, EvaluationL34DashboardService $impact, TechnicalLevel2Recap $technical)
    {
        $today = now('Asia/Jakarta')->toDateString();
        $publicProgram = $request->query('program');
        $publicProgram = is_string($publicProgram) && in_array($publicProgram, ['pelatihan', ...array_keys(Training::PROGRAM_SPACE_METHODS)], true)
            ? $publicProgram : null;
        $publicTrainings = Training::visibleInCatalog()->whereNull('learning_organizer_id')->when($publicProgram, fn ($query) => $publicProgram === 'pelatihan'
            ? $query->where('program_space', 'pelatihan')
            : $query->whereIn('program_space', array_keys(Training::PROGRAM_SPACES))->where('metode', $publicProgram))
            ->forPublicCatalog($today)->paginate(9, ['*'], 'pelatihan')->appends(['program' => $publicProgram])->fragment('daftar-pelatihan');
        $trainings = Training::get(['id', 'program_evaluasi', 'pkp_level2', 'technical_l2_recap']);
        [$level3, $level4] = $impact->portfolioAverages($trainings);

        $uniqueAlumni = (int) \App\Models\Participant::query()
            ->selectRaw("COUNT(DISTINCT CASE WHEN user_id IS NOT NULL THEN CONCAT('user:', user_id) WHEN nip_nik IS NOT NULL AND nip_nik <> '' THEN CONCAT('nip:', nip_nik) ELSE CONCAT('participant:', id) END) AS total")
            ->value('total');
        $stats = [
            'total_training' => $trainings->count(),
            'active_training' => \App\Models\Training::whereDate('tgl_mulai', '<=', $today)->whereDate('tgl_selesai', '>=', $today)->count(),
            'unique_alumni' => $uniqueAlumni,
            'total_participations' => \App\Models\Participant::count(),
            'satisfaction_rate' => round((float) (\App\Models\EvaluationResultL1::whereNotNull('score')->avg('score') ?? 0), 1),
            'level2_score' => $this->level2Average($trainings, $technical),
            'level3_score' => $level3,
            'impact_score' => $level4,
        ];
        $publicSchedules = \App\Models\AgendaSchedule::with(['agenda', 'bookings.asset'])
            ->whereHas('agenda', fn ($query) => $query->where('is_public', true))
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(30)
            ->get();

        $agendaCalendarItems = $publicSchedules->map(function ($schedule) {
            $agenda = $schedule->agenda;
            $location = $agenda->scope === 'internal'
                ? $schedule->bookings->pluck('asset.name')->filter()->join(', ')
                : $schedule->external_place;
            return [
                'source' => 'agenda', 'source_label' => $agenda->agenda_type === 'pimpinan' ? 'Agenda Pimpinan' : 'Agenda Bidang',
                'color' => $agenda->agenda_type === 'pimpinan' ? 'warning' : 'primary', 'title' => $agenda->name,
                'description' => $agenda->description, 'starts_at' => $schedule->starts_at, 'ends_at' => $schedule->ends_at,
                'location' => $location ?: 'Lokasi menyusul', 'person' => $schedule->participants_info,
            ];
        });
        $trainingCalendarItems = \App\Models\Schedule::with(['training', 'pengajar', 'bookings.asset'])
            ->whereDate('date', '>=', $today)->whereHas('training', fn ($query) => $query->visibleInCatalog()->whereNull('learning_organizer_id'))->orderBy('date')->orderBy('start_time')->limit(60)->get()
            ->map(function ($schedule) {
                $startsAt = Carbon::parse($schedule->date.' '.$schedule->start_time);
                $endsAt = Carbon::parse($schedule->date.' '.$schedule->end_time);
                $location = $schedule->venue_type === 'internal'
                    ? $schedule->bookings->pluck('asset.name')->filter()->join(', ')
                    : $schedule->external_place;
                $people = collect([$schedule->pengajar?->name ? 'Pengajar: '.$schedule->pengajar->name : null, $schedule->pic ? 'PIC: '.$schedule->pic : null])->filter()->join(' · ');
                return [
                    'source' => 'training', 'source_label' => 'Pelatihan', 'color' => 'success',
                    'title' => $schedule->training->nama_pelatihan, 'description' => $schedule->activity,
                    'starts_at' => $startsAt, 'ends_at' => $endsAt, 'location' => $location ?: 'Lokasi menyusul', 'person' => $people,
                ];
            });
        $publicCalendarItems = $agendaCalendarItems->concat($trainingCalendarItems)->sortBy('starts_at')->take(60)->values();
        $publicAssets = \App\Models\Asset::with('images')
            ->where('is_active', true)->where('is_public', true)
            ->orderBy('name')->get();

        $collaborators = LearningOrganizer::where('portal_active', true)->where('show_collaboration_card', true)
            ->orderBy('name')->get();

        return view('welcome', compact('collaborators', 'publicTrainings', 'publicProgram', 'today', 'stats', 'publicCalendarItems', 'publicAssets'));
    }
    private function level2Average(Collection $trainings, TechnicalLevel2Recap $technical): ?float
    {
        $scores = EvaluationResultL2::query()->whereNotNull('postest')
            ->join('participants', 'participants.id', '=', 'evaluation_results_l2.participant_id')
            ->where('participants.registration_status', 'approved')
            ->get(['participants.id', 'participants.training_id', 'evaluation_results_l2.postest'])
            ->groupBy('training_id')->map(fn ($rows) => $rows->pluck('postest', 'id'));

        $roomTrainingIds = LearningProgress::query()->from((new LearningProgress)->getTable().' as learning_progress')
            ->whereNotNull('learning_progress.result')
            ->join((new \App\Models\LearningActivity)->getTable().' as learning_activities', 'learning_activities.id', '=', 'learning_progress.learning_activity_id')
            ->distinct()->pluck('learning_activities.training_id')->flip();

        foreach ($trainings as $training) {
            if ($training->program_evaluasi === 'PKP' && !empty($training->pkp_level2['meeting']['rows'])) {
                $scores->put($training->id, collect($training->pkp_level2['meeting']['rows'])->pluck('final'));
            }
            if ($training->program_evaluasi !== 'Teknis' || (!$roomTrainingIds->has($training->id) && !$scores->has($training->id))) continue;

            $activities = $technical->activities($training);
            $rows = $technical->rows($training, $activities, $technical->weights($training, $activities), null);
            $scores->put($training->id, $rows->map(fn ($row) => $row['final'] ?? $row['scores']['posttest']));
        }

        $average = $scores->flatten()->filter(fn ($score) => $score !== null)->avg();

        return $average === null ? null : round($average, 1);
    }

}
