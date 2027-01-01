<?php

namespace App\Http\Controllers;

use App\Exports\LearningProgressExport;
use App\Exports\LearningProgressSheet;
use App\Models\LearningActivity;
use App\Models\LearningProgress;
use App\Models\LearningProjectGroup;
use App\Models\Participant;
use App\Models\Training;
use App\Models\TrainingFinalQuiz;
use App\Models\TrainingFinalQuizAttempt;
use App\Models\User;
use App\Services\QuizQuestions;
use App\Services\LearningAttendance;
use App\Support\Mp4Duration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class LearningRoomController extends Controller
{
    public function manage(Request $request, Training $training)
    {
        $this->manager($request, $training);
        if ($request->filled('edit')) {
            $activity = $this->activities($training)->findOrFail($request->query('edit'));
            return to_route($training->classroomRoute('edit'), [$training, $activity]);
        }
        if ($request->boolean('add')) return to_route($training->classroomRoute('create'), $training);

        $sections = $this->sections($training);
        $layoutVersion = $this->layoutVersion($sections);
        $programSpace = $training->program_space;
        $data = compact('training', 'sections', 'layoutVersion', 'programSpace');
        if (!isset(Training::PROGRAM_SPACES[$programSpace])) {
            $data['workplaces'] = LearningProgressSheet::groupOptions($training, false);
            $data['municipalities'] = LearningProgressSheet::groupOptions($training, true);
        }

        return view('learning.manage', $data);
    }

    public function exportProgress(Request $request, Training $training, string $group)
    {
        $this->manager($request, $training);

        $filters = $request->validate(['selected_group' => ['nullable', 'string', 'max:255']]);

        return Excel::download(
            new LearningProgressExport($training, $this->sections($training), $group === 'kabupaten-kota', $filters['selected_group'] ?? null),
            'progres-ruang-belajar-'.$training->id.'-'.$group.'.xlsx'
        );
    }

    public function activityEditor(Request $request, Training $training, ?LearningActivity $activity = null)
    {
        $this->manager($request, $training);
        if ($activity) $this->belongsToTraining($training, $activity);

        $sections = $this->sections($training);
        $targetSection = null;
        if (!$activity && $request->query('parent_id') !== null) {
            $parentId = filter_var($request->query('parent_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($parentId === false, 404);
            $targetSection = $sections->find($parentId);
            abort_unless($targetSection, 404);
        }

        return view('learning.activity-editor', [
            'training' => $training,
            'programSpace' => $training->program_space,
            'sections' => $sections,
            'targetSection' => $targetSection,
            'headerOnly' => !$activity && !$targetSection && ($sections->isEmpty() || $request->boolean('header')),
            'editing' => $activity?->load('projectGroups'),
            'attendanceSchedules' => $training->isPublicProgram() ? collect() : $training->schedules()->orderBy('date')->orderBy('id')->get()->unique('date'),
            'projectParticipants' => $training->participants()->where('registration_status', 'approved')->orderBy('name')->get(['id', 'name', 'nip_nik']),
            'graders' => User::eligibleTeachers()->orderBy('name')->get(['users.id', 'users.name']),
        ]);
    }

    public function publish(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $data = $request->validate(['published' => ['required', 'boolean']]);
        $isProgram = isset(Training::PROGRAM_SPACES[$training->program_space]);
        DB::transaction(function () use ($training, $data, $isProgram) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            if (!$isProgram && $data['published'] && (
                !$this->activities($locked)->whereNotNull('parent_id')->exists()
                || $this->activities($locked)->where('type', 'quiz')->get()->contains(fn ($quiz) => empty($quiz->quiz['questions']))
            )) {
                throw ValidationException::withMessages(['published' => 'Tambahkan aktivitas dan isi soal setiap kuis sebelum menerbitkan kelas.']);
            }
            if (!$isProgram && $data['published'] && $this->activities($locked)->whereIn('type', ['video', 'interactive_video'])->whereNull('path')->whereNull('video_url')->exists()) {
                throw ValidationException::withMessages(['published' => 'Tambahkan tautan atau MP4 untuk semua aktivitas video sebelum menerbitkan kelas.']);
            }
            if (!$isProgram && $data['published'] && $this->activities($locked)->where('type', 'attendance')->get()
                ->contains(fn ($activity) => app(LearningAttendance::class)->window($activity, $locked)['status'] === 'not_set')) {
                throw ValidationException::withMessages(['published' => 'Lengkapi jadwal setiap aktivitas absensi sebelum menerbitkan kelas.']);
            }
            if ($data['published'] && $this->activities($locked)->where('type', 'interactive_video')->get()
                ->contains(fn (LearningActivity $activity) => count($activity->quiz['questions'] ?? []) < LearningActivity::MIN_VIDEO_QUESTIONS)) {
                throw ValidationException::withMessages(['published' => 'Isi minimal satu pertanyaan pada setiap Video Interactive sebelum kelas diaktifkan.']);
            }
            $locked->forceFill(['learning_published' => $data['published']])->save();
        });
        if ($isProgram) {
            return to_route(Training::programListRoute($training->program_space))->with('success',
                $data['published'] ? 'Pelatihan diaktifkan.' : 'Pelatihan dinonaktifkan.');
        }

        return back()->with('success', 'Status penerbitan kelas diperbarui.');
    }

    public function saveSequence(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $data = $request->validate(['sequential' => 'required|boolean']);
        $training->forceFill(['learning_sequential' => $data['sequential']])->save();
        return back()->with('success', 'Aturan urutan belajar berhasil disimpan.');
    }

    public function saveForumSetting(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $data = $request->validate(['forum_enabled' => 'required|boolean']);
        $training->forceFill(['forum_enabled' => $data['forum_enabled']])->save();

        return back()->with('success', $training->forum_enabled ? 'Forum pelatihan diaktifkan.' : 'Forum pelatihan dinonaktifkan.');
    }

    public function saveActivity(Request $request, Training $training, ?LearningActivity $activity = null)
    {
        $this->manager($request, $training);
        if ($activity) {
            $this->belongsToTraining($training, $activity);
            $request->merge(['type' => $activity->type]);
        }
        $type = $activity?->type ?? $request->input('type');
        if ($type === 'certificate' && !$training->isPublicProgram()) {
            throw ValidationException::withMessages(['type' => 'Aktivitas Sertifikat tersedia untuk Sistapraja dan MyTalenta Jabar.']);
        }
        if ($activity) {
            $request->mergeIfMissing([
                'active_from' => $activity->active_from?->toDateString(),
                'active_until' => $activity->active_until?->toDateString(),
            ]);
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(['section', ...array_keys(LearningActivity::TYPES)])],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
            'label_body' => ['exclude_unless:type,label', 'nullable', 'string', 'max:20000'],
            'label_body_format' => ['exclude_unless:type,label', 'nullable', Rule::in(['plain', 'html'])],
            'position' => ['sometimes', 'integer', 'between:0,100000'],
            'parent_id' => [Rule::requiredIf(!in_array($type, ['section', 'link'], true)), 'nullable', 'integer'],
            'active_from' => ['nullable', 'date_format:Y-m-d'],
            'active_until' => ['nullable', 'date_format:Y-m-d',
                Rule::when($request->filled('active_from'), ['after_or_equal:active_from'])],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'quiz_phase' => ['exclude_unless:type,quiz', 'nullable', Rule::in(array_keys(LearningActivity::QUIZ_PHASES))],
            'prerequisite_activity_id' => ['nullable', 'integer', 'min:1', 'exclude_if:type,section'],
            'completion_mode' => ['nullable', Rule::in(['manual', 'auto'])],
            'coaching_dates' => ['exclude_unless:type,coaching', 'required', 'array', 'list', 'min:1', 'max:50'],
            'coaching_dates.*' => ['required', 'date_format:Y-m-d'],
            'coaching_requires_approval' => ['exclude_unless:type,coaching', 'sometimes', 'boolean'],
            'attendance_date' => ['exclude_unless:type,attendance', 'required', 'date_format:Y-m-d'],
            'attendance_open' => ['exclude_unless:type,attendance', 'required', 'date_format:H:i'],
            'attendance_close' => ['exclude_unless:type,attendance', 'required', 'date_format:H:i', 'after:attendance_open'],
            'project_groups' => ['exclude_unless:type,mini_project,coaching', 'required', 'array', 'min:1', 'max:100'],
            'project_groups.*.name' => ['required', 'string', 'max:255'],
            'project_groups.*.grader_user_id' => ['required', 'integer'],
            'project_groups.*.participant_ids' => ['required', 'array', 'min:1'],
            'project_groups.*.participant_ids.*' => ['required', 'integer', 'distinct'],
            'grader_user_id' => ['exclude_unless:type,assignment', 'nullable', 'integer'],
            'video_url' => [Rule::requiredIf($type === 'interactive_video'), 'nullable', 'string', 'max:2048'],
            'link_url' => ['exclude_unless:type,link', 'required', 'string', 'max:2048', 'url:http,https'],
            'attachment' => [Rule::requiredIf($type === 'file' && !$activity?->path),
                'nullable', 'file', match ($type) {
                    'label' => 'mimes:jpg,jpeg,png,webp',
                    'video' => 'mimes:mp4',
                    default => 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip,txt',
                }, $type === 'label' ? 'max:5120' : 'max:20480'],
        ], [
            'active_until.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
        ]);
        if (isset($data['grader_user_id']) && !User::eligibleTeachers()->whereKey($data['grader_user_id'])->exists()) {
            throw ValidationException::withMessages(['grader_user_id' => 'Pilih akun pengajar yang dapat mengakses Portal Narasumber.']);
        }
        if (in_array($type, ['mini_project', 'coaching'], true)) {
            $groups = collect($data['project_groups']);
            $graders = $groups->pluck('grader_user_id')->unique();
            $members = $groups->pluck('participant_ids')->flatten();
            if (User::eligibleTeachers()->whereIn('users.id', $graders)->count() !== $graders->count()) {
                throw ValidationException::withMessages(['project_groups' => 'Pilih narasumber yang dapat mengakses Portal Narasumber untuk setiap kelompok.']);
            }
            if ($training->participants()->where('registration_status', 'approved')->whereIn('id', $members)->count() !== $members->count()) {
                throw ValidationException::withMessages(['project_groups' => 'Setiap peserta yang dibagi harus disetujui pada pelatihan ini dan hanya boleh masuk satu kelompok.']);
            }
        }
        if ($type === 'coaching' && $data['coaching_dates'] !== collect($data['coaching_dates'])->sort()->values()->all()) {
            throw ValidationException::withMessages(['coaching_dates' => 'Urutkan tanggal pertemuan dari yang paling awal.']);
        }
        $uploaded = in_array($type, ['file', 'label', 'assignment', 'video'], true) ? $request->file('attachment') : null;
        if ($type === 'label' && array_key_exists('label_body', $data)) {
            $data['body'] = \App\Support\WiscoverseFeedContent::html(
                $data['label_body'] ?? '',
                ($data['label_body_format'] ?? null) === 'html',
            );
            $data['body_is_html'] = true;
        }
        $video = null;
        if (in_array($type, ['video', 'interactive_video'], true) && !$uploaded && filled($data['video_url'] ?? null)) {
            $video = $this->embedUrl($data['video_url']);
        }
        if ($type === 'interactive_video' && parse_url($video ?? '', PHP_URL_HOST) !== 'www.youtube.com') {
            throw ValidationException::withMessages(['video_url' => 'Gunakan tautan YouTube untuk Video Interactive.']);
        }
        if ($type === 'video' && !$uploaded && !$video && !$activity?->path && !$activity?->video_url) {
            throw ValidationException::withMessages(['video_url' => 'Masukkan tautan video YouTube atau Vimeo.']);
        }
        $mode = in_array($type, LearningActivity::TRACKED, true) ? 'auto' : 'manual';
        if ($type === 'video' && $uploaded && !Mp4Duration::seconds($uploaded->getPathname())) {
            throw ValidationException::withMessages(['attachment' => 'Durasi video MP4 tidak dapat dibaca. Unggah ulang berkas MP4 yang valid.']);
        }
        $path = $uploaded ? $uploaded->store('learning/materials', 'local') : null;
        abort_if($uploaded && !$path, 500);
        try {
            $previous = DB::transaction(function () use ($training, $activity, $type, $data, $uploaded, $path, $video, $mode) {
                $locked = Training::lockForUpdate()->findOrFail($training->id);
                if (!$activity && $type !== 'section' && !$this->activities($locked)->where('type', 'section')->exists()) {
                    throw ValidationException::withMessages(['type' => 'Buat header terlebih dahulu sebelum menambahkan aktivitas.']);
                }
                if (!$activity && $type === 'certificate' && $this->activities($locked)->where('type', 'certificate')->exists()) {
                    throw ValidationException::withMessages(['type' => 'Ruang belajar ini sudah memiliki aktivitas Sertifikat.']);
                }
                if (!$activity && $type === 'quiz' && $locked->learning_published) {
                    throw ValidationException::withMessages(['type' => 'Sembunyikan kelas sebelum menambahkan kuis baru.']);
                }
                if (!$activity && $type === 'interactive_video' && $locked->learning_published) {
                    throw ValidationException::withMessages(['type' => 'Nonaktifkan kelas sebelum menambahkan Video Interactive baru.']);
                }
                $item = $activity ? $this->activities($locked)->findOrFail($activity->id) : new LearningActivity;
                if ($type === 'quiz' && $locked->program_evaluasi === 'Teknis' && array_key_exists('quiz_phase', $data)) {
                    $phase = $data['quiz_phase'];
                    if ($phase !== null && $this->activities($locked)->where('quiz_phase', $phase)
                        ->when($item->exists, fn ($query) => $query->whereKeyNot($item->id))->exists()) {
                        throw ValidationException::withMessages(['quiz_phase' => LearningActivity::QUIZ_PHASES[$phase].' sudah ditetapkan pada aktivitas kuis lain.']);
                    }
                    $item->quiz_phase = $phase;
                }
                $item->training()->associate($locked);
                $parentId = null;
                if ($type !== 'section') {
                    $parent = $data['parent_id'] ?? $item->parent_id;
                    $parentId = $type === 'link' && $parent === null
                        ? $this->linkSection($locked)->id
                        : $this->activities($locked)->where('type', 'section')->findOrFail($parent)->id;
                }
                $position = $item->exists && $item->parent_id == $parentId
                    ? $item->position
                    : 1 + (int) $this->activities($locked)->where('parent_id', $parentId)->max('position');
                $item->fill([
                    'type' => $type, 'title' => $data['title'], 'body' => $data['body'] ?? null,
                    'body_is_html' => $data['body_is_html'] ?? false,
                    'position' => $data['position'] ?? $position, 'parent_id' => $parentId,
                    'completion_mode' => in_array($type, ['section', 'certificate', 'label'], true) ? 'none' : $mode,
                    'required' => !in_array($type, ['section', 'mini_project', 'label'], true),
                    'due_at' => $type === 'assignment' ? ($data['due_at'] ?? null) : null,
                    'active_from' => $data['active_from'] ?? null,
                    'active_until' => $data['active_until'] ?? null,
                ]);
                if (isset($data['link_url'])) {
                    $item->link_url = $data['link_url'];
                }
                if ($type === 'assignment' && array_key_exists('grader_user_id', $data)) {
                    $item->grader_user_id = $data['grader_user_id'];
                }
                if ($type === 'interactive_video' && $item->exists && $video !== $item->video_url && $item->progress()->exists()) {
                    throw ValidationException::withMessages(['video_url' => 'Tautan video terkunci karena sudah ada peserta yang menyelesaikannya.']);
                }
                $previous = $uploaded || $video ? $item->path : null;
                if ($uploaded) {
                    $item->fill(['path' => $path, 'filename' => $uploaded->getClientOriginalName(), 'video_url' => null]);
                } elseif ($video) {
                    $item->fill(['path' => null, 'filename' => null, 'video_url' => $video]);
                }
                if (array_key_exists('prerequisite_activity_id', $data)) {
                    $prerequisiteId = $data['prerequisite_activity_id'];
                    if ($prerequisiteId && $this->activities($locked)->whereKey($prerequisiteId)->where('type', 'label')->exists()) {
                        throw ValidationException::withMessages(['prerequisite_activity_id' => 'Label tidak dapat dijadikan prasyarat.']);
                    }
                    $item->prerequisite_activity_id = $prerequisiteId;
                }
                if ($type === 'coaching') {
                    $this->validateCoachingChanges($item, $data);
                    $item->coaching_dates = $data['coaching_dates'];
                    $item->coaching_requires_approval = (bool) ($data['coaching_requires_approval'] ?? $item->requiresCoachingApproval());
                    if ($item->exists && $item->isDirty('coaching_requires_approval') && !$item->requiresCoachingApproval()) {
                        $this->completePendingCoachingReports($item);
                    }
                }
                if ($type === 'attendance') {
                    $date = $data['attendance_date'];
                    $times = ['attendance_open' => $data['attendance_open'].':00', 'attendance_close' => $data['attendance_close'].':00'];
                    if ($item->exists && $item->attendance_date?->toDateString() !== $date && $item->progress()->exists()) {
                        throw ValidationException::withMessages(['attendance_date' => 'Tanggal absensi tidak dapat diubah setelah ada kehadiran.']);
                    }
                    if (!$locked->isPublicProgram()) {
                        $schedules = $locked->schedules()->where('date', $date);
                        if (!$schedules->exists()) {
                            throw ValidationException::withMessages(['attendance_date' => 'Pilih tanggal dari jadwal pelatihan.']);
                        }
                        $schedules->update($times);
                    }
                    $item->fill(['attendance_date' => $date] + $times);
                }
                $item->save();
                if ($type === 'attendance' && !$locked->isPublicProgram()) {
                    app(LearningAttendance::class)->syncDaily($locked, $data['attendance_date']);
                }
                $this->validatePrerequisiteOrder($this->sections($locked));
                if (in_array($type, ['mini_project', 'coaching'], true)) {
                    $item->projectGroups()->delete();
                    $item->projectGroups()->createMany(array_map(fn ($group) => [
                        'name' => $group['name'],
                        'grader_user_id' => $group['grader_user_id'],
                        'participant_ids' => array_map('intval', $group['participant_ids']),
                    ], $data['project_groups']));
                }
                return $previous;
            });
        } catch (\Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }
        if ($previous) Storage::disk('local')->delete($previous);
        if ($type === 'coaching' && $activity) {
            $request->session()->forget($this->previewKey($request, $training).'.'.$activity->id);
        }
        return to_route($training->classroomRoute('manage'), $training)->with('success', 'Aktivitas berhasil disimpan.');
    }

    private function completePendingCoachingReports(LearningActivity $activity): void
    {
        foreach ($activity->progress()->whereNotNull('result')->lazyById() as $entry) {
            $reports = $entry->result['meetings'] ?? [];
            foreach ($reports as &$report) {
                if (($report['status'] ?? null) === 'pending') {
                    $report['status'] = 'approved';
                    $report['approval_skipped'] = true;
                }
            }
            unset($report);
            $entry->result = ['meetings' => $reports];
            if ($activity->coachingComplete($reports)) {
                $entry->markAutomaticCompletion();
            }
            if ($entry->isDirty()) $entry->save();
        }
    }

    private function validateCoachingChanges(LearningActivity $activity, array $data): void
    {
        if (!$activity->exists) return;
        $participants = $activity->progress()->whereNotNull('result')->pluck('participant_id');
        if ($participants->isEmpty()) return;

        if ($activity->coaching_dates !== $data['coaching_dates']) {
            throw ValidationException::withMessages(['coaching_dates' => 'Jadwal pertemuan tidak dapat diubah setelah ada laporan coaching.']);
        }
        $newCoaches = [];
        foreach ($data['project_groups'] as $group) {
            foreach ($group['participant_ids'] as $id) $newCoaches[$id] = (int) $group['grader_user_id'];
        }
        foreach ($activity->projectGroups as $group) {
            foreach ($group->participant_ids as $id) {
                if ($participants->contains($id) && ($newCoaches[$id] ?? null) !== (int) $group->grader_user_id) {
                    throw ValidationException::withMessages(['project_groups' => 'Coach peserta yang sudah mengirim laporan tidak dapat dipindahkan.']);
                }
            }
        }
    }

    private function embedUrl(string $url): string
    {
        $url = trim($url);
        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        } elseif (!str_contains($url, '://')) {
            $url = 'https://'.$url;
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);
        $webUrl = in_array($parts['scheme'] ?? null, ['http', 'https'], true);
        if ($webUrl && in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], true)) {
            $id = $host === 'youtu.be' ? $path : ($query['v'] ?? preg_replace('~^(embed|shorts|live)/~', '', $path));
            if (is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id)) {
                return 'https://www.youtube.com/embed/'.$id;
            }
        }
        if ($webUrl && in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true)
            && preg_match('~^(?:video/)?([0-9]+)(?:/([a-zA-Z0-9]+))?$~D', $path, $match)) {
            $hash = $match[2] ?? $query['h'] ?? null;
            $suffix = is_string($hash) && preg_match('/^[a-zA-Z0-9]+$/D', $hash) ? '?h='.$hash : '';
            return 'https://player.vimeo.com/video/'.$match[1].$suffix;
        }
        throw ValidationException::withMessages(['video_url' => 'Gunakan tautan video YouTube atau Vimeo yang valid.']);
    }

    public function reorder(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $data = $request->validate([
            'version' => 'required|string|size:64',
            'sections' => 'required|array|list',
            'sections.*.id' => 'required|integer|distinct',
            'sections.*.activities' => 'present|array|list',
            'sections.*.activities.*' => 'integer|distinct',
        ]);
        $version = DB::transaction(function () use ($training, $data) {
            Training::lockForUpdate()->findOrFail($training->id);
            $sections = $this->sections($training);
            abort_unless(hash_equals($this->layoutVersion($sections), $data['version']), 409, 'Susunan berubah. Muat ulang halaman sebelum menyimpan.');

            $items = $sections->flatMap->children->keyBy('id');
            $headers = $sections->keyBy('id');
            $sectionIds = array_map('intval', array_column($data['sections'], 'id'));
            $activityIds = collect($data['sections'])->flatMap(fn ($section) => $section['activities'])->map(fn ($id) => (int) $id);
            abort_unless(
                collect($sectionIds)->sort()->values()->all() === $headers->keys()->sort()->values()->all()
                && $activityIds->sort()->values()->all() === $items->keys()->sort()->values()->all(),
                422,
                'Daftar bagian atau aktivitas tidak cocok dengan kelas.'
            );
            foreach ($data['sections'] as $position => $section) {
                $headers[$section['id']]->update(['position' => $position]);
                foreach ($section['activities'] as $offset => $id) {
                    $items[$id]->update(['parent_id' => $section['id'], 'position' => $offset]);
                }
            }
            $updated = $this->sections($training);
            $this->validatePrerequisiteOrder($updated);

            return $this->layoutVersion($updated);
        });
        return response()->json(['version' => $version]);
    }

    private function layoutVersion($sections): string
    {
        return hash('sha256', $sections->map(fn ($section) => [$section->id, $section->children->modelKeys()])->toJson());
    }

    public function room(Request $request, Training $training)
    {
        return $this->renderRoom($request, $training, $this->participant($request, $training));
    }

    public function preview(Request $request, Training $training)
    {
        $this->manager($request, $training);

        return $this->renderRoom($request, $training, null);
    }

    private function previewKey(Request $request, Training $training): string
    {
        return 'learning_preview.'.$request->user()->id.'.'.$training->id;
    }

    private function previewProgress(Request $request, Training $training)
    {
        if (!$request->user()->canManageTraining($training)) return collect();

        $key = $this->previewKey($request, $training);
        $entries = collect($request->session()->get($key, []));
        $coaching = $this->activities($training)->where('type', 'coaching')->whereIn('id', $entries->keys())->get();
        foreach ($coaching as $activity) {
            $entry = $entries->get($activity->id);
            if (($entry['result']['requires_approval'] ?? true) !== $activity->requiresCoachingApproval()) {
                $entries->forget($activity->id);
                $request->session()->forget($key.'.'.$activity->id);
            }
        }

        return $entries->map(fn (array $entry) => new LearningProgress($entry));
    }

    public function resetPreview(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $key = $this->previewKey($request, $training);
        $request->session()->forget([$key, $key.':video']);

        return to_route($training->classroomRoute('preview'), $training);
    }

    public function completePreview(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, array_keys(LearningActivity::TYPES));
        $activities = $this->sections($training)->flatMap->children;
        $progress = $this->previewProgress($request, $training);
        $blocked = $this->blockedActivities($training, $activities, $progress, $activities);
        abort_if(isset($blocked[$activity->id]), 403, 'Selesaikan aktivitas prasyarat terlebih dahulu.');
        abort_unless($activity->countsTowardProgress(), 403);
        $entry = $activity->completionMode() === 'manual' ? ['manual_checked' => true] : ['automatic_checked' => true];
        $response = null;

        switch ($activity->type) {
            case 'file':
                $response = $this->materialResponse($activity);
                break;
            case 'video':
                abort_unless($activity->path || $activity->video_url, 404);
                $key = $this->previewKey($request, $training).':video.'.$activity->id;
                if ($request->boolean('mulai')) {
                    $request->session()->put($key, true);

                    return response()->json(['started' => true]);
                }
                abort_unless($request->session()->pull($key), 422, 'Putar video terlebih dahulu.');
                $response = response()->json(['completed' => true]);
                break;
            case 'interactive_video':
                $key = $this->previewKey($request, $training).':video.'.$activity->id;
                if ($request->boolean('mulai')) {
                    return $this->beginInteractiveVideo($request, $activity, $key);
                }
                if ($request->has('question_index')) {
                    return $this->answerInteractiveVideo($request, $activity, $key);
                }
                $this->assertInteractiveVideoComplete($request, $activity, $key);
                $request->session()->forget($key);
                $response = response()->json(['completed' => true]);
                break;
            case 'quiz':
                $questions = $activity->quiz['questions'] ?? [];
                $data = $this->validateQuizAnswers($request, $activity, $questions);
                $scores = $progress->get($activity->id)?->quizScores() ?? [];
                $limit = $activity->quizAttemptLimit();
                abort_if($limit !== null && count($scores) >= $limit, 403, 'Batas percobaan kuis sudah tercapai.');
                $correct = collect($questions)->filter(fn ($item) => (int) $data['answers'][$item['id']] === $item['correct'])->count();
                $score = round(100 * $correct / count($questions), 2);
                $entry['result'] = [
                    'score' => $score, 'scores' => [...$scores, $score], 'pass_score' => $activity->quiz['pass_score'] ?? 70,
                    'correct_count' => $correct, 'questions_count' => count($questions),
                ];
                $response = to_route($training->classroomRoute('preview.quiz'), [$training, $activity]);
                break;
            case 'assignment':
            case 'mini_project':
                $file = $this->validateAssignmentUpload($request, $activity);
                $entry['filename'] = $file->getClientOriginalName();
                $entry['path'] = 'preview';
                break;
            case 'coaching':
                $entry = $this->simulateCoaching($request, $activity, $progress->get($activity->id));
                break;
            case 'attendance':
                $data = app(LearningAttendance::class)->validate($request);
                $entry['result'] = ['attendance_status' => $data['status'], 'keterangan' => $data['status'] === 'hadir' ? null : $data['keterangan']];
                $entry['automatic_completed_at'] = now('Asia/Jakarta')->toDateTimeString();
                break;
            case 'certificate':
                abort_unless(app(\App\Services\LearningCompletion::class)->summarize($activities, $progress)['learning_complete'], 403);
                break;
        }

        $request->session()->put($this->previewKey($request, $training).'.'.$activity->id, $entry);

        return $response ?? to_route($training->classroomRoute('preview'), $training)->withFragment('aktivitas-'.$activity->id);
    }

    private function simulateCoaching(Request $request, LearningActivity $activity, ?LearningProgress $entry): array
    {
        $data = $request->validate([
            'coaching_meeting' => ['required', 'integer', 'min:1'],
            'preview_decision' => ['nullable', Rule::in(['approve', 'reject'])],
        ]);
        $meeting = (int) $data['coaching_meeting'];
        abort_unless(isset($activity->coaching_dates[$meeting - 1]), 404);
        $reports = $entry?->result['meetings'] ?? [];
        for ($previous = 1; $previous < $meeting; $previous++) {
            abort_unless(($reports[$previous]['status'] ?? null) === 'approved', 403, 'Selesaikan pertemuan sebelumnya terlebih dahulu.');
        }
        $status = $reports[$meeting]['status'] ?? null;
        if (isset($data['preview_decision'])) {
            abort_unless($activity->requiresCoachingApproval() && $status === 'pending', 409);
            $reports[$meeting]['status'] = $data['preview_decision'] === 'approve' ? 'approved' : 'rejected';
            $reports[$meeting]['note'] = $data['preview_decision'] === 'reject' ? 'Simulasi permintaan perbaikan.' : null;
        } else {
            abort_if(in_array($status, ['pending', 'approved'], true), 409);
            $report = $this->validateCoachingReport($request);
            if ($meeting > 1 && $report['date'] < $reports[$meeting - 1]['date']) {
                throw ValidationException::withMessages(['date' => 'Tanggal coaching harus sama atau setelah pertemuan sebelumnya.']);
            }
            $reports[$meeting] = [
                'date' => $report['date'], 'summary' => $report['summary'],
                'filename' => $request->file('evidence')->getClientOriginalName(),
                'status' => $activity->requiresCoachingApproval() ? 'pending' : 'approved',
                'approval_skipped' => !$activity->requiresCoachingApproval(),
            ];
        }
        $complete = $activity->coachingComplete($reports);

        return ['automatic_checked' => $complete, 'result' => ['meetings' => $reports, 'requires_approval' => $activity->requiresCoachingApproval()]];
    }

    private function renderRoom(Request $request, Training $training, ?Participant $participant)
    {
        $preview = $participant === null;
        $simulate = $preview && $request->user()->canManageTraining($training);
        $allSections = $this->sections($training);
        $activities = $allSections->flatMap->children;
        $today = today('Asia/Jakarta')->toDateString();
        $sections = $allSections->filter(fn (LearningActivity $section) => $preview || $section->isActiveOn($today))
            ->load('children.projectGroups.grader');
        foreach ($sections as $section) {
            $section->setRelation('children', $section->children->filter(fn (LearningActivity $activity) => $preview || $activity->isActiveOn($today)));
        }
        $activeActivities = $sections->flatMap->children;
        $completed = $preview ? $this->previewProgress($request, $training) : LearningProgress::where('participant_id', $participant->id)
            ->whereIn('learning_activity_id', $activities->pluck('id'))->get()->keyBy('learning_activity_id');
        $certificate = $training->isPublicProgram() ? $participant?->certificate : null;
        if ($simulate && $activities->where('type', 'certificate')->contains(fn ($item) => $completed->has($item->id))) {
            $certificate = new \App\Models\ParticipantCertificate(['downloaded_at' => now()]);
        }
        $completion = app(\App\Services\LearningCompletion::class)->summarize($activities, $completed, $certificate);
        $courseComplete = $completion['complete'];
        $learningComplete = $completion['learning_complete'];
        $canRequestCertificate = $learningComplete && !$certificate?->generated_file_path && !$certificate?->final_file_path
            && $activities->contains('type', 'certificate')
            && \App\Models\TrainingCertificateSetting::where('training_id', $training->id)->first()?->readyForParticipant();
        $countedActivities = $completion['counted'];
        $finishedCount = $completion['finished'];
        $percent = $completion['percent'];
        $blocked = $this->blockedActivities($training, $activeActivities, $completed, $activities);
        $projectGroups = $preview ? collect() : $activeActivities->whereIn('type', ['mini_project', 'coaching'])
            ->mapWithKeys(fn ($activity) => [$activity->id => $activity->projectGroups
                ->first(fn ($group) => in_array($participant->id, $group->participant_ids, true))]);
        return view('learning.room', compact('preview', 'simulate', 'participant', 'training', 'sections', 'countedActivities', 'finishedCount', 'percent', 'completed', 'blocked', 'projectGroups', 'courseComplete', 'learningComplete', 'certificate', 'canRequestCertificate'));
    }

    public function deleteActivity(Request $request, Training $training, LearningActivity $activity)
    {
        $this->manager($request, $training);
        $this->belongsToTraining($training, $activity);
        $paths = DB::transaction(function () use ($training, $activity) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->lockForUpdate()->findOrFail($activity->id);
            if ($item->children()->exists()) {
                throw ValidationException::withMessages(['activity' => 'Pindahkan atau hapus aktivitas di bagian ini terlebih dahulu.']);
            }

            $paths = $item->progress()->whereNotNull('path')->pluck('path')->push($item->path)->filter()->unique()->values()->all();
            if ($item->type === 'coaching') {
                $paths = array_merge($paths, $item->progress()->get(['result'])->flatMap(fn ($entry) =>
                    collect($entry->result['meetings'] ?? [])->pluck('evidence'))->filter()->all());
            }
            $item->delete();

            return $paths;
        });
        if ($paths) Storage::disk('local')->delete($paths);

        $message = $activity->type === 'section'
            ? 'Bagian berhasil dihapus.'
            : 'Aktivitas dan seluruh penyelesaian peserta berhasil dihapus.';
        return to_route($training->classroomRoute('manage'), $training)->with('success', $message);
    }

    public function material(Request $request, Training $training, LearningActivity $activity)
    {
        $this->access($request, $training, $activity, ['label', 'assignment', 'video']);

        return $this->materialResponse($activity);
    }

    public function previewMaterial(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['file', 'label', 'assignment', 'video']);

        return $this->materialResponse($activity);
    }

    private function materialResponse(LearningActivity $activity)
    {
        abort_unless($activity->path && Storage::disk('local')->exists($activity->path), 404);
        if ($activity->type === 'video') {
            return response()->file(Storage::disk('local')->path($activity->path), [
                'Content-Type' => 'video/mp4',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        return $activity->type === 'label'
            ? Storage::disk('local')->response($activity->path, $activity->filename)
            : Storage::disk('local')->download($activity->path, $activity->filename);
    }

    public function markManual(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, array_keys(LearningActivity::TYPES));
        DB::transaction(function () use ($training, $activity, $participant) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->findOrFail($activity->id);
            abort_unless($room->learning_published && $item->completionMode() === 'manual'
                && $item->isAvailableOn(today('Asia/Jakarta')->toDateString()), 403);
            $entry = $item->progress()->firstOrNew(['participant_id' => $participant->id]);
            abort_if(($item->type === 'quiz' && !$entry->exists) || ($item->type === 'assignment' && !$entry->path), 403,
                'Kirim jawaban terlebih dahulu sebelum menandai aktivitas selesai.');
            if (!$entry->exists) $entry->automatic_checked = false;
            $entry->markManualCompletion();
            $entry->save();
        });

        return to_route('participant.learning.room', $training)->withFragment('aktivitas-'.$activity->id)
            ->with('success', 'Aktivitas ditandai selesai.');
    }

    public function submitAttendance(Request $request, Training $training, LearningActivity $activity)
    {
        $this->access($request, $training, $activity, ['attendance']);
        $data = app(LearningAttendance::class)->validate($request);
        DB::transaction(function () use ($request, $training, $activity, $data) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->lockForUpdate()->findOrFail($activity->id);
            $participant = $this->access($request, $room, $item, ['attendance']);
            if ($item->isChecked($item->progress()->where('participant_id', $participant->id)->first())) return;
            $service = app(LearningAttendance::class);
            abort_unless($service->window($item, $room)['status'] === 'open', 403, 'Absensi belum dibuka atau sudah ditutup.');
            $service->submit($room, $item, $participant, $data);
        });

        return to_route('participant.learning.room', $training)->withFragment('aktivitas-'.$activity->id)
            ->with('success', 'Kehadiran berhasil dicatat.');
    }

    public function attendanceReport(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['attendance']);
        $approved = $training->participants()->where('registration_status', 'approved');
        $counts = $activity->progress()->where('automatic_checked', true)->whereIn('participant_id', (clone $approved)->select('id'))
            ->select(['id', 'result', 'automatic_checked'])->lazyById(500)->countBy(fn ($entry) => LearningAttendance::status($entry))->collect();
        $participants = $approved->orderBy('name')->paginate(30);
        $entries = $activity->progress()->whereIn('participant_id', $participants->pluck('id'))->get()->keyBy('participant_id');
        $service = app(LearningAttendance::class);
        $window = $service->window($activity, $training);
        $columns = $service->recapColumns($training);
        $recaps = $service->recapRows($training, $participants->getCollection(), $columns);

        return view('learning.attendance-report', compact('training', 'activity', 'participants', 'entries', 'counts', 'window', 'columns', 'recaps'));
    }

    public function exportAttendance(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['attendance']);
        return Excel::download(new \App\Exports\LearningAttendanceExport($training, $activity), 'rekap-absensi-'.$training->id.'-'.$activity->id.'.xlsx');
    }

    public function resetAttendance(Request $request, Training $training, LearningActivity $activity, Participant $participant)
    {
        $this->managerActivity($request, $training, $activity, ['attendance']);
        abort_unless((int) $participant->training_id === (int) $training->id && $participant->registration_status === 'approved', 404);

        DB::transaction(function () use ($training, $activity, $participant) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->where('type', 'attendance')->lockForUpdate()->findOrFail($activity->id);
            $member = $room->participants()->where('registration_status', 'approved')->findOrFail($participant->id);
            app(LearningAttendance::class)->reset($room, $item, $member);
        });

        return back()->with('success', 'Absensi '.$participant->name.' berhasil direset. Peserta dapat mengisi kembali selama jadwal absensi dibuka.');
    }

    public function complete(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['video', 'interactive_video']);
        $key = 'learning_video.'.$participant->id.'.'.$activity->id;
        if ($activity->type === 'interactive_video' && $request->has('question_index')) {
            return $this->answerInteractiveVideo($request, $activity, $key);
        }
        $watch = $request->session()->get($key);
        abort_unless($watch && $watch['source'] === ($activity->path ?? $activity->video_url)
            && now()->timestamp - $watch['started'] >= ceil($watch['duration']), 422, 'Tonton video sampai selesai.');
        DB::transaction(function () use ($request, $training, $activity, $participant, $key) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->findOrFail($activity->id);
            abort_unless($room->learning_published && $item->completionMode() === 'auto'
                && $item->isAvailableOn(today('Asia/Jakarta')->toDateString())
                && ($item->path ?? $item->video_url) === ($activity->path ?? $activity->video_url), 403);
            $entry = $item->progress()->firstOrNew(['participant_id' => $participant->id]);
            if ($item->type === 'interactive_video') {
                $answers = $this->assertInteractiveVideoComplete($request, $item, $key);
                $entry->result = ['video_answers' => $answers];
            }
            $entry->markAutomaticCompletion();
            $entry->save();
        });
        $request->session()->forget($key);
        if ($request->expectsJson()) {
            return response()->json(['completed' => true]);
        }
        return back()->with('success', 'Aktivitas ditandai selesai.');
    }

    public function startVideo(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['video', 'interactive_video']);
        abort_unless($activity->completionMode() === 'auto', 403);
        if ($activity->type === 'interactive_video') {
            return $this->beginInteractiveVideo($request, $activity, 'learning_video.'.$participant->id.'.'.$activity->id);
        }
        if ($activity->path) {
            $disk = Storage::disk('local');
            abort_unless($disk->exists($activity->path), 404);
            $duration = Mp4Duration::seconds($disk->path($activity->path));
        } else {
            abort_unless($activity->video_url, 404);
            $duration = (float) $request->validate(['duration' => ['required', 'numeric', 'gt:0', 'max:43200']])['duration'];
        }
        abort_unless($duration, 422, 'Durasi video tidak dapat dibaca.');
        $request->session()->put('learning_video.'.$participant->id.'.'.$activity->id, [
            'source' => $activity->path ?? $activity->video_url, 'started' => now()->timestamp, 'duration' => $duration,
        ]);

        return response()->json(['started' => true]);
    }

    private function beginInteractiveVideo(Request $request, LearningActivity $activity, string $key)
    {
        $duration = (float) $request->validate(['duration' => ['required', 'numeric', 'gt:0', 'max:43200']])['duration'];
        $questions = $activity->quiz['questions'] ?? [];
        abort_unless($activity->video_url && $questions && max(array_column($questions, 'time')) < $duration, 422,
            'Ada pertanyaan yang waktunya berada di luar durasi video. Hubungi pengelola kelas.');
        $request->session()->put($key, [
            'source' => $activity->video_url,
            'configuration' => hash('sha256', json_encode($activity->quiz, JSON_THROW_ON_ERROR)),
            'started' => now()->timestamp,
            'duration' => $duration,
            'answers' => [],
        ]);

        return response()->json(['started' => true]);
    }

    private function answerInteractiveVideo(Request $request, LearningActivity $activity, string $key)
    {
        $data = $request->validate([
            'question_index' => ['required', 'integer', 'min:0'],
            'answer' => ['required', 'integer', 'min:0'],
        ]);
        $watch = $this->interactiveVideoSession($request, $activity, $key);
        $index = (int) $data['question_index'];
        $question = $activity->quiz['questions'][$index] ?? null;
        abort_unless($question && $index <= count($watch['answers'])
            && now()->timestamp - $watch['started'] + 1 >= $question['time'], 422, 'Putar video sampai pertanyaan muncul.');
        abort_unless(isset($question['options'][$data['answer']]), 422, 'Pilihan jawaban tidak tersedia.');
        if ((int) $data['answer'] !== $question['correct']) {
            return response()->json(['correct' => false]);
        }

        $watch['answers'][$index] = (int) $data['answer'];
        $request->session()->put($key, $watch);

        return response()->json(['correct' => true]);
    }

    private function assertInteractiveVideoComplete(Request $request, LearningActivity $activity, string $key): array
    {
        $watch = $this->interactiveVideoSession($request, $activity, $key);
        abort_unless(count($watch['answers']) === count($activity->quiz['questions'] ?? [])
            && now()->timestamp - $watch['started'] >= ceil($watch['duration']), 422,
            'Tonton video sampai selesai dan jawab semua pertanyaan dengan benar.');

        return $watch['answers'];
    }

    private function interactiveVideoSession(Request $request, LearningActivity $activity, string $key): array
    {
        $watch = $request->session()->get($key);
        abort_unless($watch && ($watch['source'] ?? null) === $activity->video_url
            && ($watch['configuration'] ?? null) === hash('sha256', json_encode($activity->quiz, JSON_THROW_ON_ERROR)),
            422, 'Putar ulang video untuk memulai sesi baru.');

        return $watch;
    }

    public function downloadMaterial(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['file']);
        abort_unless($activity->path && Storage::disk('local')->exists($activity->path), 404);
        $file = Storage::disk('local')->readStream($activity->path);
        abort_unless(is_resource($file), 404);
        return response()->streamDownload(function () use ($file, $training, $activity, $participant) {
            try {
                if (fpassthru($file) !== false && !connection_aborted()) {
                    DB::transaction(function () use ($training, $activity, $participant) {
                        $room = Training::lockForUpdate()->find($training->id);
                        if (!$room?->learning_published) return;
                        $current = $this->activities($room)->find($activity->id);
                        if ($current && $current->path === $activity->path
                            && $current->isAvailableOn(today('Asia/Jakarta')->toDateString())) {
                            $entry = $current->progress()->firstOrNew(['participant_id' => $participant->id]);
                            $entry->markAutomaticCompletion();
                            $entry->save();
                        }
                    });
                }
            } finally {
                fclose($file);
            }
        }, $activity->filename, ['Cache-Control' => 'private, no-store']);
    }

    private function validateAssignmentUpload(Request $request, LearningActivity $activity)
    {
        $isProject = $activity->type === 'mini_project';
        $formats = $isProject ? 'mimes:pdf' : 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip,txt,jpg,jpeg,png';
        return $request->validate(['submission' => ['required', 'file', $formats, 'max:20480']])['submission'];
    }

    public function assignment(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['assignment', 'mini_project']);
        $isProject = $activity->type === 'mini_project';
        $file = $this->validateAssignmentUpload($request, $activity);
        $path = $file->store('learning/submissions', 'local');
        abort_unless($path, 500);
        try {
            DB::transaction(function () use ($training, $activity, $participant, $file, $path) {
                $room = Training::lockForUpdate()->findOrFail($training->id);
                abort_unless($room->learning_published, 403);
                $locked = LearningActivity::lockForUpdate()->findOrFail($activity->id);
                $this->belongsToTraining($room, $locked, ['assignment', 'mini_project']);
                abort_unless($locked->isAvailableOn(today('Asia/Jakarta')->toDateString()), 403);
                $existing = $locked->progress()->firstOrNew(['participant_id' => $participant->id]);
                $reset = $existing->submission_reset;
                $reopened = ($reset['status'] ?? null) === 'approved';
                abort_if(filled($existing->path), 403, 'Berkas sudah dikirim. Pengelola pelatihan dapat membuka unggahan ulang.');
                abort_if(!$reopened && $locked->due_at?->isPast(), 403, 'Tenggat pengumpulan sudah lewat.');
                if ($reopened) {
                    $existing->submission_reset = array_replace($reset, ['status' => 'used']);
                }
                $existing->markAutomaticCompletion();
                $existing->fill(['path' => $path, 'filename' => $file->getClientOriginalName(), 'result' => null])->save();
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        return back()->with('success', $isProject ? 'Laporan Mini Project berhasil dikirim.' : 'Penugasan berhasil dikirim.');
    }

    public function resetSubmission(Request $request, Training $training, LearningActivity $activity, int $submission)
    {
        $this->managerActivity($request, $training, $activity, ['assignment', 'mini_project']);
        $version = $request->validate(['submission_version' => 'required|string|size:64'])['submission_version'];
        $path = DB::transaction(function () use ($request, $training, $activity, $submission, $version) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->lockForUpdate()->findOrFail($activity->id);
            $this->managerActivity($request, $room, $item, ['assignment', 'mini_project']);
            $entry = $item->progress()->whereKey($submission)->whereNotNull('path')
                ->whereHas('participant', fn ($query) => $query->where('training_id', $room->id)->where('registration_status', 'approved'))
                ->lockForUpdate()->firstOrFail();
            if (!hash_equals(hash('sha256', $entry->path), $version)) {
                throw ValidationException::withMessages(['submission_version' => 'Berkas sudah berubah. Periksa unggahan terbaru sebelum melakukan reset.']);
            }
            $path = $entry->path;
            $entry->fill([
                'submission_reset' => ['status' => 'approved', 'reset_at' => now()->toISOString(), 'reset_by' => $request->user()->id],
                'path' => null, 'filename' => null, 'result' => null, 'summary_scores' => null,
                'automatic_checked' => false, 'manual_checked' => false,
                'automatic_completed_at' => null, 'manual_completed_at' => null,
            ]);
            LearningProgress::withoutTimestamps(fn () => $entry->save());

            return $path;
        });
        Storage::disk('local')->delete($path);

        return back()->with('success', 'Pengumpulan direset. Peserta dapat mengunggah ulang.');
    }

    private function coachingGroup(LearningActivity $activity, Participant $participant): ?LearningProjectGroup
    {
        abort_unless((int) $participant->training_id === (int) $activity->training_id
            && $participant->registration_status === 'approved', 404);

        return $activity->projectGroups->first(fn ($group) => in_array($participant->id, $group->participant_ids, true));
    }

    private function validateCoachingReport(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today('Asia/Jakarta')->toDateString()],
            'summary' => ['required', 'string', 'min:150', 'max:10000'],
            'evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['summary.min' => 'Rangkuman coaching minimal 150 karakter.']);
    }

    public function submitCoaching(Request $request, Training $training, LearningActivity $activity, int $meeting)
    {
        $participant = $this->access($request, $training, $activity, ['coaching']);
        $data = $this->validateCoachingReport($request);
        $path = $request->file('evidence')->store('learning/coaching', 'local');
        abort_unless($path, 500);
        try {
            $oldPath = DB::transaction(function () use ($training, $activity, $participant, $meeting, $data, $path) {
                $room = Training::lockForUpdate()->findOrFail($training->id);
                $current = $this->activities($training)->lockForUpdate()->findOrFail($activity->id);
                abort_unless($room->learning_published && $current->isAvailableOn(today('Asia/Jakarta')->toDateString()), 403);
                abort_unless($this->coachingGroup($current, $participant), 403, 'Pembagian coach belum tersedia.');
                abort_unless(isset($current->coaching_dates[$meeting - 1]) && $meeting > 0, 404);
                $entry = $current->progress()->firstOrNew(['participant_id' => $participant->id]);
                $reports = $entry->result['meetings'] ?? [];
                for ($previous = 1; $previous < $meeting; $previous++) {
                    abort_unless(($reports[$previous]['status'] ?? null) === 'approved', 403, 'Selesaikan pertemuan sebelumnya terlebih dahulu.');
                }
                if ($meeting > 1 && $data['date'] < $reports[$meeting - 1]['date']) {
                    throw ValidationException::withMessages(['date' => 'Tanggal coaching harus sama atau setelah pertemuan sebelumnya.']);
                }
                $old = $reports[$meeting] ?? [];
                abort_if(in_array($old['status'] ?? null, ['pending', 'approved'], true), 409, 'Laporan sudah dikirim.');
                $reports[$meeting] = ['date' => $data['date'], 'summary' => $data['summary'],
                    'evidence' => $path, 'status' => $current->requiresCoachingApproval() ? 'pending' : 'approved',
                    'approval_skipped' => !$current->requiresCoachingApproval(), 'submitted_at' => now()->toDateTimeString()];
                $entry->result = ['meetings' => $reports];
                $entry->automatic_checked = false;
                $entry->automatic_completed_at = null;
                if ($current->coachingComplete($reports)) {
                    $entry->markAutomaticCompletion();
                }
                $entry->save();

                return $old['evidence'] ?? null;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($oldPath) Storage::disk('local')->delete($oldPath);

        return to_route('participant.learning.room', $training)->withFragment('aktivitas-'.$activity->id)
            ->with('success', $activity->refresh()->requiresCoachingApproval()
                ? 'Laporan coaching terkirim. Menunggu persetujuan coach.' : 'Laporan coaching terkirim dan pertemuan selesai.');
    }

    public function exportCoaching(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['coaching']);

        return Excel::download(new \App\Exports\CoachingResultsExport($training, $activity),
            'hasil-coaching-'.$training->id.'-'.$activity->id.'.xlsx');
    }

    public function coachingReport(Request $request, Training $training, LearningActivity $activity)
    {
        $coachView = $request->routeIs('pengajar.coaching.*');
        if ($coachView) {
            $this->belongsToTraining($training, $activity, ['coaching']);
            abort_unless($request->user()->canAccessNarasumberPortal(), 403);
            $groups = $activity->projectGroups()->where('grader_user_id', $request->user()->id)->with('grader')->get();
            abort_if($groups->isEmpty(), 403);
        } else {
            $this->managerActivity($request, $training, $activity, ['coaching']);
            $groups = $activity->projectGroups()->with('grader')->get();
        }
        $members = $groups->flatMap->participant_ids->unique();
        $participants = $training->participants()->where('registration_status', 'approved')
            ->when($coachView, fn ($query) => $query->whereIn('id', $members))->orderBy('name')->paginate(20);
        $entries = $activity->progress()->whereIn('participant_id', $participants->pluck('id'))->get()->keyBy('participant_id');
        $groupByParticipant = [];
        foreach ($groups as $group) {
            foreach ($group->participant_ids as $id) $groupByParticipant[$id] = $group;
        }

        return view('learning.coaching-report', compact('training', 'activity', 'coachView', 'participants', 'entries', 'groupByParticipant'));
    }

    public function reviewCoaching(Request $request, Training $training, LearningActivity $activity, Participant $participant, int $meeting)
    {
        $this->belongsToTraining($training, $activity, ['coaching']);
        abort_unless($request->user()->canAccessNarasumberPortal(), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['required_if:decision,rejected', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $training, $activity, $participant, $meeting, $data) {
            Training::lockForUpdate()->findOrFail($training->id);
            $current = $this->activities($training)->lockForUpdate()->findOrFail($activity->id);
            abort_unless($current->requiresCoachingApproval(), 409, 'Aktivitas ini tidak memerlukan persetujuan coach.');
            abort_unless((int) $this->coachingGroup($current, $participant)?->grader_user_id === (int) $request->user()->id, 403);
            abort_unless($meeting > 0 && isset($current->coaching_dates[$meeting - 1]), 404);
            $entry = $current->progress()->where('participant_id', $participant->id)->firstOrFail();
            $reports = $entry->result['meetings'] ?? [];
            abort_unless(($reports[$meeting]['status'] ?? null) === 'pending', 409, 'Laporan sudah diperiksa atau belum dikirim.');
            $reports[$meeting]['status'] = $data['decision'];
            $reports[$meeting]['note'] = $data['note'] ?? null;
            $reports[$meeting]['reviewed_at'] = now()->toDateTimeString();
            $reports[$meeting]['reviewed_by'] = $request->user()->id;
            $entry->result = ['meetings' => $reports];
            if ($current->coachingComplete($reports)) {
                $entry->markAutomaticCompletion();
            }
            $entry->save();
        });

        return back()->with('success', 'Konfirmasi coaching berhasil disimpan.');
    }

    public function coachingEvidence(Request $request, Training $training, LearningActivity $activity, Participant $participant, int $meeting)
    {
        $this->belongsToTraining($training, $activity, ['coaching']);
        $group = $this->coachingGroup($activity, $participant);
        if ($request->routeIs('participant.learning.*')) {
            abort_unless((int) $this->participant($request, $training)->id === (int) $participant->id, 403);
        } elseif ($request->routeIs('pengajar.coaching.*')) {
            abort_unless($request->user()->canAccessNarasumberPortal()
                && (int) $group?->grader_user_id === (int) $request->user()->id, 403);
        } else {
            $this->manager($request, $training);
        }
        $entry = $activity->progress()->where('participant_id', $participant->id)->firstOrFail();
        $path = $entry->result['meetings'][$meeting]['evidence'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'bukti-coaching-'.$meeting.'.'.pathinfo($path, PATHINFO_EXTENSION),
            ['Cache-Control' => 'private, no-store']);
    }

    public function submissions(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['assignment', 'quiz', 'mini_project']);
        if ($activity->type === 'mini_project') {
            return $this->projectRoster($request, $training, $activity);
        }
        $submissions = $activity->progress()->when($activity->type === 'assignment', fn ($query) => $query->whereNotNull('path'))
            ->with('participant')->latest()->paginate(20);
        return view('learning.submissions', compact('training', 'activity', 'submissions'));
    }

    public function teacherAssessments(Request $request)
    {
        abort_unless($request->user()->canAccessNarasumberPortal(), 403);
        $teacherId = $request->user()->id;
        $assignments = LearningActivity::where(fn ($query) => $query->where('type', 'assignment')->where('grader_user_id', $teacherId))
            ->orWhere(fn ($query) => $query->where('type', 'mini_project')->whereHas(
                'projectGroups', fn ($groups) => $groups->where('grader_user_id', $teacherId)
            ))->with('training')->latest('id')->paginate(20);

        return view('learning.teacher-assessments', compact('assignments'));
    }

    public function teacherAssignment(Request $request, Training $training, LearningActivity $activity)
    {
        if ($activity->type === 'mini_project') {
            return $this->projectRoster($request, $training, $activity);
        }
        $this->authorizeAssignmentReview($request, $training, $activity);
        $approved = $training->participants()->where('registration_status', 'approved');
        $participants = (clone $approved)->orderBy('name')->orderBy('id')->paginate(20);
        $uploaded = $activity->progress()->whereNotNull('path')
            ->whereIn('participant_id', (clone $approved)->select('participants.id'));
        $uploadedCount = (clone $uploaded)->count();
        $pendingCount = (clone $uploaded)->whereNull('result->score')->count();
        $notUploadedCount = $participants->total() - $uploadedCount;
        $submissions = $uploaded->whereIn('participant_id', $participants->getCollection()->modelKeys())
            ->get()->keyBy('participant_id');

        return view('learning.teacher-assignment', compact(
            'training', 'activity', 'participants', 'submissions', 'uploadedCount', 'notUploadedCount', 'pendingCount'
        ));
    }

    private function projectRoster(Request $request, Training $training, LearningActivity $activity)
    {
        $this->belongsToTraining($training, $activity, ['mini_project']);
        $isEvaluator = $request->routeIs('pengajar.assessments.*');
        $groups = $activity->projectGroups()->with('grader')
            ->when($isEvaluator, fn ($query) => $query->where('grader_user_id', $request->user()->id))->get();
        if ($isEvaluator) abort_unless($request->user()->canAccessNarasumberPortal() && $groups->isNotEmpty(), 403);
        $ids = $groups->flatMap->participant_ids;
        if (!$isEvaluator) {
            $ungrouped = $training->participants()->where('registration_status', 'approved')->whereNotIn('id', $ids)
                ->whereIn('id', $activity->progress()->whereNotNull('path')->select('participant_id'))->pluck('id');
            if ($ungrouped->isNotEmpty()) {
                $groups->push((new LearningProjectGroup([
                    'name' => 'Laporan Tanpa Kelompok',
                    'participant_ids' => $ungrouped->all(),
                ]))->setRelation('grader', null));
                $ids = $ids->concat($ungrouped);
            }
        }
        $members = $training->participants()->where('registration_status', 'approved')->whereIn('id', $ids)
            ->orderBy('name')->get()->keyBy('id');
        $results = $activity->progress()->whereIn('participant_id', $members->keys())->get()->keyBy('participant_id');

        return view('learning.project-roster', compact('training', 'activity', 'groups', 'members', 'results', 'isEvaluator'));
    }

    private function projectGroupForEvaluator(Request $request, Training $training, LearningActivity $activity, Participant $participant)
    {
        $this->belongsToTraining($training, $activity, ['mini_project']);
        abort_unless($request->user()->canAccessNarasumberPortal(), 403);
        abort_unless((int) $participant->training_id === (int) $training->id && $participant->registration_status === 'approved', 404);
        $group = $activity->projectGroups()->where('grader_user_id', $request->user()->id)->get()
            ->first(fn ($group) => in_array($participant->id, $group->participant_ids, true));
        abort_unless($group, 403);

        return $group;
    }

    public function projectEvaluation(Request $request, Training $training, LearningActivity $activity, Participant $participant)
    {
        $group = $this->projectGroupForEvaluator($request, $training, $activity, $participant);
        $report = $activity->progress()->where('participant_id', $participant->id)->first();
        $evaluation = $report?->result ?? [];
        $rubric = config('mini-project-rubric');

        return view('learning.project-evaluation', compact('training', 'activity', 'participant', 'group', 'report', 'evaluation', 'rubric'));
    }

    public function previewProjectReport(Request $request, Training $training, LearningActivity $activity, Participant $participant)
    {
        if ($request->routeIs('pengajar.assessments.*')) {
            $this->projectGroupForEvaluator($request, $training, $activity, $participant);
        } else {
            $this->managerActivity($request, $training, $activity, ['mini_project']);
            abort_unless((int) $participant->training_id === (int) $training->id && $participant->registration_status === 'approved', 404);
        }

        $report = $activity->progress()->where('participant_id', $participant->id)->whereNotNull('path')->firstOrFail();

        return $this->inlineSubmission($report);
    }

    public function saveProjectEvaluation(Request $request, Training $training, LearningActivity $activity, Participant $participant)
    {
        $this->projectGroupForEvaluator($request, $training, $activity, $participant);
        $rubric = collect(config('mini-project-rubric'))->collapse();
        $rules = [
            'report_version' => ['required', 'string', 'size:64'],
            'field_study' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'mastery' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'scores' => ['required', 'array', 'size:'.$rubric->count()],
            'project_title' => ['required', 'string', 'max:255'],
            'project_location' => ['nullable', 'string', 'max:255'],
            'ndh' => ['nullable', 'string', 'max:30'],
            'evaluated_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'strengths' => ['nullable', 'string', 'max:5000'],
            'improvements' => ['nullable', 'string', 'max:5000'],
            'application' => ['nullable', 'string', 'max:5000'],
            'recommendation' => ['required', Rule::in(['achieved', 'revise'])],
            'follow_up' => ['nullable', 'string', 'max:5000'],
        ];
        foreach ($rubric->keys() as $index) {
            $rules['scores.'.$index] = ['required', 'numeric', 'decimal:0,2', 'between:0,100'];
        }
        $data = $request->validate($rules, [], ['scores.*' => 'skor indikator', 'field_study' => 'nilai Presentasi Studi Lapang', 'mastery' => 'nilai Penguasaan Materi']);
        $data['score'] = round($rubric->map(fn ($indicator, $index) => (float) $data['scores'][$index] * $indicator[2])->sum() / 100, 2);
        DB::transaction(function () use ($request, $training, $activity, $participant, $data) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->findOrFail($activity->id);
            $this->projectGroupForEvaluator($request, $room, $item, $participant->fresh() ?? abort(404));
            $entry = $item->progress()->where('participant_id', $participant->id)->first();
            if (!$entry?->path || !hash_equals(hash('sha256', $entry->path), $data['report_version'])) {
                throw ValidationException::withMessages(['report_version' => 'Periksa laporan terbaru sebelum menyimpan penilaian.']);
            }
            if (!$entry->automatic_checked) $entry->automatic_completed_at ??= $entry->updated_at;
            $entry->markAutomaticCompletion();
            $entry->result = collect($data)->except(['report_version', 'field_study', 'mastery'])->all() + ['evaluator_id' => $request->user()->id];
            $entry->summary_scores = array_replace($entry->summary_scores ?? [], [
                'field_study' => (float) $data['field_study'],
                'mastery' => (float) $data['mastery'],
            ]);
            $entry->save();
        });

        return to_route('pengajar.assessments.show', [$training, $activity])->with('success', 'Nilai Mini Project berhasil disimpan.');
    }

    private function authorizeAssignmentReview(Request $request, Training $training, LearningActivity $activity): void
    {
        $this->belongsToTraining($training, $activity, ['assignment']);
        if ($request->routeIs('pengajar.assessments.*')) {
            $user = $request->user();
            abort_unless($user->canAccessNarasumberPortal() && (int) $activity->grader_user_id === (int) $user->id, 403);
            return;
        }

        $this->manager($request, $training);
    }

    private function assignmentSubmission(Request $request, LearningActivity $activity, int $submission)
    {
        return $activity->progress()->whereNotNull('path')
            ->when($request->routeIs('pengajar.assessments.*'), fn ($query) => $query->whereHas(
                'participant', fn ($participant) => $participant->where('registration_status', 'approved')
                    ->where('training_id', $activity->training_id)
            ))->whereKey($submission);
    }

    public function gradeAssignment(Request $request, Training $training, LearningActivity $activity, int $submission)
    {
        $this->authorizeAssignmentReview($request, $training, $activity);
        $data = $request->validate([
            'score' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'submission_version' => ['required', 'string', 'size:64'],
        ], [
            'score.required' => 'Isi nilai tugas terlebih dahulu.',
            'score.*' => 'Masukkan nilai antara 0 dan 100 dengan maksimal dua angka desimal.',
        ]);

        DB::transaction(function () use ($request, $training, $activity, $submission, $data) {
            $locked = $this->activities($training)->lockForUpdate()->findOrFail($activity->id);
            $this->authorizeAssignmentReview($request, $training, $locked);
            $entry = $this->assignmentSubmission($request, $locked, $submission)->lockForUpdate()->firstOrFail();
            if (!hash_equals(hash('sha256', $entry->path), $data['submission_version'])) {
                throw ValidationException::withMessages(['score' => 'Peserta telah mengganti berkas. Periksa berkas terbaru sebelum memberi nilai.']);
            }
            LearningProgress::withoutTimestamps(fn () => $entry->update([
                'result' => ['score' => (float) $data['score']],
            ]));
        });

        return back()->with('success', 'Nilai tugas berhasil disimpan.');
    }

    public function previewSubmission(Request $request, Training $training, LearningActivity $activity, int $submission)
    {
        $this->authorizeAssignmentReview($request, $training, $activity);
        $entry = $this->assignmentSubmission($request, $activity, $submission)->firstOrFail();
        return $this->inlineSubmission($entry);
    }

    private function inlineSubmission(LearningProgress $entry)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($entry->path), 404);

        $mime = $disk->mimeType($entry->path);
        abort_unless(in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'text/plain'], true), 415,
            'Pratinjau tersedia untuk PDF, JPG, PNG, dan TXT.');

        $response = response()->file($disk->path($entry->path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setContentDisposition('inline', $entry->filename, 'jawaban');
        return $response;
    }

    public function downloadSubmission(Request $request, Training $training, LearningActivity $activity, int $submission)
    {
        $this->authorizeAssignmentReview($request, $training, $activity);
        $entry = $this->assignmentSubmission($request, $activity, $submission)->firstOrFail();
        abort_unless($entry->path && Storage::disk('local')->exists($entry->path), 404);
        return Storage::disk('local')->download($entry->path, $entry->filename);
    }

    public function videoQuestions(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['interactive_video']);
        $questions = $activity->quiz['questions'] ?? [];
        $editable = !$activity->progress()->exists();

        return view('learning.interactive-video-settings', compact('training', 'activity', 'questions', 'editable'));
    }

    public function saveVideoQuestion(Request $request, Training $training, LearningActivity $activity, ?int $time = null)
    {
        $this->managerActivity($request, $training, $activity, ['interactive_video']);
        $options = $request->input('options');
        $data = $request->validate([
            'minute' => ['required', 'integer', 'between:0,719'],
            'second' => ['required', 'integer', 'between:0,59'],
            'prompt' => ['required', 'string', 'max:1000'],
            'options' => ['required', 'array', 'list', 'min:2', 'max:'.LearningActivity::MAX_VIDEO_ANSWER_OPTIONS],
            'options.*' => ['required', 'string', 'max:255'],
            'correct' => ['required', 'integer', Rule::in(is_array($options) ? array_keys($options) : [])],
            'revision' => ['required', 'integer', 'min:1'],
        ], [
            'options.min' => 'Isi minimal dua pilihan jawaban.',
            'correct.in' => 'Pilih kunci dari pilihan jawaban yang tersedia.',
        ]);
        $position = (int) $data['minute'] * 60 + (int) $data['second'];
        if ($position === 0) {
            throw ValidationException::withMessages(['second' => 'Letakkan pertanyaan setelah 00:00.']);
        }

        return $this->updateVideoQuestions($training, $activity, (int) $data['revision'], function ($questions) use ($data, $time, $position) {
            abort_if($time !== null && !$questions->has($time), 404);
            if ($position !== $time && $questions->has($position)) {
                throw ValidationException::withMessages(['second' => 'Sudah ada pertanyaan pada waktu ini.']);
            }
            if ($time !== null) {
                $questions->forget($time);
            }

            return $questions->put($position, [
                'time' => $position,
                'prompt' => $data['prompt'],
                'options' => $data['options'],
                'correct' => (int) $data['correct'],
            ]);
        });
    }

    public function deleteVideoQuestion(Request $request, Training $training, LearningActivity $activity, int $time)
    {
        $this->managerActivity($request, $training, $activity, ['interactive_video']);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);

        return $this->updateVideoQuestions($training, $activity, (int) $data['revision'], function ($questions) use ($time) {
            abort_unless($questions->has($time), 404);

            return $questions->forget($time);
        });
    }

    private function updateVideoQuestions(Training $training, LearningActivity $activity, int $revision, callable $change)
    {
        DB::transaction(function () use ($training, $activity, $revision, $change) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $video = $this->activities($room)->where('type', 'interactive_video')->lockForUpdate()->findOrFail($activity->id);
            if ($video->progress()->exists() || (int) $video->revision !== $revision) {
                throw ValidationException::withMessages(['question' => 'Pertanyaan sudah berubah atau ada progres peserta. Muat ulang halaman sebelum melanjutkan.']);
            }
            $questions = $change(collect($video->quiz['questions'] ?? [])->keyBy('time'));
            if ($questions->count() > 30 || ($questions->count() < LearningActivity::MIN_VIDEO_QUESTIONS && $room->learning_published)) {
                throw ValidationException::withMessages(['question' => 'Video Interactive berisi maksimal 30 pertanyaan dan minimal satu pertanyaan saat kelas aktif.']);
            }
            $video->update([
                'quiz' => ['questions' => $questions->sortKeys(SORT_NUMERIC)->values()->all()],
                'revision' => $video->revision + 1,
            ]);
        });

        return to_route($training->classroomRoute('video.questions'), [$training, $activity])
            ->with('success', 'Pertanyaan video berhasil diperbarui.');
    }

    public function quizSettings(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);
        $questions = $activity->quiz['questions'] ?? [];
        $editable = !$activity->progress()->exists();
        return view('learning.quiz-settings', compact('training', 'activity', 'questions', 'editable'));
    }

    public function template(Request $request, Training $training, LearningActivity $activity, QuizQuestions $questions)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);
        return $questions->template('template-soal-ruang-belajar.xlsx');
    }

    public function import(Request $request, Training $training, LearningActivity $activity, QuizQuestions $questions)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);
        $file = $request->validate(['question_file' => ['required', 'file', 'mimes:xlsx', 'max:2048']])['question_file'];
        $items = $questions->read($file->getPathname());
        return $this->updateQuiz($training, $activity, function ($quiz) use ($items) {
            $quiz['questions'] = [...($quiz['questions'] ?? []), ...$items];
            return $quiz;
        });
    }

    public function saveQuestion(Request $request, Training $training, LearningActivity $activity, ?string $question = null)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);
        $item = app(QuizQuestions::class)->questionItem($request->all(), $question);
        return $this->updateQuiz($training, $activity, function ($quiz) use ($item, $question) {
            $questions = collect($quiz['questions'] ?? [])->keyBy('id');
            abort_if($question && !$questions->has($question), 404);
            $quiz['questions'] = $questions->put($item['id'], $item)->values()->all();
            return $quiz;
        });
    }

    public function deleteQuestion(Request $request, Training $training, LearningActivity $activity, string $question)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);
        return $this->updateQuiz($training, $activity, function ($quiz) use ($question) {
            $questions = collect($quiz['questions'] ?? [])->keyBy('id');
            abort_unless($questions->has($question), 404);
            $quiz['questions'] = $questions->forget($question)->values()->all();
            return $quiz;
        });
    }

    public function saveQuizSettings(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);
        $data = $request->validate([
            'pass_score' => 'sometimes|required|integer|between:0,100',
            'shuffle_questions' => 'sometimes|required|boolean', 'shuffle_answers' => 'sometimes|required|boolean', 'shuffle_groups' => 'sometimes|required|boolean',
            'unlimited_attempts' => 'required|boolean',
            'attempt_limit' => [Rule::requiredIf(!$request->boolean('unlimited_attempts')), 'nullable', 'integer', 'min:1'],
            'grade_method' => ['required', Rule::in(array_keys(LearningActivity::QUIZ_GRADES))],
        ]);
        return $this->updateQuiz($training, $activity, function ($quiz, $hasAttempts) use ($data) {
            if ($hasAttempts) {
                foreach (['pass_score', 'shuffle_questions', 'shuffle_answers', 'shuffle_groups'] as $key) {
                    unset($data[$key]);
                }
            }
            if ($data['unlimited_attempts']) {
                unset($data['attempt_limit']);
            }
            return array_replace($quiz, $data);
        }, allowAttemptSettings: true);
    }

    private function updateQuiz(Training $training, LearningActivity $activity, callable $update, bool $allowAttemptSettings = false)
    {
        DB::transaction(function () use ($training, $activity, $update, $allowAttemptSettings) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $quiz = LearningActivity::lockForUpdate()->findOrFail($activity->id);
            $hasAttempts = $quiz->progress()->exists();
            if ($hasAttempts && !$allowAttemptSettings) {
                throw ValidationException::withMessages(['quiz' => 'Kuis terkunci karena sudah ada jawaban peserta.']);
            }
            $settings = $update($quiz->quiz ?? [], $hasAttempts);
            if (count($settings['questions'] ?? []) > TrainingFinalQuiz::MAX_QUESTIONS) {
                throw ValidationException::withMessages(['quiz' => 'Maksimal 100 soal per kuis.']);
            }
            if ($room->learning_published && empty($settings['questions'])) {
                throw ValidationException::withMessages(['quiz' => 'Kuis yang diterbitkan harus memiliki minimal satu soal.']);
            }
            $quiz->update(['quiz' => $settings, 'revision' => $quiz->revision + 1]);
        });
        return to_route($training->classroomRoute('quiz.settings'), [$training, $activity])->with('success', 'Kuis berhasil diperbarui.');
    }

    public function quiz(Request $request, Training $training, LearningActivity $activity)
    {
        return $this->renderQuiz($request, $training, $activity, $this->access($request, $training, $activity, ['quiz']));
    }

    public function previewQuiz(Request $request, Training $training, LearningActivity $activity)
    {
        $this->managerActivity($request, $training, $activity, ['quiz']);

        return $this->renderQuiz($request, $training, $activity, null);
    }

    private function renderQuiz(Request $request, Training $training, LearningActivity $activity, ?Participant $participant)
    {
        $preview = $participant === null;
        $quiz = new TrainingFinalQuiz(['pass_score' => 70, ...($activity->quiz ?? []), 'revision' => $activity->revision]);
        $quiz->id = 'learning-'.$activity->id;
        $questions = $quiz->questionsForParticipant($quiz->questions ?? [], $participant?->id ?? 0);
        abort_if(!$preview && !$questions, 404);
        $simulate = $preview && $request->user()->canManageTraining($training);
        $result = $preview ? $this->previewProgress($request, $training)->get($activity->id) : $activity->progress()->where('participant_id', $participant->id)->first();
        $attemptCount = $result ? count($result->quizScores()) : 0;
        $limit = $activity->quizAttemptLimit();
        $canRetry = $limit === null || $attemptCount < $limit;
        $retrying = $result && $canRetry && $request->boolean('ulang');
        $attempt = $result && !$retrying ? new TrainingFinalQuizAttempt($result->result) : null;
        $gradeMethod = $activity->quiz['grade_method'] ?? 'highest';
        return view('learning.quiz', [
            'training' => $training, 'activity' => $activity, 'quiz' => $quiz, 'questions' => $questions,
            'attempt' => $attempt, 'finalScore' => $attempt ? (float) $attempt->score : null,
            'attemptCount' => $attemptCount, 'attemptLimit' => $limit, 'canRetry' => $canRetry,
            'learningAttemptNumber' => $attemptCount + 1,
            'grade' => $result?->quizGrade($gradeMethod), 'gradeLabel' => LearningActivity::QUIZ_GRADES[$gradeMethod],
            'preview' => $preview, 'simulate' => $simulate, 'scheduleMessage' => $questions ? null : 'Soal kuis belum ditambahkan.',
            'submitUrl' => $preview ? route($training->classroomRoute('preview.complete'), [$training, $activity])
                : route('participant.learning.quiz.submit', [$training, $activity]),
        ]);
    }

    private function validateQuizAnswers(Request $request, LearningActivity $activity, array $questions): array
    {
        abort_if(!$questions, 404);
        $rules = ['revision' => 'required|integer', 'attempt_number' => 'sometimes|required|integer|min:1', 'answers' => 'required|array|size:'.count($questions)];
        foreach ($questions as $question) {
            $rules['answers.'.$question['id']] = 'required|integer|between:0,'.(count($question['options']) - 1);
        }
        $data = $request->validate($rules);
        if ((int) $data['revision'] !== $activity->revision) {
            throw ValidationException::withMessages(['revision' => 'Soal telah diperbarui. Muat ulang halaman kuis.']);
        }
        return $data;
    }

    public function submitQuiz(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['quiz']);
        DB::transaction(function () use ($request, $training, $activity, $participant) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            abort_unless($room->learning_published, 403);
            $locked = LearningActivity::lockForUpdate()->findOrFail($activity->id);
            abort_unless($locked->isAvailableOn(today('Asia/Jakarta')->toDateString()), 403);
            $entry = $locked->progress()->firstOrNew(['participant_id' => $participant->id]);
            $scores = $entry->exists ? $entry->quizScores() : [];
            $limit = $locked->quizAttemptLimit();
            $questions = $locked->quiz['questions'] ?? [];
            $data = $this->validateQuizAnswers($request, $locked, $questions);
            $attemptNumber = (int) ($data['attempt_number'] ?? 1);
            if ($attemptNumber <= count($scores)) return;
            abort_if($limit !== null && count($scores) >= $limit, 403, 'Batas percobaan kuis sudah tercapai.');
            abort_unless($attemptNumber === count($scores) + 1, 409);
            $correct = collect($questions)->filter(fn ($question) => (int) $data['answers'][$question['id']] === $question['correct'])->count();
            $score = round(100 * $correct / count($questions), 2);
            $entry->markAutomaticCompletion();
            $entry->fill(['result' => [
                'score' => $score, 'scores' => [...$scores, $score], 'pass_score' => $locked->quiz['pass_score'] ?? 70,
                'correct_count' => $correct, 'questions_count' => count($questions), 'answers' => $data['answers'],
            ]])->save();
        });
        return to_route('participant.learning.quiz', [$training, $activity]);
    }

    private function sections(Training $training)
    {
        return $this->activities($training)->where('type', 'section')->with('children')->orderBy('position')->orderBy('id')->get();
    }

    private function linkSection(Training $training): LearningActivity
    {
        $sections = $this->activities($training)->whereNull('parent_id')->where('type', 'section');
        $section = (clone $sections)->where('title', 'Tautan')->orderBy('id')->first();
        if ($section) return $section;

        $section = new LearningActivity([
            'type' => 'section', 'title' => 'Tautan', 'completion_mode' => 'none',
            'position' => 1 + (int) $sections->max('position'),
        ]);
        $section->training()->associate($training)->save();

        return $section;
    }

    private function activities(Training $training)
    {
        return LearningActivity::where('training_id', $training->id);
    }

    private function manager(Request $request, Training $training): void
    {
        $user = $request->user();
        abort_unless($user->canManageTraining($training), 403);
        abort_unless($request->routeIs($training->classroomRoute('*')), 404);
    }

    private function managerActivity(Request $request, Training $training, LearningActivity $activity, array $types): void
    {
        $this->manager($request, $training);
        $this->belongsToTraining($training, $activity, $types);
    }

    private function belongsToTraining(Training $training, LearningActivity $activity, ?array $types = null): void
    {
        abort_unless((int) $activity->training_id === (int) $training->id && (!$types || in_array($activity->type, $types, true)), 404);
    }

    private function access(Request $request, Training $training, LearningActivity $activity, array $types): Participant
    {
        $this->belongsToTraining($training, $activity, $types);
        $participant = $this->participant($request, $training);
        $today = today('Asia/Jakarta')->toDateString();
        abort_unless($activity->isAvailableOn($today), 403, 'Aktivitas ini sedang di luar masa aktif.');
        if ($training->learning_sequential || $activity->prerequisite_activity_id) {
            $sections = $this->sections($training);
            $allActivities = $sections->flatMap->children;
            $activities = $sections->filter(fn (LearningActivity $section) => $section->isActiveOn($today))->flatMap->children
                ->filter(fn (LearningActivity $item) => $item->isActiveOn($today));
            $completed = LearningProgress::where('participant_id', $participant->id)
                ->whereIn('learning_activity_id', $allActivities->pluck('id'))->get()->keyBy('learning_activity_id');
            $blocked = $this->blockedActivities($training, $activities, $completed, $allActivities);
            abort_if(isset($blocked[$activity->id]), 403, 'Selesaikan aktivitas prasyarat terlebih dahulu.');
        }
        return $participant;
    }

    private function validatePrerequisiteOrder($sections): void
    {
        $activities = $sections->flatMap->children;
        $earlier = $activities->where('type', 'label')->keyBy('id')->all();
        foreach ($activities as $activity) {
            if ($activity->prerequisite_activity_id && !isset($earlier[$activity->prerequisite_activity_id])) {
                throw ValidationException::withMessages([
                    'prerequisite_activity_id' => 'Prasyarat untuk '.$activity->title.' harus berupa aktivitas sebelumnya dalam kelas ini.',
                ]);
            }
            if ($activity->type !== 'certificate') {
                $earlier[$activity->id] = true;
            }
        }
    }

    private function blockedActivities(Training $training, $activities, $completed, $allActivities): array
    {
        $blocked = [];
        $previousIncomplete = null;
        $byId = $allActivities->keyBy('id');
        foreach ($activities as $activity) {
            $required = $byId->get($activity->prerequisite_activity_id);
            $unmet = $required?->countsTowardProgress() && !$required->isChecked($completed->get($required->id))
                ? $required : $previousIncomplete;
            if ($unmet) {
                $blocked[$activity->id] = $unmet->title;
            }
            if ($training->learning_sequential && $activity->type !== 'certificate' && $activity->countsTowardCompletion()
                && !$activity->isChecked($completed->get($activity->id))) {
                $previousIncomplete ??= $activity;
            }
        }
        return $blocked;
    }

    private function participant(Request $request, Training $training): Participant
    {
        $user = $request->user();
        abort_unless($training->learning_published && $user->role === 'participant'
            && (!$training->learning_organizer_id || $training->learningOrganizer?->portal_active), 403);
        $approved = $training->participants()->where('registration_status', 'approved');
        $participant = (clone $approved)->where('user_id', $user->id)->first();
        if (!$participant && filled($user->nip_nik)) {
            $matches = $approved->whereNull('user_id')->where('nip_nik', $user->nip_nik)->limit(2)->get();
            $participant = $matches->count() === 1 ? $matches->first() : null;
        }
        abort_unless($participant, 403);
        return $participant;
    }
}
