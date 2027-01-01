<?php

namespace App\Http\Controllers;

use App\Models\LearningActivity;
use App\Models\Training;
use Illuminate\Http\Request;

class TrainingOverviewController extends Controller
{
    public function show(Request $request, int $training)
    {
        $training = Training::visibleInCatalog()->with('learningOrganizer')
            ->withCount(['participants as approved_participants_count' => fn ($query) => $query->where('registration_status', 'approved')])
            ->findOrFail($training);

        $user = $request->user();
        $participant = $user?->role === 'participant';
        $enrollment = $user ? $training->participants()->where(function ($identity) use ($user) {
            $identity->where('user_id', $user->id)
                ->when(filled($user->nip_nik), fn ($query) => $query->orWhere(fn ($legacy) =>
                    $legacy->whereNull('user_id')->where('nip_nik', $user->nip_nik)));
        })->orderByDesc('user_id')->first() : null;

        $activities = $training->learning_published
            ? LearningActivity::where('training_id', $training->id)->orderBy('position')->orderBy('id')
                ->get(['id', 'parent_id', 'title', 'type', 'filename', 'path', 'video_url'])
            : collect();
        $sections = $activities->where('type', 'section');
        $items = $activities->where('type', '!=', 'section');
        $children = $items->groupBy('parent_id');
        $unsectioned = $items->whereNotIn('parent_id', $sections->pluck('id')->all());
        $scheduleTopics = !$training->isPublicProgram() && $items->isEmpty()
            ? $training->schedules()->orderBy('date')->orderBy('start_time')->pluck('activity')->filter()->unique()->values()
            : collect();

        $organizer = $training->learningOrganizer;
        $source = $request->query('from');
        $filters = $request->only(['q', 'program', 'pelatihan', 'audience']);
        $space = $user?->publicTrainingSpace();
        $catalog = $request->query('catalog');
        $backUrl = match (true) {
            $source === 'portal' && $organizer !== null => route('organizer.portal', ['slug' => $organizer->portal_slug, 'platform' => $training->program_space, ...$filters]).'#katalog',
            $source === 'collaboration' && $space && $organizer !== null => route('participant.'.$space.'.collaboration.trainings', ['organizerSlug' => $organizer->portal_slug, ...$filters]),
            $source === 'participant' && $space !== null => route('participant.'.$space, $filters),
            $source === 'public-catalog' && in_array($catalog, ['sistapraja', 'mytalenta-jabar'], true) => route('public.training.catalog', ['platform' => $catalog, ...$filters]).'#daftar-pelatihan',
            default => route('landing', $filters).'#daftar-pelatihan',
        };

        $actionUrl = null;
        $actionLabel = null;
        $message = null;
        $switchToParticipant = false;
        if ($enrollment?->registration_status === 'approved' && !$participant) {
            $message = 'Anda sudah terdaftar. Gunakan akses peran Peserta untuk belajar.';
            $switchToParticipant = $user->hasAssignedRole('participant');
        } elseif ($enrollment?->registration_status === 'approved') {
            $actionUrl = route($training->learning_published ? 'participant.learning.room' : 'participant.training.show', $training);
            $actionLabel = $training->learning_published ? 'Buka Ruang Belajar' : 'Lihat Detail Pelatihan';
            $message = 'Anda sudah terdaftar.';
        } elseif ($enrollment?->registration_status === 'pending') {
            $message = 'Pendaftaran sedang menunggu persetujuan pengelola.';
        } elseif ($training->registrationPeriodStatus() !== 'open') {
            $message = $training->registrationPeriodMessage();
        } elseif ($training->isPublicProgram() && $training->registration_mode === 'private') {
            $message = 'Peserta ditambahkan oleh admin.';
        } elseif ($training->isPublicProgram() && $enrollment?->registration_status === 'rejected') {
            $message = 'Pendaftaran tidak disetujui.';
        } elseif ($participant && !$training->isPublicProgram() && !$training->allowsSpecialAudience($user)) {
            $message = 'Pelatihan ini tidak sesuai kategori akun Anda.';
        } elseif ($participant && $organizer && $training->isPublicProgram() && $space !== $training->program_space) {
            $message = 'Pelatihan ini sesuai dengan kategori '.($training->program_space === 'sistapraja' ? 'ASN' : 'Masyarakat (Non-ASN)').'.';
        } elseif (!$user || $participant) {
            $actionLabel = $training->isPublicProgram() ? 'Daftar Pelatihan' : 'Daftar dengan Token';
            $actionUrl = match (true) {
                !$training->isPublicProgram() => route('participant.special-registration', $training),
                !$user && $source === 'portal' && $organizer !== null => route('login', ['portal' => $organizer->portal_slug, 'program' => $training->proper_uid]),
                default => route('participant.program-registration', $training->proper_uid),
            };
            $message = $training->isPublicProgram()
                ? ($training->registration_mode === 'approval' ? 'Pendaftaran memerlukan persetujuan pengelola.' : 'Pendaftaran dibuka.')
                : 'Siapkan token undangan dari penyelenggara.';
        } else {
            $message = 'Gunakan akses peran Peserta untuk mendaftar.';
            $switchToParticipant = $user->hasAssignedRole('participant');
        }

        return view('trainings.overview', compact('training', 'participant', 'organizer', 'sections', 'items', 'children',
            'unsectioned', 'scheduleTopics', 'backUrl', 'actionUrl', 'actionLabel', 'message', 'switchToParticipant'));
    }
}
