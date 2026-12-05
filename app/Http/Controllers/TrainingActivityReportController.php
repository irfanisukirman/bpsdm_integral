<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\EvaluationL1TextSummary;
use App\Models\EvaluationResultL1;
use App\Models\LevelOneRecapImport;
use App\Models\PostEvaluationInterview;
use App\Models\Question;
use App\Models\Training;
use App\Models\TrainingActivityDocumentation;
use App\Models\TrainingActivityReport;
use App\Models\TrainingActivityReportVersion;
use App\Models\AiGeneration;
use App\Services\AiActivityReportService;
use App\Services\ActivityReportLevelTwo;
use App\Services\LevelOneEvaluationScores;
use App\Services\PostEvaluationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;

class TrainingActivityReportController extends Controller
{
    private const NARRATIVES = ['background', 'legal_basis', 'objectives', 'implementation', 'achievements', 'constraints', 'follow_up', 'conclusion', 'recommendations'];

    public function index(Training $training)
    {
        $this->authorizeTraining($training);
        $report = TrainingActivityReport::firstOrCreate(['training_id' => $training->id]);
        $report->load(['versions.generator', 'updater']);
        $photos = TrainingActivityDocumentation::with('uploader')->where('training_id', $training->id)->orderBy('sort_order')->orderBy('id')->get();
        $data = $this->reportData($training, $report);
        $checks = $this->completeness($training, $report, $photos, $data);
        $codes = $this->templateCodes();

        return view('trainings.activity-report.index', compact('training', 'report', 'photos', 'data', 'checks', 'codes'));
    }

    public function generateAiDraft(Training $training, AiActivityReportService $ai)
    {
        $this->authorizeTraining($training);
        $report = TrainingActivityReport::firstOrCreate(['training_id' => $training->id]);
        $data = $this->reportData($training, $report); $values = $data['values'];
        $payload = [
            'pelatihan' => ['nama' => $values['nama_pelatihan'], 'angkatan' => $values['angkatan'], 'jenis' => $values['jenis_pelatihan'],
                'bidang' => $values['bidang_penyelenggara'], 'periode' => $values['periode_pelatihan'], 'lokasi' => $values['lokasi_pelatihan'],
                'metode' => $values['metode_pelatihan'], 'total_jp' => $values['total_jp'], 'total_oj' => $values['total_oj']],
            'statistik_agregat' => ['pendaftar' => $values['jumlah_pendaftar'], 'peserta_disetujui' => $values['jumlah_peserta'],
                'jumlah_instansi' => $values['jumlah_instansi'], 'rata_rata_kehadiran' => $values['rata_rata_kehadiran'],
                'hadir' => $values['jumlah_hadir'], 'izin' => $values['jumlah_izin'], 'sakit' => $values['jumlah_sakit'],
                'tanpa_keterangan' => $values['jumlah_tanpa_keterangan'], 'jumlah_pengajar' => $values['jumlah_pengajar']],
            'evaluasi_agregat' => ['level_1' => $values['nilai_evaluasi_l1'], 'level_2' => $values['nilai_evaluasi_l2'],
                'level_3' => $values['nilai_evaluasi_l3'], 'level_4' => $values['nilai_evaluasi_l4'],
                'ringkasan_per_bagian_l34' => $values['ringkasan_evaluasi_l34'],
                'jumlah_saran' => $values['jumlah_saran'], 'kesimpulan_admin_anonim' => $values['kesimpulan_evaluasi'], 'tindak_lanjut_penyelenggara' => $values['tindak_lanjut_evaluasi'],
                'pretest_level_2' => $values['nilai_pretest_l2'], 'selisih_pre_post' => $values['peningkatan_l2'],
                'responden_l1' => $values['responden_evaluasi_l1'], 'responden_l2' => $values['responden_evaluasi_l2'],
                'penyelenggara_l1' => $values['nilai_penyelenggara_l1'], 'pengajar_l1' => $values['nilai_pengajar_l1'],
                'indikator_l1' => $values['ringkasan_indikator_l1']],
            'pengajar_agregat' => collect($data['teachers'])->map(fn ($teacher) => ['label' => 'Pengajar '.$teacher['teacher_no'], 'sesi' => $teacher['teacher_sessions'], 'materi' => $teacher['teacher_topics'], 'jp' => $teacher['teacher_jp'], 'oj' => $teacher['teacher_oj']])->all(),
            'agenda_tanpa_identitas' => collect($data['schedules'])->map(fn ($schedule) => [
                'tanggal' => $schedule['schedule_date'], 'waktu' => $schedule['schedule_time'],
                'materi' => $schedule['schedule_activity'], 'durasi' => $schedule['schedule_duration']])->all(),
        ];
        $generation = AiGeneration::create([
            'training_id' => $training->id, 'user_id' => Auth::id(), 'feature' => 'training_activity_report',
            'model' => $ai->provider().':'.$ai->model(), 'source_hash' => hash('sha256', json_encode($payload)),
            'status' => 'processing', 'input_summary' => ['schedules' => count($data['schedules']),
                'participants_sent' => false, 'participant_identities_sent' => false],
        ]);
        try {
            $draft = $ai->generate($payload);
            $generation->update(['status' => 'completed', 'generated_content' => $draft, 'generated_at' => now()]);
            return back()->with('activity_report_ai_draft', $draft)->with('success', 'Draf narasi laporan berhasil dibuat. Periksa seluruh bagian sebelum menyimpan.');
        } catch (\Throwable $exception) {
            report($exception);
            $generation->update(['status' => 'failed', 'error_message' => mb_substr($exception->getMessage(), 0, 2000)]);
            return back()->with('activity_report_ai_error', $exception->getMessage())->with('error', 'AI belum dapat membuat draf laporan.');
        }
    }
    public function update(Request $request, Training $training)
    {
        $this->authorizeTraining($training);
        $rules = ['report_number' => 'nullable|string|max:255', 'signatory_name' => 'nullable|string|max:255', 'signatory_nip' => 'nullable|string|max:100', 'signatory_position' => 'nullable|string|max:255', 'approval_date' => 'nullable|date'];
        foreach (self::NARRATIVES as $field) {
            $rules[$field] = 'nullable|string|max:30000';
        }
        $data = $request->validate($rules);
        $data['updated_by'] = Auth::id();
        $data['status'] = 'draft';
        TrainingActivityReport::updateOrCreate(['training_id' => $training->id], $data);

        return back()->with('success', 'Narasi dan identitas laporan berhasil disimpan sebagai draft.');
    }

    public function uploadTemplate(Request $request, Training $training)
    {
        $this->authorizeTraining($training);
        $request->validate(['template' => 'required|file|mimes:docx|max:20480']);
        $report = TrainingActivityReport::firstOrCreate(['training_id' => $training->id]);
        $path = $request->file('template')->store('activity-report-templates', 'local');
        try {
            $processor = new TemplateProcessor(Storage::disk('local')->path($path));
            $variables = $processor->getVariables();
            abort_if(empty($variables), 422, 'Template tidak memiliki kode ${...}. Gunakan template contoh sebagai acuan.');
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            return back()->with('error', 'Template DOCX tidak dapat dibaca: '.$exception->getMessage());
        }
        if ($report->template_path) {
            Storage::disk('local')->delete($report->template_path);
        }
        $report->update(['template_path' => $path, 'updated_by' => Auth::id(), 'status' => 'draft']);

        return back()->with('success', 'Template laporan berhasil diunggah dan memuat '.count($variables).' kode.');
    }

    public function resetTemplate(Training $training)
    {
        $this->authorizeTraining($training);
        $report = TrainingActivityReport::firstOrCreate(['training_id' => $training->id]);
        if ($report->template_path) {
            Storage::disk('local')->delete($report->template_path);
        }
        $report->update(['template_path' => null, 'status' => 'draft', 'updated_by' => Auth::id()]);

        return back()->with('success', 'Template dikembalikan ke template standar sistem.');
    }

    public function storePhotos(Request $request, Training $training)
    {
        $this->authorizeTraining($training);
        $data = $request->validate([
            'photos' => 'required|array|min:1|max:20', 'photos.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'title' => 'required|string|max:255', 'caption' => 'nullable|string|max:1000',
            'category' => 'required|in:pembukaan,pembelajaran,diskusi,kegiatan_lapangan,evaluasi,penutupan,foto_bersama,sarana,lainnya', 'taken_at' => 'nullable|date',
        ]);
        $next = (int) TrainingActivityDocumentation::where('training_id', $training->id)->max('sort_order') + 1;
        foreach ($request->file('photos') as $photo) {
            TrainingActivityDocumentation::create([
                'training_id' => $training->id, 'title' => $data['title'], 'caption' => $data['caption'] ?? null,
                'category' => $data['category'], 'taken_at' => $data['taken_at'] ?? null,
                'file_path' => $photo->store('activity-documentation/'.$training->id, 'local'),
                'sort_order' => $next++, 'uploaded_by' => Auth::id(),
            ]);
        }
        TrainingActivityReport::where('training_id', $training->id)->update(['status' => 'draft', 'updated_by' => Auth::id()]);

        return back()->with('success', count($request->file('photos')).' foto dokumentasi berhasil ditambahkan.');
    }

    public function updatePhoto(Request $request, TrainingActivityDocumentation $documentation)
    {
        $this->authorizeTraining($documentation->training);
        $data = $request->validate(['title' => 'required|string|max:255', 'caption' => 'nullable|string|max:1000', 'category' => 'required|string|max:50', 'taken_at' => 'nullable|date', 'sort_order' => 'required|integer|min:0', 'include_in_report' => 'nullable|boolean', 'is_featured' => 'nullable|boolean']);
        $data['include_in_report'] = $request->boolean('include_in_report');
        $data['is_featured'] = $request->boolean('is_featured');
        if ($data['is_featured']) {
            TrainingActivityDocumentation::where('training_id', $documentation->training_id)->whereKeyNot($documentation->id)->update(['is_featured' => false]);
        }
        $documentation->update($data);
        TrainingActivityReport::where('training_id', $documentation->training_id)->update(['status' => 'draft', 'updated_by' => Auth::id()]);

        return back()->with('success', 'Informasi dokumentasi diperbarui.');
    }

    public function destroyPhoto(TrainingActivityDocumentation $documentation)
    {
        $this->authorizeTraining($documentation->training);
        Storage::disk('local')->delete($documentation->file_path);
        $documentation->delete();
        TrainingActivityReport::where('training_id', $documentation->training_id)->update(['status' => 'draft', 'updated_by' => Auth::id()]);

        return back()->with('success', 'Foto dokumentasi dihapus.');
    }

    public function viewPhoto(TrainingActivityDocumentation $documentation)
    {
        $this->authorizeTraining($documentation->training);
        abort_unless(Storage::disk('local')->exists($documentation->file_path), 404);

        return response()->file(Storage::disk('local')->path($documentation->file_path));
    }

    public function downloadTemplate(Training $training)
    {
        $this->authorizeTraining($training);
        $path = $this->buildDefaultTemplate(true, 20);

        return response()->download($path, 'template_laporan_kegiatan_'.Str::slug($training->nama_pelatihan, '_').'.docx')->deleteFileAfterSend(true);
    }

    public function generate(Request $request, Training $training)
    {
        $this->authorizeTraining($training);
        $request->validate(['format' => 'required|in:docx,pdf', 'finalize' => 'nullable|boolean']);
        $report = TrainingActivityReport::firstOrCreate(['training_id' => $training->id]);
        $photos = TrainingActivityDocumentation::where('training_id', $training->id)->where('include_in_report', true)->orderByDesc('is_featured')->orderBy('sort_order')->take(20)->get();
        $data = $this->reportData($training, $report);
        if ($request->boolean('finalize')) {
            $allPhotos = TrainingActivityDocumentation::where('training_id', $training->id)->get();
            $incomplete = collect($this->completeness($training, $report, $allPhotos, $data))->where('complete', false)->pluck('label');
            if ($incomplete->isNotEmpty()) {
                return back()->with('error', 'Belum dapat difinalisasi. Lengkapi: '.$incomplete->implode(', ').'.');
            }
        }
        $temporaryTemplate = null;
        $templatePath = $report->template_path && Storage::disk('local')->exists($report->template_path)
            ? Storage::disk('local')->path($report->template_path) : ($temporaryTemplate = $this->buildDefaultTemplate(false, $photos->count()));
        $processor = new TemplateProcessor($templatePath);
        $variables = $processor->getVariables();
        $version = ((int) $report->versions()->max('version')) + 1;
        $data['values']['versi_laporan'] = $version;

        foreach ($data['values'] as $key => $value) {
            if (in_array($key, $variables, true)) {
                $processor->setValue($key, $this->safe($value));
            }
        }
        $this->cloneRows($processor, $variables, 'participant_no', $data['participants']);
        $this->cloneRows($processor, $variables, 'schedule_no', $data['schedules']);
        $this->cloneRows($processor, $variables, 'attendance_no', $data['attendance_rows']);
        $this->cloneRows($processor, $variables, 'teacher_no', $data['teachers']);
        $this->cloneRows($processor, $variables, 'assessment_no', $data['assessment_rows']);
        $this->cloneRows($processor, $variables, 'document_no', $data['document_rows']);
        foreach (range(1, 20) as $number) {
            $photo = $photos->get($number - 1);
            if (in_array('foto_'.$number, $variables, true)) {
                if ($photo && Storage::disk('local')->exists($photo->file_path)) {
                    $processor->setImageValue('foto_'.$number, ['path' => Storage::disk('local')->path($photo->file_path), 'width' => 245, 'height' => 165, 'ratio' => true]);
                } else {
                    $processor->setValue('foto_'.$number, '-');
                }
            }
            foreach (['judul_foto_' => 'title', 'caption_foto_' => 'caption', 'tanggal_foto_' => 'taken_at'] as $prefix => $attribute) {
                $key = $prefix.$number;
                if (! in_array($key, $variables, true)) {
                    continue;
                }
                $value = $photo?->{$attribute};
                if ($attribute === 'taken_at') {
                    $value = $value?->translatedFormat('d F Y');
                }
                $processor->setValue($key, $this->safe($value ?: '-'));
            }
        }
        foreach ($processor->getVariables() as $unknown) {
            $processor->setValue($unknown, '-');
        }

        $tempDocx = tempnam(sys_get_temp_dir(), 'activity-report-').'.docx';
        $processor->saveAs($tempDocx);
        if ($temporaryTemplate) {
            @unlink($temporaryTemplate);
        }
        $baseName = 'Laporan_Kegiatan_'.Str::slug($training->nama_pelatihan, '_').'_v'.$version;
        $storedDocx = 'activity-reports/'.$training->id.'/'.$baseName.'.docx';
        Storage::disk('local')->put($storedDocx, file_get_contents($tempDocx));
        $storedPdf = null;
        $downloadPath = $tempDocx;

        if ($request->format === 'pdf') {
            $tempPdf = tempnam(sys_get_temp_dir(), 'activity-report-').'.pdf';
            try {
                Settings::setPdfRendererName(Settings::PDF_RENDERER_DOMPDF);
                Settings::setPdfRendererPath(base_path('vendor/dompdf/dompdf'));
                IOFactory::createWriter(IOFactory::load($tempDocx, 'Word2007'), 'PDF')->save($tempPdf);
                abort_unless(is_file($tempPdf) && filesize($tempPdf) > 0, 500, 'PDF gagal dibuat.');
            } catch (\Throwable $exception) {
                @unlink($tempDocx);
                @unlink($tempPdf);

                return back()->with('error', 'Konversi PDF gagal. Silakan gunakan Word atau sederhanakan elemen template: '.$exception->getMessage());
            }
            $storedPdf = 'activity-reports/'.$training->id.'/'.$baseName.'.pdf';
            Storage::disk('local')->put($storedPdf, file_get_contents($tempPdf));
            $downloadPath = $tempPdf;
        }

        TrainingActivityReportVersion::create(['training_activity_report_id' => $report->id, 'version' => $version, 'docx_path' => $storedDocx, 'pdf_path' => $storedPdf, 'snapshot' => $data['values'], 'generated_by' => Auth::id()]);
        $report->update(['status' => $request->boolean('finalize') ? 'final' : 'draft', 'updated_by' => Auth::id()]);
        DocumentController::archiveInternal($training->id, 'LAPORAN PENYELENGGARAAN PELATIHAN', $baseName.'.'.$request->format, file_get_contents($downloadPath), $request->format);
        if ($request->format === 'pdf') {
            @unlink($tempDocx);
        }

        return response()->download($downloadPath, $baseName.'.'.$request->format)->deleteFileAfterSend(true);
    }

    public function downloadVersion(TrainingActivityReportVersion $version, string $format)
    {
        $this->authorizeTraining($version->report->training);
        abort_unless(in_array($format, ['docx', 'pdf'], true), 404);
        $path = $format === 'pdf' ? $version->pdf_path : $version->docx_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }

    private function reportData(Training $training, TrainingActivityReport $report): array
    {
        Carbon::setLocale('id');
        $participants = $training->participants()->where('registration_status', 'approved')->orderBy('name')->get();
        $schedules = $training->schedules()->with('pengajar')->orderBy('date')->orderBy('start_time')->get();
        $learningSchedules = $schedules->where('schedule_type', '!=', 'break');
        $attendance = Attendance::whereIn('schedule_id', $learningSchedules->pluck('id'))->whereIn('participant_id', $participants->pluck('id'))->orderByDesc('id')->get()->unique(fn ($row) => $row->schedule_id.'|'.$row->participant_id);
        $l1All = EvaluationResultL1::with('question')->where('training_id', $training->id)->get();
        $imports = LevelOneRecapImport::where('training_id', $training->id)->latest('id')->get();
        $l1 = app(LevelOneEvaluationScores::class)->calculate($l1All, $imports);
        $l2 = app(ActivityReportLevelTwo::class)->build($training, $participants);
        $l34Data = $this->l34Summary($training);
        $interviews = PostEvaluationInterview::where('training_id', $training->id)
            ->whereIn('participant_id', $participants->pluck('id'))->where('status', 'completed')->get();
        $continuation = app(PostEvaluationService::class)->continuationRecap($interviews->map(fn ($interview) => [
            'interview' => $interview, 'continuation' => $interview->continuation, 'scores' => $interview->scores,
        ])->all());
        $quality = $training->qualityDocuments()->with('file')->get()->keyBy('requirement_key');
        $documents = collect(QualityManagementController::catalog())->flatMap(function ($group) use ($quality) {
            return collect($group['items'])->map(function ($label, $key) use ($group, $quality) {
                $record = $quality->get($key);

                return [
                    'document_group' => $group['label'], 'document_name' => $label,
                    'document_status' => match (true) {
                        $record?->is_required === false => 'Tidak berlaku',
                        $record?->file !== null => 'Tersedia',
                        default => 'Belum tercatat',
                    },
                    'document_file' => $record?->file?->display_name ?? '-',
                ];
            })->values();
        })->values()->map(fn ($row, $index) => ['document_no' => $index + 1] + $row)->all();
        $applicable = collect($documents)->where('document_status', '!=', 'Tidak berlaku');
        $qualityStatus = $applicable->where('document_status', 'Tersedia')->count().' dari '.$applicable->count().' dokumen yang berlaku tercatat memiliki berkas.';
        $reference = match ($training->program_evaluasi) {
            'PKP', 'PKA', 'PKN' => 'Keputusan Kepala LAN No. 2/K.1/PDP.07/2023 dan perubahannya, Keputusan Kepala LAN No. 433 Tahun 2024.',
            'LATSAR' => 'Keputusan Kepala LAN No. 581/K.1/PDP.07/2024 tentang Pedoman Penyelenggaraan Pelatihan Dasar CPNS.',
            default => 'Peraturan LAN No. 10 Tahun 2018 tentang Pengembangan Kompetensi PNS. Gunakan juga pedoman teknis khusus program yang berlaku untuk angkatan ini.',
        };
        $summary = EvaluationL1TextSummary::where('training_id', $training->id)->first();
        $totalSlots = $participants->count() * $learningSchedules->count();
        $present = $attendance->where('status', 'hadir')->count();
        $percent = $totalSlots ? round(($present / $totalSlots) * 100, 1) : null;
        $score = static fn ($value) => $value === null ? '-' : number_format($value, 1, ',', '.');
        $assessment = $l2['rows']->values()->map(fn ($row, $index) => [
            'assessment_no' => $index + 1, 'assessment_name' => $row['name'],
            'assessment_scores' => $l2['components']->map(fn ($component, $key) => $component['label'].' '.$score($row['scores'][$key] ?? null))->implode(' | '),
            'assessment_final' => $score($row['final']), 'assessment_status' => $row['status'],
            'assessment_rank' => $row['rank'] ?? '-',
        ])->all();
        $teachers = $learningSchedules->filter(fn ($row) => $row->pengajar || filled($row->pic))->groupBy(fn ($row) => $row->pengajar_id ? 'user:'.$row->pengajar_id : 'pic:'.trim($row->pic))->values()->map(fn ($items, $i) => ['teacher_no' => $i + 1, 'teacher_name' => $items->first()->pengajar?->name ?: $items->first()->pic, 'teacher_sessions' => $items->count(), 'teacher_topics' => $items->pluck('activity')->filter()->unique()->implode('; '), 'teacher_jp' => $items->where('duration_unit','JP')->sum('jp'), 'teacher_oj' => $items->where('duration_unit','OJ')->sum('jp')])->all();
        $values = [
            'nama_pelatihan' => $training->nama_pelatihan, 'angkatan' => $training->angkatan, 'jenis_pelatihan' => $training->program_evaluasi ?: '-',
            'bidang_penyelenggara' => $training->bidang, 'tahun_pelatihan' => Carbon::parse($training->tgl_mulai)->year, 'nomor_laporan' => $report->report_number ?: '-',
            'tanggal_mulai' => Carbon::parse($training->tgl_mulai)->translatedFormat('d F Y'), 'tanggal_selesai' => Carbon::parse($training->tgl_selesai)->translatedFormat('d F Y'),
            'periode_pelatihan' => Carbon::parse($training->tgl_mulai)->translatedFormat('d F Y').' s.d. '.Carbon::parse($training->tgl_selesai)->translatedFormat('d F Y'),
            'lokasi_pelatihan' => $training->lokasi ?: '-', 'metode_pelatihan' => $training->metode ?: '-',
            'kerjasama_pelatihan' => $training->kerjasama ?: '-', 'sumber_anggaran' => $training->sumber_anggaran ?: '-',
            'total_jp' => $schedules->where('schedule_type', '!=', 'break')->where('duration_unit', 'JP')->sum('jp'), 'total_oj' => $schedules->where('schedule_type', '!=', 'break')->where('duration_unit', 'OJ')->sum('jp'),
            'jumlah_pendaftar' => $training->participants()->count(), 'jumlah_peserta' => $participants->count(), 'jumlah_instansi' => $participants->pluck('instansi')->filter()->unique()->count(),
            'rata_rata_kehadiran' => $percent === null ? '-' : number_format($percent, 1, ',', '.').'%', 'jumlah_hadir' => $present, 'jumlah_izin' => $attendance->where('status', 'izin')->count(), 'jumlah_sakit' => $attendance->where('status', 'sakit')->count(),
            'jumlah_tanpa_keterangan' => max(0, $totalSlots - $attendance->whereIn('status',['hadir','izin','sakit'])->count()), 'jumlah_pengajar' => count($teachers),
            'nilai_evaluasi_l1' => $score($l1['average']),
            'sumber_evaluasi_l1' => $l1['usesImport'] ? 'Termasuk rekap impor' : 'Form evaluasi Integral',
            'nilai_evaluasi_l2' => $score($l2['final'] ?? $l2['post']),
            'nilai_akhir_l2' => $score($l2['final']), 'nilai_posttest_l2' => $score($l2['post']),
            'nilai_pretest_l2' => $score($l2['pre']), 'peningkatan_l2' => $score($l2['gain']),
            'jumlah_nilai_akhir_l2' => $l2['final_count'], 'status_penilaian_l2' => $l2['status'],
            'ringkasan_komponen_l2' => $l2['components']->map(fn ($item) => $item['label']
                .($item['weight'] === null ? '' : ' ('.$item['weight'].'%)')
                .': '.$score($item['average']).' ('.$item['count'].' peserta)')->implode(' | ') ?: '-',
            'responden_evaluasi_l1' => $l1['respondentIds']->count(), 'responden_evaluasi_l2' => $l2['count'],
            'nilai_penyelenggara_l1' => $score($l1['organizer']), 'nilai_pengajar_l1' => $score($l1['speaker']),
            'tindak_lanjut_evaluasi' => $summary?->follow_up ?: '-',
            'ringkasan_indikator_l1' => $l1['indicators']->map(fn ($item) => $item['label'].': '.$score($item['average']).'/100'
                .($item['responses'] === null ? '' : ' ('.$item['responses'].' jawaban)'))->implode(' | ') ?: '-',
            'nilai_evaluasi_l3' => $l34Data['level_3'], 'nilai_evaluasi_l4' => $l34Data['level_4'],
            'bagian_evaluasi_l3' => $l34Data['level_3_category'], 'bagian_evaluasi_l4' => $l34Data['level_4_category'],
            'ringkasan_evaluasi_l34' => $l34Data['narrative'],
            'wawancara_selesai_l34' => $interviews->count(),
            'ringkasan_wawancara_l34' => $interviews->isEmpty() ? 'Belum ada wawancara yang selesai.'
                : collect($continuation)->map(fn ($item) => $item['label'].': '.$item['yes'].' berlanjut, '.$item['no'].' tidak berlanjut, '
                    .$item['unknown'].' belum terisi, rerata '.$score($item['average_yes']))->implode(' | '),
            'acuan_lan' => $reference, 'status_dokumen_mutu' => $qualityStatus,
            'kesimpulan_evaluasi' => $summary?->conclusion ?: '-', 'jumlah_saran' => EvaluationResultL1::where('training_id', $training->id)->whereNotNull('note')->where('note', '!=', '')->count(),
            'nama_penandatangan' => $report->signatory_name ?: '-', 'nip_penandatangan' => $report->signatory_nip ?: '-', 'jabatan_penandatangan' => $report->signatory_position ?: '-',
            'tanggal_pengesahan' => $report->approval_date?->translatedFormat('d F Y') ?: '-', 'tanggal_generate' => now()->translatedFormat('d F Y H:i'),
        ];
        foreach ($l34Data['sections'] as $section) {
            $slug = Str::slug($section['name'], '_');
            $values['nilai_l34_'.$slug] = $section['average'] !== null ? number_format($section['average'], 1, ',', '.') : '-';
            $values['respons_l34_'.$slug] = $section['responses'];
        }
        foreach (self::NARRATIVES as $field) {
            $values['narasi_'.$field] = $report->{$field} ?: '-';
        }
        $values['narasi_tindak_lanjut'] = $values['narasi_follow_up'];
        foreach ([
            'latar_belakang' => 'background', 'dasar_hukum' => 'legal_basis', 'tujuan' => 'objectives',
            'pelaksanaan' => 'implementation', 'capaian' => 'achievements', 'kendala' => 'constraints',
            'kesimpulan' => 'conclusion', 'rekomendasi' => 'recommendations',
        ] as $alias => $field) {
            $values['narasi_'.$alias] = $values['narasi_'.$field];
        }

        return [
            'values' => $values,
            'participants' => $participants->values()->map(fn ($p, $i) => ['participant_no' => $i + 1, 'participant_name' => $p->name, 'participant_nip' => $p->nip_nik, 'participant_position' => $p->jabatan ?: '-', 'participant_institution' => $p->instansi ?: '-'])->all(),
            'schedules' => $schedules->values()->map(fn ($s, $i) => ['schedule_no' => $i + 1, 'schedule_date' => Carbon::parse($s->date)->translatedFormat('d M Y'), 'schedule_time' => substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5), 'schedule_activity' => $s->activity, 'schedule_teacher' => $s->pengajar?->name ?: ($s->pic ?: '-'), 'schedule_duration' => $s->schedule_type === 'break' ? 'Istirahat' : $s->duration_label])->all(),
            'teachers' => $teachers,
            'assessment_rows' => $assessment,
            'document_rows' => $documents,
            'evaluation_l34_sections' => $l34Data['sections'],
            'attendance_rows' => $participants->values()->map(function ($p, $i) use ($attendance, $learningSchedules) {
                $rows = $attendance->where('participant_id', $p->id);

                return ['attendance_no' => $i + 1, 'attendance_name' => $p->name, 'attendance_present' => $rows->where('status', 'hadir')->count(), 'attendance_leave' => $rows->where('status', 'izin')->count(), 'attendance_sick' => $rows->where('status', 'sakit')->count(), 'attendance_absent' => max(0, $learningSchedules->count() - $rows->whereIn('status',['hadir','izin','sakit'])->count())];
            })->all(),
        ];
    }

    private function l34Summary(Training $training): array
    {
        $dashboard = app(\App\Services\EvaluationL34DashboardService::class)->build($training);
        $sections = $dashboard['dashboardSections'];
        $narrative = $sections->map(function ($section) use ($dashboard) {
            $roles = $dashboard['averagesByRole']->map(function ($averages, $role) use ($dashboard, $section) {
                $value = $averages[$section['name']] ?? null;

                return $value === null ? null : $dashboard['roleLabels'][$role].' '.number_format($value, 1, ',', '.');
            })->filter()->implode(', ');

            return $section['name'].': '
                .($section['average'] === null ? 'belum tersedia nilai skala' : 'rata-rata '.number_format($section['average'], 1, ',', '.').'/100')
                .' ('.$section['responses'].' jawaban berskala, '.$section['qualitative'].' kualitatif)'
                .($roles === '' ? '' : ' · '.$roles);
        })->implode(' | ');
        return [
            'level_3' => $dashboard['l3Average'] === null ? '-' : number_format($dashboard['l3Average'],1,',','.'),
            'level_4' => $dashboard['l4Average'] === null ? '-' : number_format($dashboard['l4Average'],1,',','.'),
            'level_3_category' => $dashboard['l3Category'], 'level_4_category' => $dashboard['l4Category'],
            'sections' => $sections, 'narrative' => $narrative ?: 'Belum tersedia hasil Evaluasi Level 3 dan Level 4.',
        ];
    }
    private function completeness(Training $training, TrainingActivityReport $report, $photos, array $data): array
    {
        $filled = collect(self::NARRATIVES)->filter(fn ($field) => filled($report->{$field}))->count();

        return [
            ['label' => 'Identitas pelatihan', 'complete' => filled($training->nama_pelatihan) && filled($training->tgl_mulai)],
            ['label' => 'Jadwal pelatihan', 'complete' => count($data['schedules']) > 0],
            ['label' => 'Peserta disetujui', 'complete' => count($data['participants']) > 0],
            ['label' => 'Narasi admin ('.$filled.'/'.count(self::NARRATIVES).')', 'complete' => $filled === count(self::NARRATIVES)],
            ['label' => 'Dokumentasi terpilih', 'complete' => $photos->where('include_in_report', true)->isNotEmpty()],
            ['label' => 'Penandatangan', 'complete' => filled($report->signatory_name) && filled($report->signatory_position)],
        ];
    }

    private function cloneRows(TemplateProcessor $processor, array $variables, string $anchor, array $rows): void
    {
        if (! in_array($anchor, $variables, true)) {
            return;
        }
        if (empty($rows)) {
            $prefix = str_replace('_no', '_', $anchor);
            $empty = collect($variables)->filter(fn ($variable) => str_starts_with($variable, $prefix))->mapWithKeys(fn ($variable) => [$variable => '-'])->all();
            $rows = [array_replace($empty, [$anchor => '-', str_replace('_no', '_name', $anchor) => 'Belum tersedia'])];
        }
        $processor->cloneRow($anchor, count($rows));
        foreach ($rows as $index => $row) {
            foreach ($row as $key => $value) {
                $processor->setValue($key.'#'.($index + 1), $this->safe($value));
            }
        }
    }

    private function buildDefaultTemplate(bool $withGuide, int $photoCount): string
    {
        $word = new PhpWord;
        $section = $word->addSection(['marginTop' => 900, 'marginBottom' => 900, 'marginLeft' => 1000, 'marginRight' => 1000]);
        $section->addText('LAPORAN KEGIATAN PELATIHAN', ['bold' => true, 'size' => 18], ['alignment' => 'center']);
        $section->addText('${nama_pelatihan}', ['bold' => true, 'size' => 16], ['alignment' => 'center']);
        $section->addText('Angkatan ${angkatan}', ['size' => 12], ['alignment' => 'center']);
        $section->addText('${periode_pelatihan}', [], ['alignment' => 'center']);
        $section->addText('Nomor laporan: ${nomor_laporan}', [], ['alignment' => 'center']);
        $section->addTextBreak(5);
        $section->addText('${bidang_penyelenggara}', ['bold' => true], ['alignment' => 'center']);
        $section->addText('${tahun_pelatihan}', ['bold' => true], ['alignment' => 'center']);
        $section->addPageBreak();
        foreach ([['I. PENDAHULUAN', 'Latar Belakang', '${narasi_background}', 'Dasar Hukum', '${narasi_legal_basis}', 'Maksud dan Tujuan', '${narasi_objectives}'], ['II. PELAKSANAAN', 'Uraian Pelaksanaan', '${narasi_implementation}', 'Capaian', '${narasi_achievements}', 'Kendala', '${narasi_constraints}'], ['III. TINDAK LANJUT', 'Tindak Lanjut', '${narasi_follow_up}', 'Kesimpulan', '${narasi_conclusion}', 'Rekomendasi', '${narasi_recommendations}']] as $chapter) {
            $section->addTitle(array_shift($chapter), 1);
            while ($chapter) {
                $section->addTitle(array_shift($chapter), 2);
                $section->addText(array_shift($chapter), [], ['alignment' => 'both']);
            }
        }
        $section->addTitle('IV. DATA PELAKSANAAN', 1);
        $section->addText('Pelaksanaan: ${periode_pelatihan} | Lokasi: ${lokasi_pelatihan} | Metode: ${metode_pelatihan}');
        $section->addText('Kerjasama: ${kerjasama_pelatihan} | Sumber anggaran: ${sumber_anggaran}');
        $section->addText('Peserta: ${jumlah_peserta} | Pengajar: ${jumlah_pengajar} | Kehadiran: ${rata_rata_kehadiran}');
        $section->addText('Program: ${jenis_pelatihan} | Pendaftar: ${jumlah_pendaftar} | Instansi asal: ${jumlah_instansi} | ${total_jp} JP / ${total_oj} OJ');
        $section->addTitle('Jadwal', 2);
        $table = $section->addTable(['borderSize' => 6, 'cellMargin' => 80]);
        foreach ([['No', 'Tanggal', 'Waktu', 'Kegiatan/Materi', 'Pengajar', 'JP/OJ'], ['${schedule_no}', '${schedule_date}', '${schedule_time}', '${schedule_activity}', '${schedule_teacher}', '${schedule_duration}']] as $row) {
            $table->addRow();
            foreach ($row as $value) {
                $table->addCell()->addText($value);
            }
        }
        $section->addTitle('Daftar Pengajar', 2);
        $table = $section->addTable(['borderSize' => 6, 'cellMargin' => 80]);
        foreach ([['No', 'Nama Pengajar', 'Sesi', 'Materi', 'JP', 'OJ'], ['${teacher_no}', '${teacher_name}', '${teacher_sessions}', '${teacher_topics}', '${teacher_jp}', '${teacher_oj}']] as $row) {
            $table->addRow();
            foreach ($row as $value) $table->addCell()->addText($value);
        }
        $section->addTitle('Rekap Kehadiran', 2);
        $section->addText('Hadir: ${jumlah_hadir} | Izin: ${jumlah_izin} | Sakit: ${jumlah_sakit} | Tanpa keterangan/belum tercatat: ${jumlah_tanpa_keterangan}');
        $section->addText('Rekap menghitung peserta disetujui pada sesi selain istirahat; angka merupakan pasangan peserta dan sesi, bukan jumlah orang unik.');
        $table = $section->addTable(['borderSize' => 6, 'cellMargin' => 80]);
        foreach ([['No', 'Peserta', 'Hadir', 'Izin', 'Sakit', 'Tanpa keterangan/belum tercatat'], ['${attendance_no}', '${attendance_name}', '${attendance_present}', '${attendance_leave}', '${attendance_sick}', '${attendance_absent}']] as $row) {
            $table->addRow();
            foreach ($row as $value) $table->addCell()->addText($value);
        }
        $section->addTitle('Peserta', 2);
        $table = $section->addTable(['borderSize' => 6, 'cellMargin' => 80]);
        foreach ([['No', 'Nama', 'NIP/NIK', 'Jabatan', 'Instansi'], ['${participant_no}', '${participant_name}', '${participant_nip}', '${participant_position}', '${participant_institution}']] as $row) {
            $table->addRow();
            foreach ($row as $value) {
                $table->addCell()->addText($value);
            }
        }
        $section->addTitle('Hasil Evaluasi', 2);
        $section->addText('Level 1: ${nilai_evaluasi_l1} | Nilai akhir Level 2: ${nilai_akhir_l2} | Level 3: ${nilai_evaluasi_l3} | Level 4: ${nilai_evaluasi_l4}');
        $section->addText('Acuan program: ${acuan_lan}');
        $section->addText('Dokumen penjaminan mutu: ${status_dokumen_mutu}');
        $section->addText('Ringkasan seluruh bagian Evaluasi Level 3 dan 4', ['bold' => true]);
        $section->addText('${ringkasan_evaluasi_l34}');
        $section->addText('Wawancara pascapelatihan selesai: ${wawancara_selesai_l34}');
        $section->addText('${ringkasan_wawancara_l34}');
        $section->addText('Level 1 - Penyelenggara: ${nilai_penyelenggara_l1} | Pengajar: ${nilai_pengajar_l1} | Responden: ${responden_evaluasi_l1}');
        $section->addText('Sumber Level 1: ${sumber_evaluasi_l1}');
        $section->addText('Rincian indikator Level 1: ${ringkasan_indikator_l1}');
        $section->addText('${status_penilaian_l2}');
        $section->addText('Level 2 - Pre-test: ${nilai_pretest_l2} | Post-test: ${nilai_posttest_l2} | Selisih berpasangan: ${peningkatan_l2}');
        $section->addText('Nilai akhir rata-rata: ${nilai_akhir_l2} | Peserta dengan nilai akhir: ${jumlah_nilai_akhir_l2}');
        $section->addText('${ringkasan_komponen_l2}');
        $section->addTitle('Rekap Penilaian Peserta', 2);
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 60]);
        $table->addRow(null, ['tblHeader' => true]);
        foreach (['No.', 'Nama', 'Nilai komponen', 'Akhir', 'Status', 'Peringkat akhir'] as $heading) {
            $table->addCell()->addText($heading, ['bold' => true]);
        }
        $table->addRow();
        foreach (['assessment_no', 'assessment_name', 'assessment_scores', 'assessment_final', 'assessment_status', 'assessment_rank'] as $code) {
            $table->addCell()->addText('${'.$code.'}');
        }
        $section->addTitle('Rangkuman Penyelenggara', 2);
        $section->addText('${kesimpulan_evaluasi}');
        $section->addText('Tindak lanjut penyelenggara: ${tindak_lanjut_evaluasi}');
        $section->addTitle('Daftar Dokumen Penjaminan Mutu', 2);
        $section->addText('${status_dokumen_mutu}');
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 60]);
        $table->addRow(null, ['tblHeader' => true]);
        foreach (['No.', 'Tahap', 'Dokumen', 'Status', 'Berkas'] as $heading) {
            $table->addCell()->addText($heading, ['bold' => true]);
        }
        $table->addRow();
        foreach (['document_no', 'document_group', 'document_name', 'document_status', 'document_file'] as $code) {
            $table->addCell()->addText('${'.$code.'}');
        }
        $section->addPageBreak();
        $section->addTitle('V. DOKUMENTASI KEGIATAN', 1);
        if ($photoCount === 0) {
            $section->addText('Belum ada foto dokumentasi terpilih.');
        }
        for ($i = 1; $i <= $photoCount; $i++) {
            $section->addText('${foto_'.$i.'}', [], ['alignment' => 'center']);
            $section->addText('${judul_foto_'.$i.'} — ${caption_foto_'.$i.'}', ['italic' => true], ['alignment' => 'center']);
            if ($i % 2 === 0 && $i < $photoCount) {
                $section->addPageBreak();
            }
        }
        $section->addPageBreak();
        $section->addText('Tanggal pengesahan: ${tanggal_pengesahan}', [], ['alignment' => 'right']);
        $section->addText('${jabatan_penandatangan}', [], ['alignment' => 'right']);
        $section->addTextBreak(3);
        $section->addText('${nama_penandatangan}', ['bold' => true], ['alignment' => 'right']);
        $section->addText('NIP. ${nip_penandatangan}', [], ['alignment' => 'right']);
        if ($withGuide) {
            $section->addPageBreak();
            $section->addTitle('PANDUAN KODE TEMPLATE (hapus halaman ini sebelum template digunakan)', 1);
            $table = $section->addTable(['borderSize' => 6, 'cellMargin' => 80]);
            foreach ($this->templateCodes() as $item) {
                $table->addRow();
                $table->addCell(3500)->addText('${'.$item['code'].'}');
                $table->addCell(6500)->addText($item['description']);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'activity-template-').'.docx';
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }

    private function templateCodes(): array
    {
        $codes = [
            'nama_pelatihan' => 'Nama pelatihan', 'angkatan' => 'Angkatan', 'bidang_penyelenggara' => 'Bidang penyelenggara', 'periode_pelatihan' => 'Rentang tanggal', 'lokasi_pelatihan' => 'Lokasi', 'metode_pelatihan' => 'Metode',
            'jumlah_peserta' => 'Jumlah peserta disetujui', 'jumlah_instansi' => 'Jumlah instansi', 'total_jp' => 'Total JP', 'total_oj' => 'Total OJ', 'rata_rata_kehadiran' => 'Persentase kehadiran',
            'nilai_evaluasi_l1' => 'Rata-rata Level 1', 'nilai_evaluasi_l2' => 'Ringkasan Level 2 (nilai akhir jika tersedia, atau posttest)', 'nilai_evaluasi_l3' => 'Rata-rata Level 3 sesuai program', 'nilai_evaluasi_l4' => 'Rata-rata Level 4 sesuai program', 'ringkasan_evaluasi_l34' => 'Narasi ringkas seluruh bagian Evaluasi L3/L4', 'kesimpulan_evaluasi' => 'Kesimpulan evaluasi admin',
            'narasi_background' => 'Latar belakang', 'narasi_legal_basis' => 'Dasar hukum', 'narasi_objectives' => 'Tujuan', 'narasi_implementation' => 'Pelaksanaan', 'narasi_achievements' => 'Capaian', 'narasi_constraints' => 'Kendala', 'narasi_follow_up' => 'Tindak lanjut', 'narasi_conclusion' => 'Kesimpulan', 'narasi_recommendations' => 'Rekomendasi',
            'participant_no' => 'Anchor baris tabel peserta', 'participant_name' => 'Nama peserta', 'participant_nip' => 'NIP/NIK peserta', 'participant_position' => 'Jabatan peserta', 'participant_institution' => 'Instansi peserta',
            'schedule_no' => 'Anchor baris tabel jadwal', 'schedule_date' => 'Tanggal sesi', 'schedule_time' => 'Jam sesi', 'schedule_activity' => 'Materi/kegiatan', 'schedule_teacher' => 'Pengajar', 'schedule_duration' => 'Jumlah JP/OJ',
            'foto_1' => 'Foto dokumentasi pertama (tersedia foto_1 s.d. foto_20)', 'judul_foto_1' => 'Judul foto pertama', 'caption_foto_1' => 'Keterangan foto pertama', 'nama_penandatangan' => 'Nama penandatangan', 'nip_penandatangan' => 'NIP penandatangan', 'jabatan_penandatangan' => 'Jabatan penandatangan', 'tanggal_generate' => 'Waktu generate laporan',
        ];

        $codes += [
            'acuan_lan' => 'Referensi pedoman sesuai program',
            'status_dokumen_mutu' => 'Ketersediaan dokumen penjaminan mutu',
            'sumber_evaluasi_l1' => 'Sumber nilai Level 1',
            'nilai_posttest_l2' => 'Rerata posttest Level 2',
            'nilai_akhir_l2' => 'Rerata nilai akhir Level 2',
            'jumlah_nilai_akhir_l2' => 'Jumlah peserta dengan nilai akhir',
            'status_penilaian_l2' => 'Sumber dan status penilaian Level 2',
            'ringkasan_komponen_l2' => 'Bobot, rerata dan jumlah nilai per komponen',
            'wawancara_selesai_l34' => 'Jumlah wawancara pascapelatihan selesai',
            'ringkasan_wawancara_l34' => 'Rekap keberlanjutan dan nilai dari wawancara selesai',
            'kerjasama_pelatihan' => 'Model kerjasama pelatihan',
            'sumber_anggaran' => 'Sumber anggaran pelatihan',
            'nomor_laporan' => 'Nomor laporan kegiatan',
            'tanggal_pengesahan' => 'Tanggal pengesahan laporan',
            'jenis_pelatihan' => 'Program evaluasi pelatihan',
            'jumlah_pendaftar' => 'Jumlah peserta yang terdaftar',
            'assessment_no' => 'Anchor tabel nilai peserta',
            'assessment_name' => 'Nama peserta yang dinilai',
            'assessment_scores' => 'Nilai per komponen',
            'assessment_final' => 'Nilai akhir',
            'assessment_status' => 'Predikat atau status',
            'assessment_rank' => 'Peringkat akhir hasil rapat',
            'document_no' => 'Anchor tabel dokumen penjaminan mutu',
            'document_group' => 'Tahap dokumen',
            'document_name' => 'Nama dokumen',
            'document_status' => 'Status dokumen',
            'document_file' => 'Nama berkas penjaminan mutu',
            'jumlah_hadir' => 'Total kehadiran peserta-sesi', 'jumlah_izin' => 'Total izin peserta-sesi', 'jumlah_sakit' => 'Total sakit peserta-sesi', 'jumlah_tanpa_keterangan' => 'Tanpa keterangan/belum tercatat',
            'nilai_pretest_l2' => 'Rerata pre-test Level 2', 'peningkatan_l2' => 'Selisih rerata post-test dan pre-test',
            'nilai_penyelenggara_l1' => 'Rerata Level 1 penyelenggara', 'nilai_pengajar_l1' => 'Rerata Level 1 pengajar',
            'responden_evaluasi_l1' => 'Jumlah responden Level 1', 'responden_evaluasi_l2' => 'Jumlah peserta dinilai Level 2',
            'ringkasan_indikator_l1' => 'Rincian indikator dashboard Level 1', 'tindak_lanjut_evaluasi' => 'Tindak lanjut rangkuman penyelenggara',
            'teacher_no' => 'Anchor tabel pengajar', 'teacher_name' => 'Nama pengajar', 'teacher_sessions' => 'Jumlah sesi mengajar', 'teacher_topics' => 'Materi pengajar', 'teacher_jp' => 'Total JP pengajar', 'teacher_oj' => 'Total OJ pengajar',
            'attendance_no' => 'Anchor tabel kehadiran', 'attendance_name' => 'Nama peserta pada rekap kehadiran', 'attendance_present' => 'Sesi hadir', 'attendance_leave' => 'Sesi izin', 'attendance_sick' => 'Sesi sakit', 'attendance_absent' => 'Sesi tanpa keterangan/belum tercatat',
        ];
        foreach (Question::l34SubCategoryOptions() as $section) {
            if (str_starts_with($section, 'Data Diri')) {
                continue;
            }
            $slug = Str::slug($section, '_');
            $codes['nilai_l34_'.$slug] = 'Rata-rata '.$section.' (jika berbentuk skor)';
            $codes['respons_l34_'.$slug] = 'Jumlah jawaban pada bagian '.$section;
        }
        return collect($codes)->map(fn ($description, $code) => compact('code', 'description'))->values()->all();
    }

    private function safe($value): string
    {
        return htmlspecialchars((string) ($value ?? '-'), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function authorizeTraining(Training $training): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->role === 'superadmin' || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang)), 403);
    }
}
