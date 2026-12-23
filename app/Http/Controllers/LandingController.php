<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\LearningOrganizer;
use Illuminate\Http\Request;
use Carbon\Carbon;

class LandingController extends Controller
{
    public function index(Request $request)
    {
        $today = now('Asia/Jakarta')->toDateString();
        $publicProgram = $request->query('program');
        $publicProgram = is_string($publicProgram) && in_array($publicProgram, ['pelatihan', ...array_keys(Training::PROGRAM_SPACE_METHODS)], true)
            ? $publicProgram : null;
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $publicTrainings = Training::visibleInCatalog()
            ->where(fn ($query) => $query->whereNull('learning_organizer_id')
                ->orWhereHas('learningOrganizer', fn ($organizer) => $organizer->where('show_collaboration_card', true)))
            ->with('learningOrganizer:id,name,logo_path')
            ->when($publicProgram, fn ($query) => $publicProgram === 'pelatihan'
            ? $query->where('program_space', 'pelatihan')
            : $query->whereIn('program_space', array_keys(Training::PROGRAM_SPACES))->where('metode', $publicProgram))
            ->searchPublicCatalog($search)
            ->forPublicCatalog($today)->paginate(9, ['*'], 'pelatihan')
            ->appends(array_filter(['program' => $publicProgram, 'q' => $search], fn ($value) => filled($value)))->fragment('daftar-pelatihan');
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
        $collaborators = LearningOrganizer::where('portal_active', true)->where('show_collaboration_card', true)
            ->orderBy('name')->get();

        $knowledgeSearch = $request->query('pengetahuan_q');
        $knowledgeSearch = is_string($knowledgeSearch) ? mb_substr(trim($knowledgeSearch), 0, 200) : '';
        $publicKnowledge = \App\Models\WiscoverseKnowledge::publiclyPublished()
            ->when($knowledgeSearch !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('title', 'like', '%'.$knowledgeSearch.'%')
                ->orWhere('summary', 'like', '%'.$knowledgeSearch.'%')
                ->orWhere('keywords', 'like', '%'.$knowledgeSearch.'%')))
            ->with(['creator:id,name,instansi','category'])->withCount('favorites')
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(8, ['*'], 'pengetahuan')
            ->withQueryString()->fragment('pengetahuan');
        return view('welcome', compact('collaborators', 'publicTrainings', 'publicProgram', 'search', 'today', 'publicCalendarItems', 'publicKnowledge', 'knowledgeSearch'));
    }

}
