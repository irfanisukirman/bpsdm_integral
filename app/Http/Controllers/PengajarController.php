<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Models\Folder;
use App\Models\Pengajar;
use App\Models\PengajarScheduleDocument;
use App\Models\Schedule;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings as WordSettings;
use PhpOffice\PhpWord\Writer\Word2007;

class PengajarController extends Controller
{
    public function trainingSpeakers(Training $training)
    {
        $this->authorizeTrainingManager($training);
        $schedules = $training->schedules()->with(['pengajar.pengajar', 'pengajarDocuments'])
            ->orderBy('date')->orderBy('start_time')->get();
        $speakers = $schedules->filter(fn (Schedule $schedule) => $schedule->pengajar !== null)
            ->groupBy('pengajar_id')->map(function (Collection $sessions) {
                $teacher = $sessions->first()->pengajar;

                return [
                    'teacher' => $teacher,
                    'sessions' => $sessions,
                    'biodata' => $this->speakerBiodata($teacher),
                    'files' => $this->speakerFiles($teacher, $sessions),
                ];
            })->sortBy(fn (array $speaker) => $speaker['teacher']->name, SORT_NATURAL | SORT_FLAG_CASE);
        $manualSpeakers = $schedules->filter(fn (Schedule $schedule) => !$schedule->pengajar && filled($schedule->pic))
            ->groupBy('pic')->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);

        return view('trainings.speakers', compact('training', 'speakers', 'manualSpeakers'));
    }

    public function downloadTrainingSpeaker(Training $training, User $teacher)
    {
        $this->authorizeTrainingManager($training);
        $disk = Storage::disk('public');
        $files = $this->assignedSpeakerFiles($training, $teacher);
        $temporaryFile = tempnam(sys_get_temp_dir(), 'narasumber-');
        abort_if($temporaryFile === false, 500);
        $zip = new \ZipArchive;
        try {
            abort_unless($zip->open($temporaryFile, \ZipArchive::OVERWRITE) === true, 500);
            try {
                abort_unless($zip->addFromString('Biodata Narasumber.docx', $this->speakerBiodataWord($training, $teacher)), 500);
                foreach ($files as $file) {
                    if ($file['available']) {
                        $name = Str::slug($file['label']).'.'.pathinfo($file['path'], PATHINFO_EXTENSION);
                        abort_unless($zip->addFile($disk->path($file['path']), $file['directory'].'/'.$name), 500);
                    }
                }
            } finally {
                $closed = $zip->close();
            }
            abort_unless($closed, 500);
        } catch (\Throwable $exception) {
            unlink($temporaryFile);
            throw $exception;
        }

        return response()->download($temporaryFile, 'kelengkapan-'.Str::slug($teacher->name).'-'.$teacher->id.'.zip')
            ->deleteFileAfterSend();
    }

    public function downloadTrainingSpeakerFile(Training $training, User $teacher, string $fileKey)
    {
        $this->authorizeTrainingManager($training);
        $file = $this->assignedSpeakerFiles($training, $teacher)[$fileKey] ?? null;
        abort_unless($file && $file['available'], 404);

        $filename = Str::slug($file['label']).'.'.pathinfo($file['path'], PATHINFO_EXTENSION);

        return Storage::disk('public')->download($file['path'], $filename);
    }

    public function uploadTrainingSpeakerRequirements(Request $request, Training $training, User $teacher)
    {
        $this->authorizeTrainingManager($training);
        abort_unless($training->schedules()->where('pengajar_id', $teacher->id)->exists(), 404);

        return $this->saveRequirements($request, $training, $teacher);
    }

    public function uploadTrainingSpeakerSession(Request $request, Training $training, User $teacher, Schedule $schedule)
    {
        $this->authorizeTrainingManager($training);
        abort_unless((int) $schedule->training_id === (int) $training->id
            && (int) $schedule->pengajar_id === (int) $teacher->id, 404);

        return $this->saveSessionDocuments($request, $schedule, $teacher);
    }

    private function assignedSpeakerFiles(Training $training, User $teacher): array
    {
        $sessions = $training->schedules()->where('pengajar_id', $teacher->id)->with('pengajarDocuments')
            ->orderBy('date')->orderBy('start_time')->get();
        abort_if($sessions->isEmpty(), 404);

        return $this->speakerFiles($teacher, $sessions);
    }

    private function authorizeTrainingManager(Training $training): void
    {
        $user = Auth::user();
        abort_unless($user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang), 403);
    }

    private function speakerBiodata(User $teacher): array
    {
        return [
            'Nama' => $teacher->name,
            'NIP/NIK' => $teacher->nip ?: ($teacher->nip_nik ?: ($teacher->nik ?: '—')),
            'Jabatan' => $teacher->jabatan ?: '—',
            'Pangkat/Golongan' => $teacher->pengajar?->pangkat_golongan ?: ($teacher->golongan ?: '—'),
            'Instansi' => $teacher->pengajar?->instansi ?: ($teacher->instansi ?: '—'),
            'Nomor NPWP' => $teacher->pengajar?->npwp ?: '—',
            'Nomor Rekening' => $teacher->pengajar?->nomor_rekening ?: '—',
            'Nama Bank' => $teacher->pengajar?->nama_bank ?: '—',
            'Rekening Atas Nama' => $teacher->pengajar?->nama_rekening ?: '—',
            'Pengalaman Mengajar' => $teacher->pengajar?->pengalaman_mengajar ?: '—',
            'Riwayat Sertifikasi' => $teacher->pengajar?->riwayat_sertifikasi ?: '—',
        ];
    }

    private function speakerBiodataWord(Training $training, User $teacher): string
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'biodata-');
        abort_if($temporaryFile === false, 500);
        $previousEscaping = WordSettings::isOutputEscapingEnabled();
        WordSettings::setOutputEscapingEnabled(true);

        try {
            $word = new PhpWord;
            $section = $word->addSection();
            $section->addText('Biodata Narasumber', ['bold' => true, 'size' => 16]);
            $section->addText($training->nama_pelatihan);
            foreach ($this->speakerBiodata($teacher) as $label => $value) {
                $section->addText($label, ['bold' => true], ['spaceBefore' => 120, 'spaceAfter' => 0]);
                $text = $section->addTextRun();
                foreach (preg_split('/\R/u', (string) $value) ?: [(string) $value] as $index => $line) {
                    if ($index > 0) {
                        $text->addTextBreak();
                    }
                    $text->addText($line);
                }
            }

            (new Word2007($word))->save($temporaryFile);
            $content = file_get_contents($temporaryFile);
            abort_unless($content !== false && $content !== '', 500);

            return $content;
        } finally {
            WordSettings::setOutputEscapingEnabled($previousEscaping);
            unlink($temporaryFile);
        }
    }

    private function speakerFiles(User $teacher, Collection $sessions): array
    {
        $disk = Storage::disk('public');
        $files = [];
        $addFiles = function ($record, string $directory, string $section, array $fields) use (&$files, $disk) {
            foreach ($fields as $column => $label) {
                $path = $record?->{$column};
                $key = hash('sha256', $directory.'/'.$column);
                $files[$key] = ['label' => $label, 'section' => $section, 'directory' => $directory,
                    'path' => $path, 'available' => filled($path) && $disk->exists($path)];
            }
        };
        $addFiles($teacher->pengajar, 'Dokumen Narasumber', 'Dokumen Narasumber', [
            'cv_path' => 'CV', 'sertifikat_path' => 'Sertifikat ToT', 'surat_tugas_path' => 'Surat Tugas',
        ]);
        foreach ($sessions as $session) {
            $document = $session->pengajarDocuments;
            $addFiles((int) $document?->user_id === (int) $teacher->id ? $document : null,
                'Sesi-'.$session->id, $session->activity.' · '.$session->date, [
                    'bahan_ajar_path' => 'Bahan Ajar', 'rbpmp_rp_path' => 'RBPMP/RP', 'bukti_mengajar_path' => 'Bukti Mengajar',
                ]);
        }

        return $files;
    }

    public function index()
    {
        $user = Auth::user();
        $this->ensureAccess($user);
        $trainings = Training::whereHas('schedules', fn ($query) => $query->where('pengajar_id', $user->id))
            ->with(['schedules' => fn ($query) => $query->where('pengajar_id', $user->id)->orderBy('date')->orderBy('start_time')])
            ->orderBy('tgl_mulai')->get();
        return view('pengajar.list', compact('trainings'));
    }

    public function biodata(Request $request)
    {
        $user = $request->user();
        $this->ensureAccess($user);
        $profile = $user->pengajar;

        return view('pengajar.biodata', compact('profile'));
    }

    public function saveBiodata(Request $request)
    {
        $user = $request->user();
        $this->ensureAccess($user);
        $data = $request->validate([
            'npwp' => 'nullable|string|max:50', 'nomor_rekening' => 'nullable|string|max:50',
            'nama_bank' => 'nullable|string|max:100', 'nama_rekening' => 'nullable|string|max:255',
            'pengalaman_mengajar' => 'nullable|string|max:5000',
            'riwayat_sertifikasi' => 'nullable|string|max:5000',
            'file_cv' => 'nullable|file|mimes:pdf|max:5120',
            'file_sertifikat' => 'nullable|file|mimes:pdf|max:5120',
        ]);

        $disk = Storage::disk('public');
        $newPaths = [];
        try {
            foreach (['file_cv' => 'cv_path', 'file_sertifikat' => 'sertifikat_path'] as $input => $column) {
                if ($request->hasFile($input)) {
                    $path = $request->file($input)->store('pengajar/kelengkapan', 'public');
                    abort_unless($path, 500);
                    $newPaths[$column] = $path;
                }
            }
            DB::transaction(function () use ($user, $data, $newPaths) {
                User::lockForUpdate()->findOrFail($user->id);
                Pengajar::updateOrCreate(['user_id' => $user->id], array_diff_key($data, array_flip([
                    'file_cv', 'file_sertifikat',
                ])) + $newPaths);
            });
        } catch (\Throwable $exception) {
            $disk->delete(array_values($newPaths));
            throw $exception;
        }

        return to_route('pengajar.biodata')->with('success', 'Biodata dan dokumen narasumber berhasil disimpan.');
    }

    public function manage(Training $training)
    {
        $user = Auth::user();
        $this->ensureAccess($user);
        abort_unless($training->schedules()->where('pengajar_id', $user->id)->exists(), 403);
        $user->load('pengajar');
        $schedules = $training->schedules()->with('pengajarDocuments')->where('pengajar_id', $user->id)
            ->orderBy('date')->orderBy('start_time')->get();
        $this->syncExistingRequirements($user, $training);
        return view('pengajar.index', compact('user', 'schedules', 'training'));
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();
        $this->ensureAccess($user);
        $data = $request->validate([
            'npwp' => 'required|string|max:50', 'nomor_rekening' => 'required|string|max:50',
            'nama_bank' => 'required|string|max:100', 'nama_rekening' => 'required|string|max:255',
        ]);
        Pengajar::updateOrCreate(['user_id' => $user->id], $data);
        return back()->with('success', 'Data administrasi pengajar berhasil disimpan.');
    }

    public function uploadRequirements(Request $request, Training $training)
    {
        $user = Auth::user();
        $this->ensureAccess($user);
        abort_unless($training->schedules()->where('pengajar_id', $user->id)->exists(), 403);
        return $this->saveRequirements($request, $training, $user);
    }

    private function saveRequirements(Request $request, Training $training, User $user)
    {
        $request->validate([
            'file_cv' => 'nullable|required_without_all:file_sertifikat,file_surat_tugas|file|mimes:pdf|max:5120',
            'file_sertifikat' => 'nullable|file|mimes:pdf|max:5120',
            'file_surat_tugas' => 'nullable|file|mimes:pdf|max:5120',
        ]);
        $fields = [
            'file_cv' => ['cv_path', 'CV PENGAJAR'], 'file_sertifikat' => ['sertifikat_path', 'SERTIFIKAT TOT PENGAJAR'],
            'file_surat_tugas' => ['surat_tugas_path', 'SURAT TUGAS PENGAJAR'],
        ];
        $this->saveDocuments($request, $training, $user, null, $fields);

        return back()->with('success', 'Kelengkapan dokumen pengajar berhasil diperbarui.');
    }

    public function uploadSession(Request $request, Schedule $schedule)
    {
        $user = Auth::user();
        $this->ensureAccess($user);
        abort_unless((int) $schedule->pengajar_id === (int) $user->id, 403);
        return $this->saveSessionDocuments($request, $schedule, $user);
    }

    private function saveSessionDocuments(Request $request, Schedule $schedule, User $user)
    {
        $request->validate([
            'bahan_ajar' => 'nullable|required_without_all:rbpmp_rp,bukti_mengajar|file|mimes:pdf,ppt,pptx,doc,docx,xls,xlsx|max:20480',
            'rbpmp_rp' => 'nullable|file|mimes:pdf,doc,docx|max:10240',
            'bukti_mengajar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
        ]);
        $fields = [
            'bahan_ajar' => ['bahan_ajar_path', 'BAHAN AJAR'], 'rbpmp_rp' => ['rbpmp_rp_path', 'RBPMP-RP'],
            'bukti_mengajar' => ['bukti_mengajar_path', 'BUKTI MENGAJAR'],
        ];
        $this->saveDocuments($request, $schedule->training, $user, $schedule, $fields);

        return back()->with('success', 'Dokumen administrasi sesi berhasil diperbarui.');
    }

    private function saveDocuments(Request $request, Training $training, User $user, ?Schedule $schedule, array $fields): void
    {
        $disk = Storage::disk('public');
        $newPaths = [];
        $oldPaths = [];
        try {
            DB::transaction(function () use ($request, $training, $user, $schedule, $fields, &$newPaths, &$oldPaths) {
                User::lockForUpdate()->findOrFail($user->id);
                if ($schedule) {
                    $current = Schedule::lockForUpdate()->findOrFail($schedule->id);
                    abort_unless((int) $current->pengajar_id === (int) $user->id
                        && (int) $current->training_id === (int) $training->id, 404);
                    $record = PengajarScheduleDocument::firstOrNew(['schedule_id' => $schedule->id]);
                    if ((int) $record->user_id !== (int) $user->id) {
                        $record->fill(['bahan_ajar_path' => null, 'rbpmp_rp_path' => null, 'bukti_mengajar_path' => null]);
                    }
                    $record->user_id = $user->id;
                } else {
                    abort_unless($training->schedules()->where('pengajar_id', $user->id)->exists(), 404);
                    $record = Pengajar::firstOrNew(['user_id' => $user->id]);
                }
                foreach ($fields as $input => [$column, $label]) {
                    if (!$request->hasFile($input)) continue;
                    $uploaded = $request->file($input);
                    $path = $uploaded->store($schedule ? 'pengajar/sesi' : 'pengajar/kelengkapan', 'public');
                    abort_unless($path, 500);
                    $newPaths[] = $path;
                    if ($record->{$column}) $oldPaths[] = $record->{$column};
                    $record->{$column} = $path;
                    $this->archiveUpload($user, $training, $schedule, $uploaded, $path, $label);
                }
                $record->save();
            });
        } catch (\Throwable $exception) {
            $disk->delete($newPaths);
            throw $exception;
        }

        foreach (array_unique($oldPaths) as $path) {
            if (!File::where('file_path', $path)->exists()) {
                $disk->delete($path);
            }
        }
    }

    private function ensureAccess($user): void
    {
        abort_unless($user?->canAccessNarasumberPortal(), 403);
    }

    private function archiveUpload($user, Training $training, ?Schedule $schedule, $uploadedFile, string $path, string $label): void
    {
        $root = Folder::firstOrCreate(['training_id' => $training->id, 'parent_id' => null],
            ['name' => $training->nama_pelatihan.' - Angkatan '.$training->angkatan, 'bidang' => $training->bidang, 'user_id' => $user->id]);
        if ($schedule) {
            $parent = Folder::firstOrCreate(['name' => 'ADMINISTRASI PENGAJAR', 'parent_id' => $root->id,
                'training_id' => $training->id, 'bidang' => $training->bidang], ['user_id' => $user->id]);
            $folder = Folder::firstOrCreate(['name' => Str::limit(Str::upper($user->name).' - '.$schedule->activity, 250, ''),
                'parent_id' => $parent->id, 'training_id' => $training->id, 'bidang' => $training->bidang], ['user_id' => $user->id]);
        } else {
            $parent = Folder::firstOrCreate(['name' => 'KELENGKAPAN NARASUMBER', 'parent_id' => $root->id,
                'training_id' => $training->id, 'bidang' => $training->bidang], ['user_id' => $user->id]);
            $folder = Folder::firstOrCreate(['name' => Str::upper($user->name), 'parent_id' => $parent->id,
                'training_id' => $training->id, 'bidang' => $training->bidang], ['user_id' => $user->id]);
        }
        File::where('folder_id', $folder->id)->where('display_name', 'like', $label.'.%')->delete();
        File::create(['folder_id' => $folder->id, 'display_name' => $label.'.'.$uploadedFile->getClientOriginalExtension(),
            'file_path' => $path, 'file_type' => $uploadedFile->getClientOriginalExtension(), 'file_size' => $uploadedFile->getSize(),
            'user_id' => $user->id]);
    }

    private function syncExistingRequirements($user, Training $training): void
    {
        $pengajar = $user->pengajar;
        if (!$pengajar) return;
        foreach (['cv_path' => 'CV PENGAJAR', 'sertifikat_path' => 'SERTIFIKAT TOT PENGAJAR', 'surat_tugas_path' => 'SURAT TUGAS PENGAJAR'] as $column => $label) {
            $path = $pengajar->{$column};
            if (!$path || !Storage::disk('public')->exists($path)) continue;
            $mock = new class($path) {
                public function __construct(private string $path) {}
                public function getClientOriginalExtension() { return pathinfo($this->path, PATHINFO_EXTENSION); }
                public function getSize() { return Storage::disk('public')->size($this->path); }
            };
            $this->archiveUpload($user, $training, null, $mock, $path, $label);
        }
    }
}
