<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\PkpLevel2Assessment;
use App\Models\PkpLevel2Change;
use App\Models\Training;
use App\Models\User;
use App\Services\PkpLevel2Recap;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PkpLevel2Controller extends Controller
{
    public function __construct(private PkpLevel2Recap $recap) {}

    private function backToAssessments(Training $training)
    {
        return to_route('trainings.execution-notes.index', [$training, 'tab' => 'penilaian-pkp']);
    }

    private function manager(Request $request, Training $training): void
    {
        abort_unless($training->program_evaluasi === 'PKP', 404);
        $user = $request->user();
        abort_unless($user->role === 'superadmin' || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang), 403);
    }

    private function participant(Training $training, Participant $participant): void
    {
        abort_unless((int) $participant->training_id === (int) $training->id
            && $participant->registration_status === 'approved', 404);
    }

    private function editable(Training $training): void
    {
        if (!empty($training->pkp_level2['meeting'])) {
            throw ValidationException::withMessages(['meeting' => 'Buka kembali hasil rapat sebelum mengubah penilaian.']);
        }
    }

    private function log(Request $request, Training $training, string $action, ?string $reason, array $changes): void
    {
        PkpLevel2Change::create([
            'training_id' => $training->id, 'user_id' => $request->user()->id,
            'actor_name' => $request->user()->name, 'action' => $action, 'reason' => $reason, 'changes' => $changes,
        ]);
    }

    public function index(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $sections = $this->recap->sections();
        $meeting = $training->pkp_level2['meeting'] ?? null;
        $rows = $this->recap->reportRows($training);
        $changes = PkpLevel2Change::where('training_id', $training->id)->latest('id')->paginate(15);

        return view('evaluasi.pkp.index', compact('training', 'sections', 'rows', 'meeting', 'changes'));
    }

    public function academic(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $fields = $this->recap->sections()['academic']['fields'];
        $activities = $this->recap->activities($training);
        $mapping = $training->pkp_level2['academic'] ?? [];

        return view('evaluasi.pkp.academic', compact('training', 'fields', 'activities', 'mapping'));
    }

    public function saveAcademic(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $fields = $this->recap->sections()['academic']['fields'];
        $rules = ['mapping' => ['required', 'array:'.implode(',', array_keys($fields))]];
        foreach ($fields as $key => $field) {
            $rules['mapping.'.$key] = ['present', 'nullable', 'integer', 'distinct'];
        }
        $mapping = array_filter($request->validate($rules)['mapping'], fn ($id) => $id !== null);
        DB::transaction(function () use ($request, $training, $fields, $mapping) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->manager($request, $locked);
            $this->editable($locked);
            $activities = $this->recap->activities($locked)->keyBy('id');
            foreach ($mapping as $key => $id) {
                if ($activities->get($id)?->type !== $fields[$key][2]) {
                    throw ValidationException::withMessages(['mapping.'.$key => 'Pilih aktivitas dengan jenis yang sesuai pada pelatihan ini.']);
                }
            }
            $data = $locked->pkp_level2 ?? [];
            $this->log($request, $locked, 'Pemetaan Akademik', null, ['Sebelum' => $data['academic'] ?? [], 'Sesudah' => $mapping]);
            $data['academic'] = $mapping;
            $locked->forceFill(['pkp_level2' => $data])->save();
        });

        return to_route('evall2.pkp.index', $training)->with('success', 'Pemetaan Akademik disimpan.');
    }

    public function academicCorrection(Request $request, Training $training, Participant $participant)
    {
        $this->manager($request, $training);
        $this->participant($training, $participant);
        $fields = $this->recap->sections()['academic']['fields'];
        $scores = $this->recap->rows($training)->get($participant->id)['scores'];
        $overrides = $participant->pkpLevel2Assessment?->scores['academic_overrides'] ?? [];

        return view('evaluasi.pkp.academic-correction', compact('training', 'participant', 'fields', 'scores', 'overrides'));
    }

    public function saveAcademicCorrection(Request $request, Training $training, Participant $participant)
    {
        $this->manager($request, $training);
        $this->participant($training, $participant);
        $fields = $this->recap->sections()['academic']['fields'];
        $data = $request->validate([
            'component' => ['required', Rule::in(array_keys($fields))],
            'score' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $training, $participant, $fields, $data) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->manager($request, $locked);
            $this->editable($locked);
            $this->participant($locked, $participant->fresh() ?? abort(404));
            $key = $data['component'];
            $activityId = $locked->pkp_level2['academic'][$key] ?? null;
            $before = $this->recap->rows($locked)->get($participant->id)['scores'][$key];
            if ($before === null && $data['score'] !== null) {
                throw ValidationException::withMessages(['score' => 'Nilai akademik baru bisa dikoreksi setelah nilainya tersedia di Ruang Belajar.']);
            }
            $assessment = $participant->pkpLevel2Assessment()->firstOrNew();
            $scores = $assessment->scores ?? [];
            if ($data['score'] === null) {
                unset($scores['academic_overrides'][$key]);
            } else {
                $scores['academic_overrides'][$key] = ['activity_id' => $activityId, 'score' => (float) $data['score']];
            }
            $assessment->scores = $scores;
            $assessment->save();
            $after = $this->recap->rows($locked)->get($participant->id)['scores'][$key];
            $this->log($request, $locked, 'Koreksi Akademik', $data['reason'], [
                'Peserta' => $participant->name, 'Komponen' => $fields[$key][0], 'Sebelum' => $before, 'Sesudah' => $after,
            ]);
        });

        return $this->backToAssessments($training)->with('success', 'Koreksi akademik disimpan.');
    }

    public function assignment(Request $request, Training $training, Participant $participant)
    {
        $this->manager($request, $training);
        $this->participant($training, $participant);
        $coaches = User::eligibleTeachers()->orderBy('name')->get(['users.id', 'users.name']);
        $assessment = $participant->pkpLevel2Assessment;

        return view('evaluasi.pkp.assignment', compact('training', 'participant', 'coaches', 'assessment'));
    }

    public function saveAssignment(Request $request, Training $training, Participant $participant)
    {
        $this->manager($request, $training);
        $this->participant($training, $participant);
        $data = $request->validate(['ndh' => ['nullable', 'string', 'max:30'], 'coach_user_id' => ['nullable', 'integer']]);
        if (isset($data['coach_user_id']) && !User::eligibleTeachers()->whereKey($data['coach_user_id'])->exists()) {
            throw ValidationException::withMessages(['coach_user_id' => 'Pilih akun narasumber yang aktif sebagai coach.']);
        }

        DB::transaction(function () use ($request, $training, $participant, $data) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->manager($request, $locked);
            $this->editable($locked);
            $assessment = $participant->pkpLevel2Assessment()->firstOrNew();
            $before = $assessment->only(['ndh', 'coach_user_id']);
            if (isset($data['ndh']) && PkpLevel2Assessment::where('ndh', $data['ndh'])->where('participant_id', '!=', $participant->id)
                ->whereHas('participant', fn ($query) => $query->where('training_id', $locked->id))->exists()) {
                throw ValidationException::withMessages(['ndh' => 'NDH ini sudah digunakan pada pelatihan tersebut.']);
            }

            $assessment->fill($data)->save();
            $this->log($request, $locked, 'Penugasan Coach dan NDH', null, [
                'Peserta' => $participant->name, 'Sebelum' => $before, 'Sesudah' => $assessment->only(['ndh', 'coach_user_id']),
            ]);
        });

        return $this->backToAssessments($training)->with('success', 'Coach dan NDH disimpan.');
    }

    public function coachIndex(Request $request)
    {
        abort_unless($request->user()->canAccessNarasumberPortal(), 403);
        $assignments = PkpLevel2Assessment::where('coach_user_id', $request->user()->id)
            ->whereHas('participant', fn ($query) => $query->where('registration_status', 'approved')
                ->whereHas('training', fn ($training) => $training->where('program_evaluasi', 'PKP')))
            ->with('participant.training')->paginate(25);

        $coachingActivities = \App\Models\LearningActivity::where('type', 'coaching')
            ->whereHas('projectGroups', fn ($query) => $query->where('grader_user_id', $request->user()->id))
            ->with('training')->orderByDesc('id')->paginate(15, ['*'], 'coaching_page');

        return view('evaluasi.pkp.coach', compact('assignments', 'coachingActivities'));
    }

    private function sectionAccess(Request $request, Training $training, Participant $participant, string $section): array
    {
        $definition = $this->recap->sections()[$section] ?? null;
        abort_unless($definition && $section !== 'academic' && $training->program_evaluasi === 'PKP', 404);
        $this->participant($training, $participant);

        if ($request->routeIs('pengajar.pkp.*')) {
            abort_unless(!empty($definition['coach']) && $request->user()->canAccessNarasumberPortal()
                && $participant->pkpLevel2Assessment()->where('coach_user_id', $request->user()->id)->exists(), 403);
        } else {
            $this->manager($request, $training);
        }

        return $definition;
    }

    public function scores(Request $request, Training $training, Participant $participant, string $section)
    {
        $definition = $this->sectionAccess($request, $training, $participant, $section);
        $assessment = $participant->pkpLevel2Assessment;
        $asCoach = $request->routeIs('pengajar.pkp.*');

        return view('evaluasi.pkp.scores', compact('training', 'participant', 'section', 'definition', 'assessment', 'asCoach'));
    }

    public function saveScores(Request $request, Training $training, Participant $participant, string $section)
    {
        $definition = $this->sectionAccess($request, $training, $participant, $section);
        $fields = array_keys($definition['fields']);
        $submit = $request->input('intent') === 'submit';
        $rules = [
            'intent' => ['required', Rule::in(['draft', 'submit'])],
            'scores' => ['required', 'array:'.implode(',', $fields)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
        foreach ($fields as $key) {
            $rules['scores.'.$key] = [$submit ? 'required' : 'present', 'nullable', 'numeric', 'decimal:0,2', 'between:0,100'];
        }
        if ($section === 'behavior') $rules['sociometry_rank'] = ['nullable', 'numeric', 'gt:0', 'max:999999', 'decimal:0,6'];
        $data = $request->validate($rules);

        DB::transaction(function () use ($request, $training, $participant, $section, $definition, $fields, $data, $submit) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $current = $participant->fresh() ?? abort(404);
            $this->sectionAccess($request, $locked, $current, $section);
            $this->editable($locked);
            $assessment = $current->pkpLevel2Assessment()->firstOrNew();
            $scores = $assessment->scores ?? [];
            $sent = $assessment->submitted_sections ?? [];
            $before = [];
            $after = [];
            foreach ($fields as $key) {
                $old = $scores[$key] ?? null;
                $new = $data['scores'][$key] === null ? null : (float) $data['scores'][$key];
                if (($old === null) !== ($new === null) || ($old !== null && (float) $old !== $new)) {
                    $before[$definition['fields'][$key][0]] = $old;
                    $after[$definition['fields'][$key][0]] = $new;
                }
                $scores[$key] = $new;
            }
            if ($section === 'behavior') {
                $rank = $data['sociometry_rank'] ?? null;
                if ($assessment->sociometry_rank != $rank) {
                    $before['Rank Sosiometri'] = $assessment->sociometry_rank;
                    $after['Rank Sosiometri'] = $rank;
                }
                $assessment->sociometry_rank = $rank;
            }
            $alreadySent = in_array($section, $sent, true);
            if ($alreadySent && ($after || !$submit) && !filled($data['reason'] ?? null)) {
                throw ValidationException::withMessages(['reason' => 'Isi alasan untuk mengoreksi penilaian yang sudah dikirim.']);
            }

            $assessment->scores = $scores;
            $assessment->submitted_sections = $submit ? array_values(array_unique([...$sent, $section])) : array_values(array_diff($sent, [$section]));
            $assessment->save();
            $this->log($request, $locked, $definition['label'].' / '.($submit ? 'Kirim' : 'Draf'), $data['reason'] ?? null, [
                'Peserta' => $participant->name, 'Sebelum' => $before, 'Sesudah' => $after,
            ]);
        });

        $redirect = $request->routeIs('pengajar.pkp.*') ? to_route('pengajar.pkp.index') : $this->backToAssessments($training);

        return $redirect->with('success', 'Penilaian berhasil disimpan.');
    }

    public function finalize(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $data = $request->validate([
            'top' => ['required', 'array', 'min:1', 'max:3', 'list'],
            'top.*' => ['required', 'integer', 'distinct'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $top = array_map('intval', $data['top']);
        DB::transaction(function () use ($request, $training, $top, $data) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->manager($request, $locked);
            $this->editable($locked);
            $rows = $this->recap->rows($locked);
            $ranked = $rows->whereNotNull('rank');
            if ($rows->isEmpty() || $ranked->count() !== $rows->count()) {
                throw ValidationException::withMessages(['meeting' => 'Lengkapi penilaian semua peserta sebelum menetapkan hasil rapat.']);
            }
            if (count($top) !== min(3, $ranked->count()) || array_diff($top, $ranked->keys()->all())) {
                throw ValidationException::withMessages(['top' => 'Pilih peserta berbeda dan bernilai lengkap untuk setiap peringkat teratas.']);
            }

            $finalRows = $this->recap->meetingRanks($ranked, $top);
            $config = $locked->pkp_level2 ?? [];
            $config['meeting'] = ['rows' => $finalRows->all(), 'at' => now('Asia/Jakarta')->format('d/m/Y H:i').' WIB', 'by' => $request->user()->name];
            $locked->forceFill(['pkp_level2' => $config])->save();
            $this->log($request, $locked, 'Penetapan Hasil Rapat', $data['reason'], [
                'Sebelum' => $ranked->sortBy('rank')->take(3)->pluck('name')->values()->all(),
                'Sesudah' => $finalRows->take(3)->pluck('name')->all(),
            ]);
        });

        return to_route('evall2.pkp.index', $training)->withFragment('hasil-rapat')->with('success', 'Hasil rapat ditetapkan.');
    }

    public function reopen(Request $request, Training $training)
    {
        $this->manager($request, $training);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $training, $data) {
            $locked = Training::lockForUpdate()->findOrFail($training->id);
            $this->manager($request, $locked);
            $config = $locked->pkp_level2 ?? [];
            abort_unless(isset($config['meeting']), 404);
            $this->log($request, $locked, 'Buka Kembali Hasil Rapat', $data['reason'], [
                'Hasil sebelumnya' => collect($config['meeting']['rows'])->map(fn ($row) => array_intersect_key($row, array_flip(['id', 'name', 'final', 'final_rank'])))->all(),
            ]);
            unset($config['meeting']);
            $locked->forceFill(['pkp_level2' => $config])->save();
        });

        return to_route('evall2.pkp.index', $training)->with('success', 'Hasil rapat dibuka untuk koreksi.');
    }
}
