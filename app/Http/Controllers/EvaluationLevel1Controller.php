<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\Schedule;
use App\Models\Participant;
use App\Models\Question;
use App\Models\EvaluationResultL1;
use App\Models\EvaluationFormL1; 
use App\Models\EvaluationL1TextSummary;
use App\Models\AiGeneration;
use App\Models\LevelOneRecapImport;
use App\Services\OpenAiEvaluationSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EvaluationLevel1Controller extends Controller
{
    /**
     * Menampilkan daftar semua pelatihan (untuk Sidebar)
     */
    public function indexAll()
    {
        $query = Training::query();
        if (Auth::user()->role !== 'superadmin') {
            $query->where('bidang', Auth::user()->bidang);
        }
        $trainings = $query->latest()->get();
        return view('evaluasi.l1_all', compact('trainings'));
    }

    public function index($id)
    {
        $training = Training::with([
            'schedules' => fn ($query) => $query
                ->whereNotNull('pengajar_id')
                ->with('pengajar')
                ->orderBy('date')
                ->orderBy('start_time'),
            'participants',
        ])->findOrFail($id);
        $forms = EvaluationFormL1::with('schedule.pengajar')
            ->where('training_id', $id)
            ->get();
        
        // Mengambil data hasil evaluasi untuk menghitung progres di tabel
        $results = EvaluationResultL1::where('training_id', $id)
            ->select('schedule_id', DB::raw('count(distinct participant_id) as total_filler'))
            ->groupBy('schedule_id')
            ->get();

        $organizerTextResponsesCount = EvaluationResultL1::where('training_id', $id)
            ->whereNull('schedule_id')
            ->whereNotNull('note')
            ->where('note', '!=', '')
            ->whereHas('question', fn ($query) => $query
                ->where('category', 'l1_penyelenggara')
                ->where('type', 'text'))
            ->count();

        $user = Auth::user();
        $canManage = $user->role === 'superadmin' || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang);
        $importedRecaps = $canManage ? LevelOneRecapImport::where('training_id', $training->id)->latest('id')->get() : collect();

        return view('evaluasi.l1_index', compact('training', 'forms', 'results', 'organizerTextResponsesCount', 'canManage', 'importedRecaps'));
    }

    public function organizerTextSummary($id)
    {
        $training = Training::withCount('participants')->findOrFail($id);
        $user = Auth::user();
        abort_unless(
            $user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang),
            403
        );

        $textQuestions = Question::forTraining($training, 'l1_penyelenggara', includeHistorical: true)
            ->where('type', 'text')
            ->orderBy('id')
            ->get();
        $responses = EvaluationResultL1::with(['participant', 'question'])
            ->where('training_id', $training->id)
            ->whereNull('schedule_id')
            ->whereIn('question_id', $textQuestions->pluck('id'))
            ->whereNotNull('note')
            ->where('note', '!=', '')
            ->latest()
            ->get();
        $responseGroups = $textQuestions->map(function ($question) use ($responses) {
            return [
                'question' => $question,
                'responses' => $responses->where('question_id', $question->id)->values(),
            ];
        });
        $respondentCount = $responses->pluck('participant_id')->unique()->count();
        $responseRate = $training->participants_count > 0
            ? round(($respondentCount / $training->participants_count) * 100, 1)
            : 0;
        $adminSummary = EvaluationL1TextSummary::with('reviewer')
            ->where('training_id', $training->id)
            ->first();
        $aiDraft = $this->latestOrganizerDraft($training, $adminSummary)?->generated_content;
        $importedRecaps = LevelOneRecapImport::where('training_id', $training->id)
            ->where('kind', 'penyelenggara')->latest('id')->get();
        $canGenerateAi = $responses->isNotEmpty() || $this->importedFeedbackGroups($importedRecaps)->isNotEmpty();

        return view('evaluasi.l1_text_summary', compact(
            'training', 'textQuestions', 'responses', 'responseGroups', 'respondentCount', 'responseRate', 'adminSummary', 'importedRecaps', 'aiDraft', 'canGenerateAi'
        ));
    }

    private function latestOrganizerDraft(Training $training, ?EvaluationL1TextSummary $summary): ?AiGeneration
    {
        return AiGeneration::where('training_id', $training->id)
            ->where('feature', 'evaluation_l1_organizer_summary')
            ->where('status', 'completed')
            ->whereNotNull('generated_at')
            ->when($summary?->reviewed_at, fn ($query, $reviewedAt) => $query->where('generated_at', '>', $reviewedAt))
            ->latest('id')
            ->first();
    }

    private function importedFeedbackGroups($imports): \Illuminate\Support\Collection
    {
        return $imports->flatMap(function (LevelOneRecapImport $import) {
            return collect($import->indicators)->map(function ($indicator, $index) use ($import) {
                if (($indicator['kind'] ?? null) !== 'text') {
                    return null;
                }

                $responses = collect($import->entries)->map(fn ($entry) => $entry['values'][$index] ?? null)
                    ->filter(fn ($note) => is_string($note) && filled($note))
                    ->map(fn ($note) => ['note' => $note]);

                return $responses->isEmpty() ? null : [
                    'question' => (object) ['question_text' => $indicator['label']], 'responses' => $responses,
                ];
            })->filter()->values();
        });
    }

    public function downloadOrganizerFollowUp($id, \App\Services\OrganizerFollowUpReport $report)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->role === 'superadmin' || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang), 403);

        $summary = EvaluationL1TextSummary::with('reviewer')->where('training_id', $training->id)->first();
        $draft = $this->latestOrganizerDraft($training, $summary);
        if (! $summary && ! $draft) {
            return redirect(route('evall1.organizer-summary', $training->id).'#adminSummaryCard')
                ->withErrors(['follow_up_report' => 'Buat draf AI atau simpan rangkuman dan rencana tindak lanjut terlebih dahulu.']);
        }

        return $report->download($training, $summary, $draft);
    }

    public function storeOrganizerTextSummary(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless(
            $user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang),
            403
        );
        $data = $request->validate([
            'conclusion' => ['required', 'string', 'max:10000'],
            'follow_up' => ['required', 'string', 'max:10000'],
        ], [
            'conclusion.required' => 'Kesimpulan umum wajib diisi.',
            'follow_up.required' => 'Rencana tindak lanjut wajib diisi.',
        ]);

        EvaluationL1TextSummary::updateOrCreate(
            ['training_id' => $training->id],
            $data + [
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]
        );

        return redirect()->route('evall1.organizer-summary', $training->id)
            ->with('success', 'Kesimpulan umum dan rencana tindak lanjut berhasil disimpan untuk laporan.');
    }

    public function generateOrganizerTextSummary($id, OpenAiEvaluationSummaryService $ai)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->role === 'superadmin' || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang), 403);

        $questions = Question::forTraining($training, 'l1_penyelenggara', includeHistorical: true)->where('type', 'text')->orderBy('id')->get();
        $responses = EvaluationResultL1::where('training_id', $training->id)->whereNull('schedule_id')
            ->whereIn('question_id', $questions->pluck('id'))->whereNotNull('note')->where('note', '!=', '')->get();
        $imports = LevelOneRecapImport::where('training_id', $training->id)->where('kind', 'penyelenggara')->orderBy('id')->get();
        $groups = $questions->map(fn ($question) => ['question' => $question, 'responses' => $responses->where('question_id', $question->id)->values()])
            ->filter(fn ($group) => $group['responses']->isNotEmpty())->values()
            ->concat($this->importedFeedbackGroups($imports));
        if ($groups->isEmpty()) {
            return back()->withErrors(['ai' => 'Belum ada saran atau masukan peserta yang dapat dianalisis.']);
        }
        $sourceHash = hash('sha256', $groups->map(fn ($group) => [$group['question']->question_text, $group['responses']->pluck('note')->values()->all()])->toJson());
        $generation = AiGeneration::create([
            'training_id' => $training->id, 'user_id' => $user->id, 'feature' => 'evaluation_l1_organizer_summary',
            'model' => $ai->provider().':'.$ai->model(), 'source_hash' => $sourceHash, 'status' => 'processing',
            'input_summary' => ['questions' => $groups->count(), 'responses' => $groups->sum(fn ($group) => $group['responses']->count()),
                'respondents' => $responses->pluck('participant_id')->unique()->count(), 'identities_sent' => false],
        ]);
        try {
            $draft = $ai->generate($groups);
            if (!is_string($draft['conclusion'] ?? null) || blank($draft['conclusion'])
                || !is_string($draft['follow_up'] ?? null) || blank($draft['follow_up'])) {
                throw new \RuntimeException('AI tidak mengembalikan kesimpulan dan tindak lanjut yang lengkap.');
            }
            $generation->update(['status' => 'completed', 'generated_content' => $draft, 'generated_at' => now()]);
            return redirect(route('evall1.organizer-summary', $training->id).'#adminSummaryCard')
                ->with('success', 'Draf AI berhasil dibuat. Periksa dan sunting sebelum menyimpannya ke laporan.');
        } catch (\Throwable $exception) {
            report($exception);
            $generation->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 2000)]);
            $rawMessage = strtolower($exception->getMessage());
            $message = str_contains($rawMessage, 'no credits remaining')
                ? 'Saldo/kredit OpenAI API sudah habis. Tambahkan kredit pada menu Billing OpenAI, lalu coba kembali.'
                : ((str_contains($rawMessage, 'quota') || str_contains($rawMessage, 'resource_exhausted'))
                    ? 'Kuota Gemini API sedang habis atau batas free tier tercapai. Periksa kuota Google AI Studio lalu coba kembali.'
                    : 'Draf AI gagal dibuat: '.$exception->getMessage());
            return back()->with('ai_error', $message)->withErrors(['ai' => $message]);
        }
    }
    public function storeForm(Request $request, $id)
    {
        $request->validate([
            'type' => 'required|in:penyelenggara,narasumber',
            'name' => 'required|string',
            'schedule_id' => 'required_if:type,narasumber|nullable|exists:schedules,id',
        ]);

        $data = [
            'training_id' => $id,
            'type' => $request->type,
            'name' => $request->name,
        ];

        if ($request->type == 'narasumber') {
            $schedule = Schedule::with('pengajar')
                ->where('training_id', $id)
                ->whereNotNull('pengajar_id')
                ->findOrFail($request->schedule_id);
            $data['schedule_id'] = $schedule->id;
            $data['target_name'] = $schedule->pengajar->name;
            $data['materi'] = $schedule->activity;
        } else {
            $data['target_name'] = $request->instansi_penyelenggara;
        }

        EvaluationFormL1::create($data);

        return redirect()->back()->with('success', 'Form Evaluasi berhasil dibuat.');
    }

    public function destroyForm($id)
    {
        $form = EvaluationFormL1::findOrFail($id);
        
        // Hapus juga respon yang terkait dengan form ini agar database bersih
        EvaluationResultL1::where('training_id', $form->training_id)
            ->where('schedule_id', $form->schedule_id)
            ->delete();
            
        $form->delete();

        return redirect()->back()->with('success', 'Form Evaluasi berhasil dihapus.');
    }

    public function showProgres($id, Request $request)
    {
        $training = Training::with('participants')->findOrFail($id);
        
        // Ambil parameter sid (Schedule ID)
        $sid_param = $request->query('sid');
        $schedule_id = ($sid_param === 'null' || $sid_param === '') ? null : $sid_param;
        
        // Cari data jadwal jika sid tidak null
        $schedule = $schedule_id
            ? Schedule::with('pengajar')->where('training_id', $id)->findOrFail($schedule_id)
            : null;

        // Ambil ID peserta yang sudah mengisi
        $filledParticipantIds = EvaluationResultL1::where('training_id', $id)
                                ->where('schedule_id', $schedule_id)
                                ->distinct('participant_id')
                                ->pluck('participant_id')
                                ->toArray();

        // PERBAIKAN: Tambahkan 'schedule' ke dalam compact
        return view('evaluasi.l1_progres', compact('training', 'filledParticipantIds', 'schedule', 'schedule_id'));
    }

    public function publicForm(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $type = $request->query('type');
        abort_unless(in_array($type, ['penyelenggara', 'narasumber'], true), 404);
        $schedule_id = $request->query('sid');
        
        // Pastikan schedule_id diproses sebagai null jika itu penyelenggara
        $sid = ($schedule_id && $schedule_id !== 'null') ? $schedule_id : null;
        $formQuery = EvaluationFormL1::with(['training','schedule.pengajar'])->where('training_id', $id)->where('type', $type);
        $sid ? $formQuery->where('schedule_id', $sid) : $formQuery->whereNull('schedule_id');
        $activeForm = $formQuery->firstOrFail();
        $opensAt = $activeForm->opensAt();
        abort_if(!$activeForm->isOpen(), 403, 'Evaluasi ini baru dapat diisi pada '.($opensAt?->translatedFormat('d F Y, H:i') ?: 'waktu yang ditentukan').'.');

        // 1. Ambil ID peserta yang SUDAH mengisi UNTUK OBJEK INI SAJA
        $filledIds = EvaluationResultL1::where('training_id', $id)
                    ->where('schedule_id', $sid)
                    ->pluck('participant_id');

        // 2. Peserta yang belum mengisi (untuk dropdown)
        $participants = Participant::where('training_id', $id)
                        ->whereNotIn('id', $filledIds)->orderBy('name')->get();

        $selfParticipant = null;
        $isSelfService = Auth::check() && Auth::user()->role === 'participant';
        if ($isSelfService) {
            $user = Auth::user();
            $selfParticipant = Participant::where('training_id', $id)
                ->where('registration_status', 'approved')
                ->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                    if (filled($user->nip_nik)) {
                        $query->orWhere('nip_nik', $user->nip_nik);
                    }
                })
                ->first();

            abort_unless($selfParticipant, 403, 'Akun Anda tidak terdaftar sebagai peserta pelatihan ini.');
            $formParticipants = $participants->where('id', $selfParticipant->id)->values();
        } else {
            $formParticipants = $participants;
        }
        
        // 3. Peserta yang sudah mengisi (untuk list progres di kanan)
        $alreadyFilled = Participant::where('training_id', $id)
                        ->whereIn('id', $filledIds)->orderBy('name')->get();

        $category = ($type == 'penyelenggara') ? 'l1_penyelenggara' : 'l1_narasumber';
        $questions = Question::forTraining($training, $category)->orderBy('id')->get();
        $schedule = null;
        if ($type == 'narasumber' && $sid && $sid !== 'null') {
            $schedule = Schedule::with('pengajar')
                ->where('training_id', $id)
                ->whereNotNull('pengajar_id')
                ->findOrFail($sid);
        }
        abort_if($type === 'narasumber' && !$schedule, 404);

        return view('evaluasi.l1_public_form', compact('training', 'activeForm', 'participants', 'formParticipants', 'alreadyFilled', 'questions', 'type', 'schedule', 'sid', 'selfParticipant', 'isSelfService'));
    }

    public function publicStore(Request $request, $id)
    {
        // Cek apakah data sampai di sini
        $request->validate([
            'participant_id' => 'required|exists:participants,id',
            'answers' => 'required|array',
        ]);

        $sid = ($request->schedule_id && $request->schedule_id !== '') ? $request->schedule_id : null;
        $training = Training::findOrFail($id);
        if (Auth::check() && Auth::user()->role === 'participant') {
            $user = Auth::user();
            $participant = Participant::where('training_id', $id)
                ->where('registration_status', 'approved')
                ->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                    if (filled($user->nip_nik)) {
                        $query->orWhere('nip_nik', $user->nip_nik);
                    }
                })
                ->firstOrFail();
            abort_unless((int) $participant->id === $request->integer('participant_id'), 403, 'Anda hanya dapat mengisi evaluasi atas nama sendiri.');
        } else {
            Participant::where('training_id', $id)->findOrFail($request->participant_id);
        }

        if ($sid) {
            Schedule::where('training_id', $id)->findOrFail($sid);
        }
        $type = $sid ? 'narasumber' : 'penyelenggara';
        $formQuery = EvaluationFormL1::with(['training','schedule.pengajar'])->where('training_id', $id)->where('type', $type);
        $sid ? $formQuery->where('schedule_id', $sid) : $formQuery->whereNull('schedule_id');
        $activeForm = $formQuery->firstOrFail();
        $opensAt = $activeForm->opensAt();
        abort_if(!$activeForm->isOpen(), 403, 'Evaluasi ini baru dapat diisi pada '.($opensAt?->translatedFormat('d F Y, H:i') ?: 'waktu yang ditentukan').'.');

        $category = $sid ? 'l1_narasumber' : 'l1_penyelenggara';
        $applicableQuestions = Question::forTraining($training, $category)->get()->keyBy('id');
        $rules = [];
        $labels = [];
        foreach ($applicableQuestions as $question) {
            $field = 'answers.'.$question->id;
            $labels[$field] = $question->question_text;
            if ($question->type === 'slider') $rules[$field] = ['required', 'integer', 'between:10,100'];
            if ($question->type === 'text') $rules[$field] = ['required', 'string'];
        }
        $request->validate($rules, [], $labels);
        $allowedQuestions = $applicableQuestions
            ->whereIn('id', array_keys($request->answers))
            ->pluck('id')
            ->mapWithKeys(fn ($questionId) => [(string) $questionId => true]);

        foreach ($applicableQuestions->where('type', 'checkbox') as $checkboxQuestion) {
            if (empty($request->input('answers.' . $checkboxQuestion->id, []))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'answers.' . $checkboxQuestion->id => 'Pilih minimal satu jawaban pada pertanyaan checkbox.',
                ]);
            }
        }

        foreach ($request->answers as $q_id => $value) {
            if (!$allowedQuestions->has((string) $q_id)) {
                continue;
            }
            $isMultipleChoice = is_array($value);
            $isText = $applicableQuestions[$q_id]->type === 'text';
            $storedValue = $isMultipleChoice
                ? json_encode(array_values(array_filter($value)), JSON_UNESCAPED_UNICODE)
                : $value;
            EvaluationResultL1::create([
                'training_id'    => $id,
                'participant_id' => $request->participant_id,
                'question_id'    => $q_id,
                'schedule_id'    => $sid,
                'score'          => !$isText && !$isMultipleChoice && is_numeric($storedValue) ? $storedValue : null,
                'note'           => $isText || $isMultipleChoice || !is_numeric($storedValue) ? $storedValue : null,
            ]);
        }

        return redirect()->back()->with('evaluation_l1_saved_form', $activeForm->id);
    }

    /**
     * SISI ADMIN: Lihat Progres Detail (Siapa saja yang sudah mengisi)
     */

    /**
     * Method Pendukung untuk Level 3 & 4 (Index All)
     */
    public function indexAllL34()
    {
        $query = Training::query();
        if (Auth::user()->role !== 'superadmin') {
            $query->where('bidang', Auth::user()->bidang);
        }
        $trainings = $query->latest()->get();
        return view('evaluasi.l34_all', compact('trainings'));
    }

    public function exportExcel($form_id)
    {
        $form = \App\Models\EvaluationFormL1::with(['training', 'schedule.pengajar'])->findOrFail($form_id);
        if ($form->type === 'narasumber' && $form->schedule?->pengajar) {
            // Menjaga form lama yang target_name-nya masih berisi PIC.
            $form->target_name = $form->schedule->pengajar->name;
        }
        $export = new \App\Exports\EvaluationL1Export($form);
        
        $prefix = ($form->type == 'penyelenggara') ? 'REKAP_L1_PENYELENGGARA_' : 'REKAP_L1_NARASUMBER_';
        $fileName = $prefix . time() . '.xlsx';

        // --- PROSES AUTO ARCHIVE ---
        $fileContent = \Maatwebsite\Excel\Facades\Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);

        \App\Http\Controllers\DocumentController::archiveInternal($form->training_id, 'REKAP EVALUASI L1', $fileName, $fileContent, 'xlsx');

        return response()->streamDownload(function() use($fileContent) { echo $fileContent; }, $fileName);
    }

}
