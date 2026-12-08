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
            'editing' => $activity?->load('projectGroups'),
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
            if (!$isProgram && $data['published'] && $this->activities($locked)->where('type', 'video')->whereNull('path')->whereNull('video_url')->exists()) {
                throw ValidationException::withMessages(['published' => 'Tambahkan tautan atau MP4 untuk semua aktivitas video sebelum menerbitkan kelas.']);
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
            'position' => ['sometimes', 'integer', 'between:0,100000'],
            'parent_id' => [Rule::requiredIf(!in_array($type, ['section', 'link'], true)), 'nullable', 'integer'],
            'active_from' => ['nullable', 'date_format:Y-m-d'],
            'active_until' => ['nullable', 'date_format:Y-m-d',
                Rule::when($request->filled('active_from'), ['after_or_equal:active_from'])],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'quiz_phase' => ['exclude_unless:type,quiz', 'nullable', Rule::in(array_keys(LearningActivity::QUIZ_PHASES))],
            'completion_mode' => ['nullable', Rule::in(['manual', 'auto'])],
            'project_groups' => ['exclude_unless:type,mini_project', 'required', 'array', 'min:1', 'max:100'],
            'project_groups.*.name' => ['required', 'string', 'max:255'],
            'project_groups.*.grader_user_id' => ['required', 'integer'],
            'project_groups.*.participant_ids' => ['required', 'array', 'min:1'],
            'project_groups.*.participant_ids.*' => ['required', 'integer', 'distinct'],
            'grader_user_id' => ['exclude_unless:type,assignment', 'nullable', 'integer'],
            'video_url' => ['nullable', 'string', 'max:2048'],
            'link_url' => ['exclude_unless:type,link', 'required', 'string', 'max:2048', 'url:http,https'],
            'attachment' => [Rule::requiredIf(in_array($type, ['file', 'image'], true) && !$activity?->path),
                'nullable', 'file', match ($type) {
                    'image' => 'mimes:jpg,jpeg,png,webp',
                    'video' => 'mimes:mp4',
                    default => 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip,txt',
                }, 'max:20480'],
        ], [
            'active_until.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
        ]);
        if (isset($data['grader_user_id']) && !User::eligibleTeachers()->whereKey($data['grader_user_id'])->exists()) {
            throw ValidationException::withMessages(['grader_user_id' => 'Pilih akun pengajar yang dapat mengakses Portal Narasumber.']);
        }
        if ($type === 'mini_project') {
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
        $uploaded = in_array($type, ['file', 'image', 'assignment', 'video'], true) ? $request->file('attachment') : null;
        $video = null;
        if ($type === 'video' && !$uploaded && filled($data['video_url'] ?? null)) {
            $video = $this->embedUrl($data['video_url']);
        }
        if ($type === 'video' && !$uploaded && !$video && !$activity?->path && !$activity?->video_url) {
            throw ValidationException::withMessages(['video_url' => 'Masukkan tautan video YouTube atau Vimeo.']);
        }
        $mode = $type === 'mini_project' ? 'auto' : ($data['completion_mode'] ?? $activity?->completionMode()
            ?? (in_array($type, LearningActivity::TRACKED, true) ? 'auto' : 'manual'));
        if ($mode === 'auto' && !in_array($type, LearningActivity::TRACKED, true)) {
            throw ValidationException::withMessages(['completion_mode' => 'Pilih ceklis manual untuk jenis aktivitas ini.']);
        }
        if ($type === 'video' && $uploaded && !Mp4Duration::seconds($uploaded->getPathname())) {
            throw ValidationException::withMessages(['attachment' => 'Durasi video MP4 tidak dapat dibaca. Unggah ulang berkas MP4 yang valid.']);
        }
        $path = $uploaded ? $uploaded->store('learning/materials', 'local') : null;
        abort_if($uploaded && !$path, 500);
        try {
            $previous = DB::transaction(function () use ($training, $activity, $type, $data, $uploaded, $path, $video, $mode) {
                $locked = Training::lockForUpdate()->findOrFail($training->id);
                if (!$activity && $type === 'certificate' && $this->activities($locked)->where('type', 'certificate')->exists()) {
                    throw ValidationException::withMessages(['type' => 'Ruang belajar ini sudah memiliki aktivitas Sertifikat.']);
                }
                if (!$activity && $type === 'quiz' && $locked->learning_published) {
                    throw ValidationException::withMessages(['type' => 'Sembunyikan kelas sebelum menambahkan kuis baru.']);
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
                    'position' => $data['position'] ?? $position, 'parent_id' => $parentId,
                    'completion_mode' => in_array($type, ['section', 'certificate'], true) ? 'none' : $mode,
                    'required' => !in_array($type, ['section', 'mini_project'], true),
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
                $previous = $uploaded || $video ? $item->path : null;
                if ($uploaded) {
                    $item->fill(['path' => $path, 'filename' => $uploaded->getClientOriginalName(), 'video_url' => null]);
                } elseif ($video) {
                    $item->fill(['path' => null, 'filename' => null, 'video_url' => $video]);
                }
                $item->save();
                if ($type === 'mini_project') {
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
        return to_route($training->classroomRoute('manage'), $training)->with('success', 'Aktivitas berhasil disimpan.');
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
            return $this->layoutVersion($this->sections($training));
        });
        return response()->json(['version' => $version]);
    }

    private function layoutVersion($sections): string
    {
        return hash('sha256', $sections->map(fn ($section) => [$section->id, $section->children->modelKeys()])->toJson());
    }

    public function room(Request $request, Training $training)
    {
        $participant = $this->participant($request, $training);
        $allSections = $this->sections($training);
        $activities = $allSections->flatMap->children;
        $today = today('Asia/Jakarta')->toDateString();
        $sections = $allSections->filter(fn (LearningActivity $section) => $section->isActiveOn($today))
            ->load('children.projectGroups.grader');
        foreach ($sections as $section) {
            $section->setRelation('children', $section->children->filter(fn (LearningActivity $activity) => $activity->isActiveOn($today)));
        }
        $activeActivities = $sections->flatMap->children;
        $completed = LearningProgress::where('participant_id', $participant->id)
            ->whereIn('learning_activity_id', $activities->pluck('id'))->get()->keyBy('learning_activity_id');
        $certificate = $training->isPublicProgram() ? $participant->certificate : null;
        $completion = app(\App\Services\LearningCompletion::class)->summarize($activities, $completed, $certificate);
        $courseComplete = $completion['complete'];
        $learningComplete = $completion['learning_complete'];
        $canRequestCertificate = $learningComplete && !$certificate?->generated_file_path && !$certificate?->final_file_path
            && $activities->contains('type', 'certificate')
            && \App\Models\TrainingCertificateSetting::where('training_id', $training->id)->first()?->readyForParticipant();
        $countedActivities = $completion['counted'];
        $finishedCount = $completion['finished'];
        $percent = $completion['percent'];
        $blocked = $this->blockedActivities($training, $activeActivities, $completed);
        $projectGroups = $activeActivities->where('type', 'mini_project')
            ->mapWithKeys(fn ($activity) => [$activity->id => $activity->projectGroups
                ->first(fn ($group) => in_array($participant->id, $group->participant_ids, true))]);
        return view('learning.room', compact('training', 'sections', 'countedActivities', 'finishedCount', 'percent', 'completed', 'blocked', 'projectGroups', 'courseComplete', 'learningComplete', 'certificate', 'canRequestCertificate'));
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
        $this->access($request, $training, $activity, ['image', 'assignment', 'video']);
        abort_unless($activity->path && Storage::disk('local')->exists($activity->path), 404);
        if ($activity->type === 'video') {
            return response()->file(Storage::disk('local')->path($activity->path), [
                'Content-Type' => 'video/mp4',
                'Cache-Control' => 'private, no-store',
            ]);
        }
        return $activity->type === 'image'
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

    public function complete(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['video']);
        $key = 'learning_video.'.$participant->id.'.'.$activity->id;
        $watch = $request->session()->get($key);
        abort_unless($watch && $watch['source'] === ($activity->path ?? $activity->video_url)
            && now()->timestamp - $watch['started'] >= ceil($watch['duration']), 422, 'Tonton video sampai selesai.');
        DB::transaction(function () use ($training, $activity, $participant) {
            $room = Training::lockForUpdate()->findOrFail($training->id);
            $item = $this->activities($room)->findOrFail($activity->id);
            abort_unless($room->learning_published && $item->completionMode() === 'auto'
                && $item->isAvailableOn(today('Asia/Jakarta')->toDateString())
                && ($item->path ?? $item->video_url) === ($activity->path ?? $activity->video_url), 403);
            $entry = $item->progress()->firstOrNew(['participant_id' => $participant->id]);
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
        $participant = $this->access($request, $training, $activity, ['video']);
        abort_unless($activity->completionMode() === 'auto', 403);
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

    public function assignment(Request $request, Training $training, LearningActivity $activity)
    {
        $participant = $this->access($request, $training, $activity, ['assignment', 'mini_project']);
        $isProject = $activity->type === 'mini_project';
        $formats = $isProject ? 'mimes:pdf' : 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,zip,txt,jpg,jpeg,png';
        $file = $request->validate(['submission' => ['required', 'file', $formats, 'max:20480']])['submission'];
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
        $participant = $this->access($request, $training, $activity, ['quiz']);
        $quiz = new TrainingFinalQuiz(['pass_score' => 70, ...($activity->quiz ?? []), 'revision' => $activity->revision]);
        $quiz->id = 'learning-'.$activity->id;
        $questions = $quiz->questionsForParticipant($quiz->questions ?? [], $participant->id);
        abort_if(!$questions, 404);
        $result = $activity->progress()->where('participant_id', $participant->id)->first();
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
            'scheduleMessage' => null, 'submitUrl' => route('participant.learning.quiz.submit', [$training, $activity]),
        ]);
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
            abort_if(!$questions, 404);
            $rules = ['revision' => 'required|integer', 'attempt_number' => 'sometimes|required|integer|min:1', 'answers' => 'required|array|size:'.count($questions)];
            foreach ($questions as $question) {
                $rules['answers.'.$question['id']] = 'required|integer|between:0,'.(count($question['options']) - 1);
            }
            $data = $request->validate($rules);
            $attemptNumber = (int) ($data['attempt_number'] ?? 1);
            if ($attemptNumber <= count($scores)) return;
            abort_if($limit !== null && count($scores) >= $limit, 403, 'Batas percobaan kuis sudah tercapai.');
            abort_unless($attemptNumber === count($scores) + 1, 409);
            if ((int) $data['revision'] !== $locked->revision) {
                throw ValidationException::withMessages(['revision' => 'Soal telah diperbarui. Muat ulang halaman kuis.']);
            }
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
        if ($training->learning_sequential) {
            $activities = $this->sections($training)
                ->filter(fn (LearningActivity $section) => $section->isActiveOn($today))->flatMap->children
                ->filter(fn (LearningActivity $item) => $item->isActiveOn($today));
            $completed = LearningProgress::where('participant_id', $participant->id)
                ->whereIn('learning_activity_id', $activities->pluck('id'))->get()->keyBy('learning_activity_id');
            $blocked = $this->blockedActivities($training, $activities, $completed);
            abort_if(isset($blocked[$activity->id]), 403, 'Selesaikan aktivitas sebelumnya terlebih dahulu.');
        }
        return $participant;
    }

    private function blockedActivities(Training $training, $activities, $completed): array
    {
        if (!$training->learning_sequential) return [];

        $blocked = [];
        $prerequisite = null;
        foreach ($activities as $activity) {
            if ($activity->type === 'certificate' || !$activity->countsTowardCompletion()) continue;
            if ($prerequisite !== null) {
                $blocked[$activity->id] = $prerequisite;
            } elseif (!$activity->isChecked($completed->get($activity->id))) {
                $prerequisite = $activity->title;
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
