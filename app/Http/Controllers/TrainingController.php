<?php

namespace App\Http\Controllers;

use App\Exports\LearningProgressSheet;
use App\Support\TrainingParticipantInstitution;
use App\Exports\ParticipantExport;
use App\Exports\ParticipantTemplateExport;
use App\Exports\ScheduleTemplateExport;
use App\Exports\TeacherMonitoringExport;
use App\Exports\TeacherScheduleExport;
use App\Exports\TrainingAnnualSummaryExport;
use App\Exports\TrainingEvaluationExport;
use App\Helpers\LogHelper;
use App\Imports\ParticipantImport;
use App\Imports\ScheduleImport;
use App\Models\Asset;
use App\Models\AssetBooking;
use App\Models\AssetLoanRequest;
use App\Models\EvaluationFormL1;
use App\Models\File;
use App\Models\Folder;
use App\Models\LearningOrganizer;
use App\Models\Participant;
use App\Models\Schedule;
use App\Models\Training;
use App\Models\User;
use App\Services\ProgramTrainingCopy;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class TrainingController extends Controller
{
    public function index(Request $request)
    {
        $programSpace = $request->route('program_space') ?? 'pelatihan';
        $user = $request->user();
        $isProgram = isset(Training::PROGRAM_SPACES[$programSpace]);
        $this->authorizeProgramMenu($user, $isProgram);
        $duplicateOrganizers = in_array($user->role, ['superadmin', 'admin_bidang'], true)
            ? LearningOrganizer::orderBy('name')->get(['id', 'name']) : collect();
        $organizers = $isProgram && $user->role === 'superadmin'
            ? LearningOrganizer::orderBy('name')->get(['id', 'name']) : collect();
        $baseQuery = $this->visibleTrainings($user)->where('program_space', $programSpace)
            ->when($organizers->isNotEmpty() && $request->filled('organizer'), function ($query) use ($request) {
                return $request->input('organizer') === 'integral'
                    ? $query->whereNull('learning_organizer_id')
                    : $query->where('learning_organizer_id', $request->integer('organizer'));
            });

        $today = now('Asia/Jakarta')->toDateString();
        $dashboardStats = [
            'total' => (clone $baseQuery)->count(),
            'ongoing' => (clone $baseQuery)->whereDate('tgl_mulai', '<=', $today)->whereDate('tgl_selesai', '>=', $today)->count(),
            'upcoming' => (clone $baseQuery)->whereDate('tgl_mulai', '>', $today)->count(),
            'completed' => (clone $baseQuery)->whereDate('tgl_selesai', '<', $today)->count(),
            'participants' => (clone $baseQuery)->withCount(['participants as approved_participants_count' => fn ($query) => $query->where('registration_status', 'approved')])->get()->sum('approved_participants_count'),
        ];
        $years = (clone $baseQuery)->selectRaw('SUBSTR(tgl_mulai, 1, 4) as year')->distinct()->orderByDesc('year')->pluck('year');

        $query = (clone $baseQuery)->with(['learningOrganizer:id,name', 'schedules' => fn ($query) => $query->orderBy('date')->orderBy('start_time')])
            ->withCount([
                'participants',
                'participants as approved_participants_count' => fn ($query) => $query->where('registration_status', 'approved'),
                'participants as pending_participants_count' => fn ($query) => $query->where('registration_status', 'pending'),
                'schedules as learning_schedules_count' => fn ($query) => $query->where(function ($query) {
                    $query->whereNull('schedule_type')->orWhere('schedule_type', '!=', 'break');
                }),
            ])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('nama_pelatihan', 'like', "%{$search}%")
                        ->orWhere('lokasi', 'like', "%{$search}%")
                        ->orWhere('bidang', 'like', "%{$search}%")
                        ->orWhere('angkatan', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), function ($query) use ($request, $today) {
                match ($request->status) {
                    'ongoing' => $query->whereDate('tgl_mulai', '<=', $today)->whereDate('tgl_selesai', '>=', $today),
                    'upcoming' => $query->whereDate('tgl_mulai', '>', $today),
                    'completed' => $query->whereDate('tgl_selesai', '<', $today),
                    default => null,
                };
            })
            ->when($request->filled('year'), fn ($query) => $query->whereYear('tgl_mulai', $request->integer('year')))
            ->when($request->filled('model'), fn ($query) => $query->where('model', $request->model));

        match ($request->input('sort', 'newest')) {
            'oldest' => $query->orderBy('tgl_mulai'),
            'name' => $query->orderBy('nama_pelatihan'),
            'start_soon' => $query->orderByRaw('CASE WHEN tgl_selesai >= ? THEN 0 ELSE 1 END', [$today])->orderBy('tgl_mulai'),
            default => $query->orderByDesc('tgl_mulai')->orderByDesc('id'),
        };

        $trainings = $query->paginate(12)->withQueryString();

        $organizerParticipantCount = $user->role === 'penyelenggara_pelatihan'
            ? $user->learningOrganizer?->participantDirectory()->count() : null;

        return view('trainings.index', compact('trainings', 'dashboardStats', 'years', 'programSpace', 'organizers', 'duplicateOrganizers', 'organizerParticipantCount'));
    }

    public function exportAnnualSummary(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['superadmin', 'admin_bidang'], true), 403);

        $filters = $request->validate([
            'year' => ['required', 'integer', 'digits:4', 'between:1000,9999'],
            'program_space' => ['nullable', Rule::in(array_keys(Training::PROGRAM_SPACES))],
        ]);
        $year = (int) $filters['year'];
        $trainings = $this->visibleTrainings($user)->where('program_space', $filters['program_space'] ?? 'pelatihan')->whereYear('tgl_mulai', $year)
            ->with(['stages' => fn ($query) => $query->orderBy('id')])
            ->withCount(['participants as approved_participants_count' => fn ($query) => $query->where('registration_status', 'approved')])
            ->orderBy('tgl_mulai')->orderBy('id');

        return Excel::download(
            new TrainingAnnualSummaryExport($trainings, now('Asia/Jakarta')->toDateString()),
            "ringkasan-pelatihan-{$year}.xlsx",
        );
    }

    private function visibleTrainings(User $user): Builder
    {
        $query = Training::query();
        return match ($user->role) {
            'superadmin' => $query,
            'penyelenggara_pelatihan' => $query->whereNotNull('learning_organizer_id')
                ->where('learning_organizer_id', $user->learning_organizer_id)
                ->whereIn('program_space', array_keys(Training::PROGRAM_SPACES)),
            default => $query->whereNull('learning_organizer_id')->where('bidang', $user->bidang),
        };
    }

    private function authorizeProgramMenu(User $user, bool $isProgram): void
    {
        if ($user->role === 'penyelenggara_pelatihan') {
            abort_unless($isProgram && $user->learning_organizer_id, 403);
        } elseif ($isProgram) {
            abort_unless(in_array($user->role, ['superadmin', 'admin_bidang'], true), 403);
        }
    }

    public function create(Request $request)
    {
        $programSpace = $request->validate(['program_space' => ['nullable', Rule::in(array_keys(Training::PROGRAM_SPACES))]])['program_space'] ?? null;
        $model = $programSpace ? 'standar' : $request->query('model', 'standar');
        $this->authorizeProgramMenu($request->user(), $programSpace !== null);

        return view('trainings.create', compact('model', 'programSpace'));
    }

    public function store(Request $request)
    {
        $programSpace = $request->input('program_space');
        $isProgramSpace = is_string($programSpace) && isset(Training::PROGRAM_SPACES[$programSpace]);
        $this->authorizeProgramMenu($request->user(), $isProgramSpace);
        if ($request->user()->role === 'penyelenggara_pelatihan') {
            $request->merge(['bidang' => $request->user()->learningOrganizer->name]);
        }
        if ($isProgramSpace) {
            $request->merge(['model' => 'standar']);
        }
        // 1. Validasi Input
        $rules = [
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'nama_pelatihan' => 'required',
            'bidang' => 'required',
            'model' => 'required',
            'program_space' => ['nullable', Rule::in(array_keys(Training::PROGRAM_SPACES))],
            'lokasi' => 'required',
            'angkatan' => 'required',
            'kerjasama' => ['nullable', Rule::in(Training::COOPERATION_OPTIONS)],
            'sumber_anggaran' => ['nullable', Rule::in(Training::FUNDING_SOURCE_OPTIONS)],
            'is_pemdi' => ['sometimes', 'required', 'boolean'],
            'jumlah_peserta' => 'required|numeric',
            'jp' => 'required|numeric',
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date',
        ];
        if ($isProgramSpace) {
            $rules['metode'] = ['required', Rule::in(array_keys(Training::PROGRAM_SPACE_METHODS))];
            $rules += $this->programRegistrationRules();
        } else {
            $rules['program_evaluasi'] = 'required|in:LATSAR,PKP,PKA,PKN,Teknis';
            $rules['special_audience'] = ['sometimes', 'required', Rule::in(array_keys(Training::SPECIAL_AUDIENCES))];
        }
        if (!$isProgramSpace && $request->model === 'standar') {
            $rules['metode'] = 'required';
        }
        $data = $request->validate($rules);
        if (filled($data['program_space'] ?? null)) {
            $data = $this->programRegistrationData($data);
        }
        $data['program_space'] ??= 'pelatihan';
        if ($request->user()->role === 'penyelenggara_pelatihan') {
            $data['learning_organizer_id'] = $request->user()->learning_organizer_id;
        }

        // Pelatihan yang dibuat Admin Bidang selalu mengikuti bidang akunnya.
        if (Auth::user()->role === 'admin_bidang') {
            abort_if(blank(Auth::user()->bidang), 422, 'Bidang akun Admin belum ditentukan.');
            $data['bidang'] = Auth::user()->bidang;
        }

        if ($request->model === 'blended') {
            $data['metode'] = 'blended';
        }

        // 2. Simpan Data Pelatihan
        $data['created_by'] = Auth::id();
        $training = $this->saveTrainingDetails(new Training, $data);

        // 3. LOGIKA OTOMATIS: BUAT FOLDER DOKUMEN
        Folder::create([
            'training_id' => $training->id,
            'name' => $training->nama_pelatihan.' - Angkatan '.$training->angkatan,
            'bidang' => $training->bidang,
            'user_id' => Auth::id(),
            'parent_id' => null,
            'is_public' => false,
        ]);

        // 4. Simpan Tahapan (Jika Blended)
        if ($request->model === 'blended' && $request->has('stages')) {
            foreach ($request->stages as $stage) {
                $training->stages()->create([
                    'nama_tahapan' => $stage['nama'],
                    'metode' => $stage['metode'],
                    'tgl_mulai' => $stage['mulai'],
                    'tgl_selesai' => $stage['selesai'],
                ]);
            }
        }

        LogHelper::record('Pelatihan', 'Membuat pelatihan & folder dokumen: '.$training->nama_pelatihan);

        return redirect()->route(Training::programListRoute($training->program_space))->with('success', 'Pelatihan dan Folder Dokumen berhasil dibuat.');
    }

    public function duplicateProgram(Request $request, Training $training, ProgramTrainingCopy $copier)
    {
        $this->authorizeTrainingEdit($training);
        $user = $request->user();
        $canChooseOrganizer = in_array($user->role, ['superadmin', 'admin_bidang'], true);
        $destinations = $canChooseOrganizer
            ? ['pelatihan' => 'Pelatihan Khusus Integral', ...Training::PROGRAM_SPACES]
            : Training::PROGRAM_SPACES;
        $data = $request->validate([
            'destination' => ['required', Rule::in(array_keys($destinations))],
            'duplicate_name' => ['nullable', 'string', 'max:255'],
            'destination_organizer' => ['nullable', 'string'],
            'destination_bidang' => ['nullable', 'string', 'max:255'],
        ]);

        $organizerId = $training->learning_organizer_id;
        $bidang = $training->bidang;
        if ($canChooseOrganizer) {
            $choice = $data['destination_organizer'] ?? ($organizerId ? (string) $organizerId : 'integral');
            if ($choice === 'integral') {
                $organizerId = null;
                $bidang = $user->role === 'admin_bidang' ? $user->bidang : ($data['destination_bidang'] ?? $training->bidang);
                if (blank($bidang) || ($training->learning_organizer_id && !in_array($bidang, \App\Models\Bidang::names(), true))
                    || (isset($data['destination_bidang']) && $user->role === 'superadmin' && !in_array($bidang, \App\Models\Bidang::names(), true))) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['duplicate' => 'Pilih bidang internal tujuan yang valid.']);
                }
            } else {
                if ($data['destination'] === 'pelatihan' || !ctype_digit($choice)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['duplicate' => 'Pelatihan Khusus dikelola oleh bidang internal Integral.']);
                }
                $organizer = LearningOrganizer::find($choice);
                if (!$organizer) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['duplicate' => 'Penyelenggara tujuan tidak ditemukan.']);
                }
                $organizerId = $organizer->id;
                $bidang = $organizer->name;
            }
        } else {
            abort_if(isset($data['destination_organizer']) && (string) $organizerId !== $data['destination_organizer'], 403);
        }

        $copier->create($training, $data['destination'], $data['duplicate_name'] ?? null, $user->id, $organizerId, $bidang);

        return to_route(Training::programListRoute($training->program_space))
            ->with('success', 'Salinan pelatihan dan ruang belajar berhasil dibuat di '.$destinations[$data['destination']].'.');
    }

    public function storeParticipant(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $this->authorizeTrainingEdit($training);
        if ($request->user()->role === 'penyelenggara_pelatihan') {
            $data = $request->validate(['participant_identity' => ['required', 'string', 'regex:/^[0-9]{16,18}$/D']]);
            $user = User::withRoles(['participant'])
                ->where('profile_category', $training->program_space === 'sistapraja' ? 'asn' : 'public')
                ->where('nip_nik', $data['participant_identity'])->limit(2)->get();
            if ($user->count() !== 1) {
                throw ValidationException::withMessages(['participant_identity' => 'Akun peserta dengan NIP/NIK dan kategori yang sesuai tidak ditemukan.']);
            }
            $user = $user->first();
        } else {
            $data = $request->validate(['user_id' => 'required|exists:users,id']);
            $user = User::withRoles(['participant'])->findOrFail($data['user_id']);
        }

        $added = DB::transaction(function () use ($id, $user) {
            $training = Training::lockForUpdate()->findOrFail($id);
            $this->authorizeTrainingEdit($training);
            if ($training->participants()->where(fn ($query) => $query->where('user_id', $user->id)
                ->orWhere('nip_nik', $user->nip_nik))->exists()) {
                return false;
            }

            $training->participants()->create([
                'user_id' => $user->id,
                'nip_nik' => $user->nip_nik,
                'name' => $user->name,
                'gender' => $user->gender,
                'phone' => $user->whatsapp,
                'jabatan' => $user->jabatan,
                'instansi' => $user->instansi,
                'provinsi' => $user->provinsi,
                'kabupaten_kota' => $user->kota,
                'kecamatan' => $user->kecamatan,
                'kelurahan' => $user->kelurahan,
                'status_kepegawaian' => $user->status_kepegawaian,
                'registration_status' => 'approved',
            ]);

            return true;
        });

        return $added ? back()->with('success', 'Peserta berhasil ditambahkan.')
            : back()->with('error', 'User tersebut sudah terdaftar pada pelatihan ini.');
    }

    public function showParticipants(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $this->authorizeTrainingEdit($training);
        $search = $request->query('search');

        $participants = Participant::with([...TrainingParticipantInstitution::RELATIONS, 'biodataFile', 'suratTugasFile', 'pasFotoFile'])
            ->where('training_id', $id)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'LIKE', "%$search%")
                        ->orWhere('nip_nik', 'LIKE', "%$search%")
                        ->orWhere('instansi', 'LIKE', "%$search%")
                        ->orWhereHas('user', fn ($user) => $user->where('instansi', 'like', "%$search%"))
                        ->orWhereHas('user.institutionUnit', fn ($unit) => $unit->where('name', 'like', "%$search%"))
                        ->orWhereHas('user.institutionExternalOption', fn ($option) => $option->where('name', 'like', "%$search%"));
                });
            })
            ->latest()
            ->paginate(10); // <--- UBAH DARI get() MENJADI paginate(10)

        $participantUnits = TrainingParticipantInstitution::units($participants->getCollection());

        $registeredUserIds = Participant::where('training_id', $id)->whereNotNull('user_id')->pluck('user_id');
        $registeredNips = Participant::where('training_id', $id)->whereNotNull('nip_nik')->pluck('nip_nik');
        $availableUsers = $request->user()->role === 'penyelenggara_pelatihan' ? collect() : User::withRoles(['participant'])
            ->whereNotNull('nip_nik')->where('nip_nik', '!=', '')
            ->whereNotIn('id', $registeredUserIds)
            ->whereNotIn('nip_nik', $registeredNips)
            ->orderBy('name')->get(['id', 'name', 'nip_nik', 'instansi']);

        $pendingParticipantsCount = Participant::where('training_id', $id)
            ->where('registration_status', 'pending')->count();

        $programSpace = $training->program_space;

        return view('trainings.participants', compact('training', 'participants', 'search', 'availableUsers', 'pendingParticipantsCount', 'participantUnits', 'programSpace'));
    }

    public function updateParticipant(Request $request, $id)
    {
        $participant = Participant::findOrFail($id);
        $this->authorizeTrainingEdit($participant->training);

        $request->validate([
            'nip_nik' => 'required|string|unique:participants,nip_nik,'.$id.',id,training_id,'.$participant->training_id,
            'name' => 'required|string|max:255',
            'gender' => 'required',
            'phone' => 'required|string|max:20',
            'jabatan' => 'required',
            'instansi' => 'required',
            'provinsi' => 'required',
            'kota' => 'required', // Disesuaikan
            'kecamatan' => 'required', // Ditambahkan
            'kelurahan' => 'required', // Ditambahkan
            'status_kepegawaian' => 'required|in:PNS,PPPK,PPPK-PW',
        ]);

        $participant->update([
            'nip_nik' => ltrim($request->nip_nik, "'"),
            'name' => $request->name,
            'gender' => $request->gender,
            'phone' => $request->phone,
            'jabatan' => $request->jabatan,
            'instansi' => $request->instansi,
            'provinsi' => $request->provinsi,
            'kabupaten_kota' => $request->kota, // Disesuaikan
            'kecamatan' => $request->kecamatan, // Ditambahkan
            'kelurahan' => $request->kelurahan, // Ditambahkan
            'status_kepegawaian' => $request->status_kepegawaian,
        ]);

        return redirect()->back()->with('success', 'Data peserta berhasil diperbarui.');
    }

    public function destroyParticipant($id)
    {
        $participant = Participant::with('training')->findOrFail($id);
        $user = Auth::user();
        abort_unless($participant->training && $user->canManageTraining($participant->training), 403);

        $fileIds = collect([
            $participant->biodata_file_id,
            $participant->surat_tugas_file_id,
            $participant->pas_foto_file_id,
        ])->filter()->unique()->values();
        $documentFiles = File::whereIn('id', $fileIds)->get();
        $participantName = $participant->name;
        $trainingName = $participant->training?->nama_pelatihan;

        DB::transaction(function () use ($participant, $fileIds) {
            DB::table('alumni_profiles')->where('participant_id', $participant->id)->delete();
            DB::table('attendances')->where('participant_id', $participant->id)->delete();
            DB::table('evaluation_results_l1')->where('participant_id', $participant->id)->delete();
            DB::table('evaluation_results_l2')->where('participant_id', $participant->id)->delete();
            DB::table('evaluation_results_l34')->where('participant_id', $participant->id)->delete();

            $participant->delete();

            foreach ($fileIds as $fileId) {
                $stillUsed = Participant::where('biodata_file_id', $fileId)
                    ->orWhere('surat_tugas_file_id', $fileId)
                    ->orWhere('pas_foto_file_id', $fileId)
                    ->exists();
                if (! $stillUsed) {
                    File::whereKey($fileId)->delete();
                }
            }
        });

        foreach ($documentFiles as $file) {
            if (! File::whereKey($file->id)->exists() && Storage::disk('public')->exists($file->file_path)) {
                Storage::disk('public')->delete($file->file_path);
            }
        }

        LogHelper::record('Peserta', 'Menghapus kepesertaan '.$participantName.' dari pelatihan '.$trainingName.' beserta seluruh data terkait.');

        return redirect()->back()->with('success', 'Peserta dan seluruh data terkait pada pelatihan ini berhasil dihapus.');
    }

    /**
     * MENAMPILKAN JADWAL & DAFTAR PENGAJAR
     */
    public function showSchedules($id)
    {
        $training = Training::findOrFail($id);

        // Eager load data relasi pengajar
        $schedules = Schedule::with(['pengajar', 'bookings.asset', 'assetLoanRequest'])
            ->where('training_id', $id)
            ->orderBy('date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        // Hanya akun Narasumber yang telah disetujui dan memiliki akses Pengajar.
        $pengajars = User::eligibleTeachers()
            ->orderBy('name', 'asc')
            ->get();
        $assets = Asset::where('is_active', true)->orderBy('name')->get();
        $reusableLoanRequests = $schedules->pluck('assetLoanRequest')->filter()
            ->sortByDesc('created_at')->values();

        return view('trainings.schedules', compact('training', 'schedules', 'pengajars', 'assets', 'reusableLoanRequests'));
    }

    public function importParticipants(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        $import = new ParticipantImport((int) $training->id);
        Excel::import($import, $request->file('file'));

        $rows = [
            ['HASIL IMPORT PESERTA'],
            ['Pelatihan', $training->nama_pelatihan],
            ['Waktu proses', now()->format('d-m-Y H:i:s')],
            ['Peserta ditambahkan', $import->participantsAdded],
            ['Akun baru dibuat', $import->accountsCreated],
            ['Dilewati', $import->skipped],
            ['Gagal', $import->failed],
            [],
            ['Baris Excel', 'NIP/NIK', 'Nama Lengkap', 'Instansi', 'Status', 'Username Login', 'Password Awal', 'Keterangan'],
            ...$import->results,
        ];

        $export = new class($rows) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\ShouldAutoSize, \Maatwebsite\Excel\Concerns\WithStyles {
            public function __construct(private array $rows) {}
            public function array(): array { return $this->rows; }
            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array
            {
                $sheet->mergeCells('A1:H1');
                $sheet->freezePane('A10');
                $sheet->getStyle('A1:H1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A9:H9')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                $sheet->getStyle('A9:H9')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF5065D5');
                $sheet->getStyle('B:B')->getNumberFormat()->setFormatCode('@');
                return [];
            }
        };

        $fileName = 'hasil-import-peserta-'.Str::slug($training->nama_pelatihan).'-'.now()->format('Ymd-His').'.xlsx';
        $path = 'participant-import-results/'.Auth::id().'/training-'.$training->id.'.xlsx';
        Excel::store($export, $path, 'local');
        $request->session()->put('participant_import_results.'.$training->id, [
            'path' => $path,
            'file_name' => $fileName,
            'participants_added' => $import->participantsAdded,
            'accounts_created' => $import->accountsCreated,
            'skipped' => $import->skipped,
            'failed' => $import->failed,
        ]);

        return redirect()->route('trainings.participants', $training->id)->with(
            'success',
            "Import berhasil diproses: {$import->participantsAdded} peserta ditambahkan, {$import->accountsCreated} akun baru, {$import->skipped} dilewati, dan {$import->failed} gagal. Unduh hasil import untuk melihat kredensial akun baru."
        );
    }

    public function downloadParticipantImportResult(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);

        $result = $request->session()->get('participant_import_results.'.$training->id);
        abort_if(!$result || empty($result['path']) || !Storage::disk('local')->exists($result['path']), 404, 'File hasil import tidak ditemukan. Silakan lakukan import kembali.');

        return Storage::disk('local')->download($result['path'], $result['file_name']);
    }
    public function downloadTemplate()
    {

        return Excel::download(
            new ParticipantTemplateExport,
            'template_peserta_integral.xlsx'
        );
    }

    /**
     * MENYIMPAN JADWAL BARU (DENGAN JP, LINK ZOOM & PENGAJAR)
     */
    public function storeSchedule(Request $request, $id)
    {
        $request->validate([
            'date' => 'required|date',
            'start_time' => 'required',
            'activity' => 'required|string|max:255',
            'schedule_type' => 'required|in:learning,break',
            'jp' => 'nullable|required_if:schedule_type,learning|integer|min:1|max:24',
            'duration_unit' => 'nullable|required_if:schedule_type,learning|in:JP,OJ',
            'break_end_time' => 'nullable|required_if:schedule_type,break|date_format:H:i|after:start_time',
            'link_zoom' => 'nullable|url:http,https|max:500',
            'pic' => 'nullable|required_if:schedule_type,learning|string|max:255',
            'pengajar_id' => [
                'nullable',
                \App\Support\UserRoles::existsRule('pengajar'),
            ],
            'venue_type' => 'nullable|required_if:schedule_type,learning|in:internal,external',
            'external_place' => 'nullable|string|max:255',
            'asset_ids' => 'nullable|required_if:venue_type,internal|array|min:1',
            'asset_ids.*' => 'integer|exists:assets,id',
            'loan_letter' => 'nullable|file|mimes:pdf|max:5120',
            'reuse_loan_request_id' => 'nullable|integer|exists:asset_loan_requests,id',
            'loan_purpose' => 'nullable|string|max:2000',
            'loan_contact' => 'nullable|string|max:255',
        ]);

        if ($request->schedule_type === 'learning' && $request->venue_type === 'external' && ! $request->filled('external_place') && ! $request->filled('link_zoom')) {
            throw ValidationException::withMessages([
                'external_place' => 'Isi tempat eksternal atau tautan Zoom/virtual meeting.',
            ]);
        }
        $reusedLoan = null;
        if ($request->venue_type === 'internal' && $request->filled('reuse_loan_request_id')) {
            $reusedLoan = AssetLoanRequest::with('requestable')->findOrFail($request->reuse_loan_request_id);
            abort_unless($reusedLoan->requestable instanceof Schedule && (int) $reusedLoan->requestable->training_id === (int) $id, 403);
        }
        if ($request->venue_type === 'internal' && ! $request->hasFile('loan_letter') && ! $reusedLoan) {
            throw ValidationException::withMessages(['loan_letter' => 'Unggah surat PDF atau pilih data peminjaman sebelumnya.']);
        }
        $loanData = null;
        if ($request->venue_type === 'internal') {
            if ($reusedLoan) {
                $letterPath = 'asset-loan-letters/'.Str::uuid().'.pdf';
                abort_unless(Storage::disk('local')->copy($reusedLoan->letter_path, $letterPath), 422, 'Surat peminjaman sebelumnya gagal disalin.');
                $loanData = ['letter_path' => $letterPath, 'purpose' => $reusedLoan->purpose, 'contact_person' => $reusedLoan->contact_person];
            } else {
                $loanData = ['letter_path' => $request->file('loan_letter')->store('asset-loan-letters'), 'purpose' => $request->loan_purpose, 'contact_person' => $request->loan_contact ?: $request->pic];
            }
        }

        $minutesPerUnit = $request->duration_unit === 'OJ' ? 60 : 45;
        $endTime = $request->schedule_type === 'break'
            ? Carbon::parse($request->break_end_time)->format('H:i:s')
            : Carbon::parse($request->start_time)->addMinutes(((int) $request->jp) * $minutesPerUnit)->format('H:i:s');

        $assetIds = array_values(array_unique(array_map('intval', $request->input('asset_ids', []))));
        $autoApprove = $request->schedule_type === 'learning'
            && $request->venue_type === 'internal'
            && $this->assetsPreviouslyApprovedForTraining((int) $id, $assetIds);
        if ($autoApprove) {
            $startAt = $request->date.' '.$request->start_time;
            $endAt = $request->date.' '.$endTime;
            foreach ($assetIds as $assetId) {
                if (AssetBooking::hasConflict($assetId, $startAt, $endAt)) {
                    throw ValidationException::withMessages(['asset_ids' => 'Aset '.Asset::find($assetId)?->name.' sudah digunakan pada waktu tersebut.']);
                }
            }
        }

        DB::transaction(function () use ($request, $id, $endTime, $loanData, $assetIds, $autoApprove) {
            $schedule = Schedule::create([
                'training_id' => $id,
                'date' => $request->date,
                'start_time' => $request->start_time,
                'end_time' => $endTime,
                'activity' => $request->activity,
                'schedule_type' => $request->schedule_type,
                'jp' => $request->schedule_type === 'learning' ? $request->jp : null,
                'duration_unit' => $request->schedule_type === 'learning' ? $request->duration_unit : null,
                'link_zoom' => $request->venue_type === 'external' ? $request->link_zoom : null,
                'pic' => $request->schedule_type === 'learning' ? $request->pic : 'Istirahat',
                'pengajar_id' => $request->schedule_type === 'learning' ? $request->pengajar_id : null,
                'venue_type' => $request->schedule_type === 'learning' ? $request->venue_type : 'external',
                'external_place' => $request->venue_type === 'external' ? $request->external_place : null,
            ]);
            if ($schedule->schedule_type === 'learning' && $schedule->venue_type === 'internal') {
                $schedule->assetLoanRequest()->create([
                    'asset_ids' => $assetIds,
                    'letter_path' => $loanData['letter_path'],
                    'purpose' => $loanData['purpose'], 'contact_person' => $loanData['contact_person'],
                    'attendee_count' => $schedule->training?->participants()->count(), 'status' => $autoApprove ? 'approved' : 'pending',
                    'submitted_by' => Auth::id(), 'reviewed_at' => $autoApprove ? now() : null,
                    'review_note' => $autoApprove ? 'Disetujui otomatis karena aset yang sama telah disetujui untuk pelatihan ini.' : null,
                ]);
                if ($autoApprove) {
                    foreach ($assetIds as $assetId) {
                        $schedule->bookings()->create(['asset_id' => $assetId, 'starts_at' => $schedule->date.' '.$schedule->start_time, 'ends_at' => $schedule->date.' '.$schedule->end_time, 'created_by' => Auth::id()]);
                    }
                }
            }
        });

        return redirect()->back()->with('success', $autoApprove ? 'Sesi jadwal berhasil ditambahkan dan aset otomatis disetujui karena sudah pernah disetujui pada pelatihan ini.' : 'Sesi jadwal berhasil ditambahkan.');
    }

    /**
     * MEMPERBARUI SESI JADWAL (DENGAN JP, LINK ZOOM & PENGAJAR)
     */
    public function updateSchedule(Request $request, $id)
    {
        $schedule = Schedule::findOrFail($id);
        $request->validate([
            'date' => 'required|date',
            'start_time' => 'required',
            'activity' => 'required|string|max:255',
            'schedule_type' => 'required|in:learning,break',
            'jp' => 'nullable|required_if:schedule_type,learning|integer|min:1|max:24',
            'duration_unit' => 'nullable|required_if:schedule_type,learning|in:JP,OJ',
            'break_end_time' => 'nullable|required_if:schedule_type,break|date_format:H:i|after:start_time',
            'link_zoom' => 'nullable|url:http,https|max:500',
            'pic' => 'nullable|required_if:schedule_type,learning|string|max:255',
            'pengajar_id' => [
                'nullable',
                \App\Support\UserRoles::existsRule('pengajar'),
            ],
            'venue_type' => 'nullable|required_if:schedule_type,learning|in:internal,external',
            'external_place' => 'nullable|string|max:255',
            'asset_ids' => 'nullable|required_if:venue_type,internal|array|min:1',
            'asset_ids.*' => 'integer|exists:assets,id',
            'loan_letter' => 'nullable|file|mimes:pdf|max:5120',
            'loan_purpose' => 'nullable|string|max:2000',
            'loan_contact' => 'nullable|string|max:255',
        ]);

        if ($request->schedule_type === 'learning' && $request->venue_type === 'external' && ! $request->filled('external_place') && ! $request->filled('link_zoom')) {
            throw ValidationException::withMessages([
                'external_place' => 'Isi tempat eksternal atau tautan Zoom/virtual meeting.',
            ]);
        }

        $minutesPerUnit = $request->duration_unit === 'OJ' ? 60 : 45;
        $endTime = $request->schedule_type === 'break'
            ? Carbon::parse($request->break_end_time)->format('H:i:s')
            : Carbon::parse($request->start_time)->addMinutes(((int) $request->jp) * $minutesPerUnit)->format('H:i:s');

        if ($request->venue_type === 'internal' && ! $schedule->assetLoanRequest && ! $request->hasFile('loan_letter')) {
            throw ValidationException::withMessages(['loan_letter' => 'Surat peminjaman PDF wajib diunggah.']);
        }
        $assetIds = array_values(array_unique(array_map('intval', $request->input('asset_ids', []))));
        $autoApprove = $request->schedule_type === 'learning'
            && $request->venue_type === 'internal'
            && $this->assetsPreviouslyApprovedForTraining((int) $schedule->training_id, $assetIds);
        if ($autoApprove) {
            $startAt = $request->date.' '.$request->start_time;
            $endAt = $request->date.' '.$endTime;
            foreach ($assetIds as $assetId) {
                if (AssetBooking::hasConflict($assetId, $startAt, $endAt, Schedule::class, $schedule->id)) {
                    throw ValidationException::withMessages(['asset_ids' => 'Aset '.Asset::find($assetId)?->name.' sudah digunakan pada waktu tersebut.']);
                }
            }
        }
        DB::transaction(function () use ($request, $schedule, $endTime, $assetIds, $autoApprove) {
            $training = Training::lockForUpdate()->findOrFail($schedule->training_id);
            $previousDate = $schedule->date;
            $schedule->update([
                'date' => $request->date,
                'start_time' => $request->start_time,
                'end_time' => $endTime,
                'activity' => $request->activity,
                'schedule_type' => $request->schedule_type,
                'jp' => $request->schedule_type === 'learning' ? $request->jp : null,
                'duration_unit' => $request->schedule_type === 'learning' ? $request->duration_unit : null,
                'link_zoom' => $request->venue_type === 'external' ? $request->link_zoom : null,
                'pic' => $request->schedule_type === 'learning' ? $request->pic : 'Istirahat',
                'pengajar_id' => $request->schedule_type === 'learning' ? $request->pengajar_id : null,
                'venue_type' => $request->schedule_type === 'learning' ? $request->venue_type : 'external',
                'external_place' => $request->venue_type === 'external' ? $request->external_place : null,
            ]);
            if ($schedule->venue_type === 'internal') {
                $loan = $schedule->assetLoanRequest;
                $path = $loan?->letter_path;
                if ($request->hasFile('loan_letter')) {
                    if ($path) {
                        Storage::disk('local')->delete($path);
                    }
                    $path = $request->file('loan_letter')->store('asset-loan-letters');
                }
                $schedule->bookings()->delete();
                $schedule->assetLoanRequest()->updateOrCreate([], [
                    'asset_ids' => $assetIds, 'letter_path' => $path,
                    'purpose' => $request->loan_purpose, 'contact_person' => $request->loan_contact ?: $request->pic,
                    'attendee_count' => $schedule->training?->participants()->count(), 'status' => $autoApprove ? 'approved' : 'pending',
                    'review_note' => $autoApprove ? 'Disetujui otomatis karena aset yang sama telah disetujui untuk pelatihan ini.' : null,
                    'submitted_by' => Auth::id(), 'reviewed_by' => null, 'reviewed_at' => $autoApprove ? now() : null,
                ]);
                if ($autoApprove) {
                    foreach ($assetIds as $assetId) {
                        $schedule->bookings()->create(['asset_id' => $assetId, 'starts_at' => $schedule->date.' '.$schedule->start_time, 'ends_at' => $schedule->date.' '.$schedule->end_time, 'created_by' => Auth::id()]);
                    }
                }
            } else {
                if ($schedule->assetLoanRequest?->letter_path) {
                    Storage::disk('local')->delete($schedule->assetLoanRequest->letter_path);
                }
                $schedule->assetLoanRequest()->delete();
                $schedule->bookings()->delete();
            }
            if ($previousDate !== $schedule->date) {
                $attendance = app(\App\Services\LearningAttendance::class);
                $attendance->syncDaily($training, $previousDate);
                $attendance->syncDaily($training, $schedule->date);
            }
        });

        return redirect()->back()->with('success', $autoApprove ? 'Jadwal diperbarui dan penggunaan aset tetap disetujui otomatis.' : 'Jadwal berhasil diperbarui.');
    }

    public function destroySchedule($id)
    {
        $schedule = Schedule::findOrFail($id);
        DB::transaction(function () use ($schedule) {
            $training = Training::lockForUpdate()->findOrFail($schedule->training_id);
            $schedule->bookings()->delete();
            if ($schedule->assetLoanRequest?->letter_path) {
                Storage::disk('local')->delete($schedule->assetLoanRequest->letter_path);
            }
            $schedule->assetLoanRequest()->delete();
            $schedule->delete();
            app(\App\Services\LearningAttendance::class)->syncDaily($training, $schedule->date);
        });

        return redirect()->back()->with('success', 'Sesi jadwal berhasil dihapus.');
    }

    private function assetsPreviouslyApprovedForTraining(int $trainingId, array $assetIds): bool
    {
        if ($assetIds === []) {
            return false;
        }
        $scheduleIds = Schedule::where('training_id', $trainingId)->pluck('id');
        $approvedAssetIds = AssetLoanRequest::where('requestable_type', Schedule::class)
            ->whereIn('requestable_id', $scheduleIds)
            ->where('status', 'approved')
            ->get()->flatMap(fn ($loan) => array_map('intval', $loan->asset_ids ?? []))->unique();

        return collect($assetIds)->every(fn ($assetId) => $approvedAssetIds->contains((int) $assetId));
    }
    private function syncScheduleAssets(Schedule $schedule, array $assetIds): void
    {
        $assetIds = $schedule->venue_type === 'internal' ? array_values(array_unique($assetIds)) : [];
        $start = $schedule->date.' '.$schedule->start_time;
        $end = $schedule->date.' '.$schedule->end_time;
        foreach ($assetIds as $assetId) {
            if (AssetBooking::hasConflict((int) $assetId, $start, $end, Schedule::class, $schedule->id)) {
                $asset = Asset::find($assetId);
                throw ValidationException::withMessages([
                    'asset_ids' => 'Aset '.$asset?->name.' sudah digunakan oleh kegiatan lain pada waktu tersebut.',
                ]);
            }
        }
        $schedule->bookings()->delete();
        foreach ($assetIds as $assetId) {
            $schedule->bookings()->create(['asset_id' => $assetId, 'starts_at' => $start, 'ends_at' => $end, 'created_by' => Auth::id()]);
        }
    }

    public function downloadSchedulePdf($id)
    {
        $user = Auth::user();
        $training = Training::findOrFail($id);

        // Query dasar jadwal pelatihan
        $schedulesQuery = $training->schedules()
            ->with('pengajar')
            ->orderBy('date', 'asc')
            ->orderBy('start_time', 'asc');

        // PENGECEKAN ROLE PENGGUNA
        $isPengajar = ($user && $user->role === 'pengajar');

        if ($isPengajar) {
            // 1. JIKA PENGAJAR: Hanya ambil jadwal sesi yang ditugaskan ke dirinya sendiri
            $schedules = $schedulesQuery->where('pengajar_id', $user->id)->get();
            $pdfTitle = 'JADWAL MENGAJAR TENAGA PENGAJAR / FASILITATOR';

            // Nama file khusus pengajar
            $cleanPengajarName = strtoupper(str_replace(' ', '_', preg_replace('/[^A-Za-z0-9\-]/', '', $user->name)));
            $fileName = 'JADWAL_MENGAJAR_'.$cleanPengajarName.'_'.str_replace(' ', '_', $training->nama_pelatihan).'.pdf';
        } else {
            // 2. JIKA ADMIN / PESERTA: Ambil seluruh sesi jadwal lengkap
            $schedules = $schedulesQuery->get();
            $pdfTitle = 'JADWAL KEGIATAN PELATIHAN';
            $fileName = 'JADWAL_PELATIHAN_'.str_replace(' ', '_', $training->nama_pelatihan).'.pdf';
        }

        // Generate PDF
        $pdf = Pdf::loadView('trainings.pdf_schedule', compact(
            'training',
            'schedules',
            'isPengajar',
            'pdfTitle',
            'user'
        ));
        $pdf->setPaper('a4', 'landscape');

        $fileContent = $pdf->output();

        // Otomatis arsipkan ke folder dokumen HANYA jika didownload oleh Admin (dokumen master)
        if (! $isPengajar) {
            DocumentController::archiveInternal(
                $training->id,
                'JADWAL PELATIHAN',
                $fileName,
                $fileContent,
                'pdf'
            );
        }

        return response()->streamDownload(function () use ($fileContent) {
            echo $fileContent;
        }, $fileName);
    }

    public function edit($id)
    {
        $training = Training::with('stages')->findOrFail($id);
        $this->authorizeTrainingEdit($training);
        $model = $training->model;

        $programSpace = $training->program_space;
        return view('trainings.edit', compact('training', 'model', 'programSpace'));
    }

    public function update(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $this->authorizeTrainingEdit($training);

        if ($training->learning_organizer_id) {
            $request->merge(['bidang' => $training->learningOrganizer->name]);
        }

        $isProgramSpace = isset(Training::PROGRAM_SPACES[$training->program_space]);
        $rules = [
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'nama_pelatihan' => 'required',
            'bidang' => 'required',
            'lokasi' => 'required',
            'angkatan' => 'required',
            'kerjasama' => ['nullable', Rule::in(Training::COOPERATION_OPTIONS)],
            'sumber_anggaran' => ['nullable', Rule::in(Training::FUNDING_SOURCE_OPTIONS)],
            'is_pemdi' => ['sometimes', 'required', 'boolean'],
            'jumlah_peserta' => 'required|numeric',
            'jp' => 'required|numeric',
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date',
        ];

        if ($isProgramSpace) {
            $rules['metode'] = ['required', Rule::in(array_keys(Training::PROGRAM_SPACE_METHODS))];
            $rules += $this->programRegistrationRules();
        } else {
            $rules['program_evaluasi'] = 'required|in:LATSAR,PKP,PKA,PKN,Teknis';
            $rules['special_audience'] = ['sometimes', 'required', Rule::in(array_keys(Training::SPECIAL_AUDIENCES))];
        }
        if (!$isProgramSpace && $training->model === 'standar') {
            $rules['metode'] = 'required';
        }

        $data = $request->validate($rules);
        if ($isProgramSpace) {
            $data = $this->programRegistrationData($data);
        }

        if (Auth::user()->role === 'admin_bidang') {
            abort_if(blank(Auth::user()->bidang), 422, 'Bidang akun Admin belum ditentukan.');
            $data['bidang'] = Auth::user()->bidang;
        }

        $training = $this->saveTrainingDetails($training, $data);

        Folder::where('training_id', $training->id)->whereNull('parent_id')->update([
            'name' => $training->nama_pelatihan.' - Angkatan '.$training->angkatan,
        ]);

        if ($training->model === 'blended' && $request->has('stages')) {
            $training->stages()->delete();
            foreach ($request->stages as $stage) {
                $training->stages()->create([
                    'nama_tahapan' => $stage['nama'],
                    'metode' => $stage['metode'],
                    'tgl_mulai' => $stage['mulai'],
                    'tgl_selesai' => $stage['selesai'],
                ]);
            }
        }

        if ($isProgramSpace) {
            return to_route('trainings.program-details', $training)->with('success',
                filled($data['registration_password_encrypted'] ?? null)
                    ? 'Data pelatihan dan kata sandi pendaftaran berhasil disimpan.'
                    : 'Data pelatihan berhasil diperbarui.');
        }

        return redirect()->route(Training::programListRoute($training->program_space))->with('success', 'Data pelatihan berhasil diperbarui.');
    }

    public function registrationPassword(Training $training)
    {
        $this->authorizeTrainingEdit($training);
        abort_unless(isset(Training::PROGRAM_SPACES[$training->program_space]) && $training->registration_mode === 'public', 404);

        try {
            $password = $training->registration_password_encrypted;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            $password = null;
        }
        if (blank($password) || !$training->registration_password_hash) {
            return response()->json(['message' => 'Sandi lama tidak dapat ditampilkan. Masukkan sandi baru untuk menggantinya.'], 404)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->json(['password' => $password])->header('Cache-Control', 'private, no-store');
    }

    private function programRegistrationRules(): array
    {
        return [
            'registration_mode' => ['sometimes', 'required', Rule::in(array_keys(Training::REGISTRATION_MODES))],
            'password' => ['exclude_unless:registration_mode,public', 'nullable', 'string', 'max:72'],
        ];
    }

    private function programRegistrationData(array $data): array
    {
        if (isset($data['registration_mode'])) {
            if ($data['registration_mode'] === 'public' && filled($data['password'] ?? null)) {
                $data['registration_password_hash'] = \Illuminate\Support\Facades\Hash::make($data['password']);
                $data['registration_password_encrypted'] = $data['password'];
            } elseif ($data['registration_mode'] !== 'public') {
                $data['registration_password_hash'] = null;
                $data['registration_password_encrypted'] = null;
            }
        }
        unset($data['password']);

        return $data;
    }

    private function saveTrainingDetails(Training $training, array $data): Training
    {
        $thumbnail = $data['thumbnail'] ?? null;
        unset($data['thumbnail']);
        if (!$thumbnail) {
            $training->fill($data)->save();
            return $training;
        }

        $path = $thumbnail->store('trainings/thumbnails', 'public');
        if (!$path) {
            throw ValidationException::withMessages(['thumbnail' => 'Thumbnail gagal disimpan. Coba unggah kembali.']);
        }

        try {
            [$saved, $previous] = DB::transaction(function () use ($training, $data, $path) {
                $record = $training->exists ? Training::lockForUpdate()->findOrFail($training->id) : $training;
                $previous = $record->thumbnail_path;
                $record->fill($data)->forceFill(['thumbnail_path' => $path])->save();

                return [$record, $previous];
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        if ($previous) Storage::disk('public')->delete($previous);

        return $saved;
    }

    public function updateEvaluationOpeningDate(Request $request, Training $training, string $level)
    {
        $this->authorizeTrainingEdit($training);
        [$field, $page] = match ($level) {
            '1' => ['evaluation_l1_opens_on', 'evall1.index'],
            '34' => ['evaluation_l34_opens_on', 'evall34.index'],
            default => abort(404),
        };
        $date = $request->validate(['opens_on' => ['required', 'date_format:Y-m-d']], [], [
            'opens_on' => 'tanggal mulai pengisian',
        ])['opens_on'];

        $training->update([$field => $date]);

        return to_route($page, $training)->with('evaluation_schedule_saved', 'Jadwal pengisian berhasil disimpan.');
    }

    private function authorizeTrainingEdit(Training $training): void
    {
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);
    }

    public function destroy($id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);

        $participantIds = Participant::where('training_id', $training->id)->pluck('id');
        $scheduleIds = Schedule::where('training_id', $training->id)->pluck('id');

        // Ambil seluruh pohon folder, termasuk data lama yang training_id subfolder-nya kosong.
        $folderIds = Folder::where('training_id', $training->id)->pluck('id');
        do {
            $children = Folder::whereIn('parent_id', $folderIds)->whereNotIn('id', $folderIds)->pluck('id');
            if ($children->isNotEmpty()) {
                $folderIds = $folderIds->merge($children)->unique()->values();
            }
        } while ($children->isNotEmpty());

        $folderFiles = File::whereIn('folder_id', $folderIds)->get();
        $sessionDocuments = DB::table('pengajar_schedule_documents')->whereIn('schedule_id', $scheduleIds)->get();
        $monitoringEvidencePaths = DB::table('monitoring_results')
            ->where('training_id', $training->id)
            ->whereNotNull('evidence_file')
            ->pluck('evidence_file');
        $physicalPaths = $folderFiles->pluck('file_path')
            ->merge($sessionDocuments->flatMap(fn ($document) => [
                $document->bahan_ajar_path,
                $document->rbpmp_rp_path,
                $document->bukti_mengajar_path,
            ]))
            ->merge($monitoringEvidencePaths)
            ->filter()->unique()->values();
        $trainingName = $training->nama_pelatihan;

        DB::transaction(function () use ($training, $participantIds, $scheduleIds, $folderIds) {
            DB::table('asset_bookings')
                ->where('bookable_type', Schedule::class)
                ->whereIn('bookable_id', $scheduleIds)
                ->delete();
            DB::table('pengajar_schedule_documents')->whereIn('schedule_id', $scheduleIds)->delete();
            DB::table('attendances')->whereIn('participant_id', $participantIds)->delete();

            DB::table('evaluation_results_l1')
                ->where('training_id', $training->id)
                ->orWhereIn('participant_id', $participantIds)
                ->delete();
            DB::table('evaluation_results_l2')->whereIn('participant_id', $participantIds)->delete();
            DB::table('evaluation_results_l34')
                ->where('training_id', $training->id)
                ->orWhereIn('participant_id', $participantIds)
                ->delete();
            DB::table('alumni_profiles')
                ->where('training_id', $training->id)
                ->orWhereIn('participant_id', $participantIds)
                ->delete();

            DB::table('monitoring_results')->where('training_id', $training->id)->delete();
            DB::table('monitoring_summaries')->where('training_id', $training->id)->delete();
            DB::table('evaluation_forms')->where('training_id', $training->id)->delete();

            DB::table('training_forum_reads')->where('training_id', $training->id)->delete();
            DB::table('training_messages')->where('training_id', $training->id)->delete();
            DB::table('training_stages')->where('training_id', $training->id)->delete();

            File::whereIn('folder_id', $folderIds)->delete();
            $folders = Folder::whereIn('id', $folderIds)->get(['id', 'parent_id']);
            $depth = function ($folder) use ($folders) {
                $level = 0;
                $parentId = $folder->parent_id;
                while ($parentId && $level < 100) {
                    $level++;
                    $parentId = optional($folders->firstWhere('id', $parentId))->parent_id;
                }

                return $level;
            };
            foreach ($folders->sortByDesc($depth) as $folder) {
                Folder::whereKey($folder->id)->delete();
            }

            Participant::whereIn('id', $participantIds)->delete();
            Schedule::whereIn('id', $scheduleIds)->delete();

            $questionIds = DB::table('evaluation_questions')->where('training_id', $training->id)->pluck('id');
            DB::table('evaluation_results_l1')->whereIn('question_id', $questionIds)->delete();
            DB::table('evaluation_results_l34')->whereIn('question_id', $questionIds)->delete();
            DB::table('monitoring_results')->whereIn('question_id', $questionIds)->delete();
            DB::table('evaluation_questions')->whereIn('id', $questionIds)->delete();

            $training->delete();
        });

        if ($training->thumbnail_path) Storage::disk('public')->delete($training->thumbnail_path);

        foreach ($physicalPaths as $path) {
            $stillReferenced = File::where('file_path', $path)->exists()
                || DB::table('pengajars')->where('cv_path', $path)->orWhere('sertifikat_path', $path)->orWhere('surat_tugas_path', $path)->exists()
                || DB::table('pengajar_schedule_documents')->where('bahan_ajar_path', $path)->orWhere('rbpmp_rp_path', $path)->orWhere('bukti_mengajar_path', $path)->exists()
                || DB::table('monitoring_results')->where('evidence_file', $path)->exists();
            if (! $stillReferenced && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        LogHelper::record('Pelatihan', 'Menghapus pelatihan '.$trainingName.' beserta peserta, evaluasi, monitoring, jadwal, forum, dan seluruh dokumen terkait.');

        return redirect()->route(Training::programListRoute($training->program_space))->with('success', 'Pelatihan dan seluruh data terkait berhasil dihapus dari sistem.');
    }

    public function exportEvaluation($id)
    {
        $training = Training::findOrFail($id);
        $export = new TrainingEvaluationExport($training);
        $fileName = 'HASIL_EVALUASI_L1_L2_'.str_replace(' ', '_', $training->nama_pelatihan).'.xlsx';

        $fileContent = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        DocumentController::archiveInternal($training->id, 'HASIL EVALUASI L1 L2', $fileName, $fileContent, 'xlsx');

        return response()->streamDownload(function () use ($fileContent) {
            echo $fileContent;
        }, $fileName);
    }

    public function generateNewCode($id)
    {
        $training = Training::findOrFail($id);
        $training->update(['invitation_code' => strtoupper(Str::random(6))]);

        return redirect()->back()->with('success', 'Kode Undangan diperbarui: '.$training->invitation_code);
    }

    public function setLmsLink(Request $request, $id)
    {
        $request->validate([
            'link_lms' => 'required|url',
        ], [
            'link_lms.url' => 'Format link tidak valid (gunakan http:// atau https://)',
        ]);

        $training = Training::findOrFail($id);
        $training->update(['link_lms' => $request->link_lms]);

        return redirect()->back()->with('success', 'Link LMS berhasil diperbarui.');
    }

    public function programDetails(Training $training)
    {
        $this->authorizeTrainingEdit($training);
        $programSpace = $training->program_space;
        abort_unless(isset(Training::PROGRAM_SPACES[$programSpace]), 404);
        $training->load('stages');
        $workplaces = LearningProgressSheet::groupOptions($training, false);
        $municipalities = LearningProgressSheet::groupOptions($training, true);

        return view('trainings.program-manage', compact('training', 'programSpace', 'workplaces', 'municipalities'));
    }

    public function manage($id)
    {
        $training = Training::withCount(['participants', 'executionNotes'])->with(['schedules', 'identityCardSetting'])->findOrFail($id);
        $user = Auth::user();
        abort_unless(
            $user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang),
            403
        );
        $programSpace = $training->program_space;
        if (isset(Training::PROGRAM_SPACES[$programSpace])) {
            return to_route('trainings.program-details', $training);
        }
        // Ambil data evaluasi L1 untuk pengecekan status di Hub jika diperlukan
        $formsL1 = EvaluationFormL1::where('training_id', $id)->get();
        $organizerFolder = Folder::where('training_id', $training->id)
            ->where('name', 'KELENGKAPAN PENYELENGGARA')
            ->whereNotNull('parent_id')
            ->first();
        $organizerDocuments = $organizerFolder
            ? $organizerFolder->files()->with('user')->latest()->get()
            : collect();
        $organizerDocumentsCount = $organizerDocuments->count();

        return view('trainings.manage', compact(
            'training', 'formsL1', 'organizerFolder', 'organizerDocuments', 'organizerDocumentsCount'
        ));
    }

    public function executionNotes(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless(
            $user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang),
            403
        );

        $isTechnical = \App\Support\EvaluationProgram::normalize($training->program_evaluasi) === 'Teknis';
        $isPkp = $training->program_evaluasi === 'PKP';
        $showParticipation = $isTechnical && $request->query('tab') === 'keaktifan';
        $showPkpAssessment = $isPkp && $request->query('tab') === 'penilaian-pkp';
        $notes = null;
        $editingNote = null;
        $participants = null;
        $scoredCount = 0;

        if ($showParticipation) {
            $approved = $training->participants()->where('registration_status', 'approved');
            $scoredCount = (clone $approved)->whereNotNull('participation_score')->count();
            $participants = $approved->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        } elseif ($showPkpAssessment) {
            $participants = $training->participants()->where('registration_status', 'approved')
                ->with('pkpLevel2Assessment.coach')->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
        } else {
            $notes = $training->executionNotes()->with('author')->latest()->paginate(10);
            $editingNote = $request->filled('edit') ? $training->executionNotes()->findOrFail($request->query('edit')) : null;
        }

        return view('trainings.execution-notes.index', compact(
            'training', 'notes', 'editingNote', 'isTechnical', 'isPkp', 'showParticipation', 'showPkpAssessment', 'participants', 'scoredCount'
        ));
    }

    public function saveParticipationScore(Request $request, $id, int $participantId)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);
        abort_unless(\App\Support\EvaluationProgram::normalize($training->program_evaluasi) === 'Teknis', 404);
        $participant = $training->participants()->where('registration_status', 'approved')->findOrFail($participantId);
        $data = $request->validate([
            'participation_score' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], [], ['participation_score' => 'nilai keaktifan']);

        $participant->participation_score = $data['participation_score'];
        $participant->save();

        return back()->with('success', 'Nilai keaktifan berhasil disimpan.');
    }

    public function storeExecutionNote(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless(
            $user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang),
            403
        );

        $data = $request->validate([
            'note_title' => ['required', 'string', 'max:200'],
            'note_content' => ['required', 'string', 'max:10000'],
        ], [
            'note_title.required' => 'Judul catatan wajib diisi.',
            'note_content.required' => 'Isi catatan pelaksanaan wajib diisi.',
        ]);

        $training->executionNotes()->create([
            'title' => $data['note_title'],
            'note' => $data['note_content'],
            'created_by' => $user->id,
        ]);

        return redirect()->route('trainings.execution-notes.index', $training)
            ->with('success', 'Catatan pelaksanaan berhasil disimpan.');
    }
    public function updateExecutionNote(Request $request, $id, $noteId)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);
        $executionNote = $training->executionNotes()->findOrFail($noteId);
        $data = $request->validate([
            'note_title' => ['required', 'string', 'max:200'],
            'note_content' => ['required', 'string', 'max:10000'],
        ], [
            'note_title.required' => 'Judul catatan wajib diisi.',
            'note_content.required' => 'Isi catatan pelaksanaan wajib diisi.',
        ]);
        $executionNote->update(['title' => $data['note_title'], 'note' => $data['note_content']]);

        return redirect()->route('trainings.execution-notes.index', $training)
            ->with('success', 'Catatan pelaksanaan berhasil diperbarui.');
    }

    public function deleteExecutionNote($id, $noteId)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless($user->canManageTraining($training), 403);
        $training->executionNotes()->findOrFail($noteId)->delete();

        return redirect()->route('trainings.execution-notes.index', $training)
            ->with('success', 'Catatan pelaksanaan berhasil dihapus.');
    }

    public function uploadOrganizerDocument(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $user = Auth::user();
        abort_unless(
            $user->role === 'superadmin'
            || ($user->role === 'admin_bidang' && $user->bidang === $training->bidang),
            403
        );

        $data = $request->validate([
            'document_name' => ['required', 'string', 'max:200'],
            'document_file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png', 'max:20480'],
        ], [
            'document_name.required' => 'Nama dokumen wajib diisi.',
            'document_file.required' => 'File dokumen wajib dipilih.',
            'document_file.mimes' => 'Format file harus PDF, Word, Excel, JPG, atau PNG.',
            'document_file.max' => 'Ukuran file maksimal 20 MB.',
        ]);

        $upload = $request->file('document_file');
        $extension = strtolower($upload->getClientOriginalExtension());
        $displayName = trim($data['document_name']);
        if (! Str::endsWith(strtolower($displayName), '.'.$extension)) {
            $displayName .= '.'.$extension;
        }
        $storedPath = null;

        try {
            DB::transaction(function () use ($training, $user, $upload, $extension, $displayName, &$storedPath) {
                $parentFolder = Folder::firstOrCreate(
                    ['training_id' => $training->id, 'parent_id' => null],
                    [
                        'name' => $training->nama_pelatihan.' - Angkatan '.$training->angkatan,
                        'bidang' => $training->bidang,
                        'user_id' => $user->id,
                        'is_public' => false,
                    ]
                );
                $organizerFolder = Folder::firstOrCreate([
                    'training_id' => $training->id,
                    'parent_id' => $parentFolder->id,
                    'name' => 'KELENGKAPAN PENYELENGGARA',
                ], [
                    'bidang' => $training->bidang,
                    'user_id' => $user->id,
                    'is_public' => false,
                ]);

                $storedPath = $upload->storeAs(
                    'documents',
                    'PENYELENGGARA_'.Str::uuid().'.'.$extension,
                    'public'
                );
                File::create([
                    'folder_id' => $organizerFolder->id,
                    'display_name' => $displayName,
                    'file_path' => $storedPath,
                    'file_type' => $extension,
                    'file_size' => $upload->getSize(),
                    'user_id' => $user->id,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($storedPath) {
                Storage::disk('public')->delete($storedPath);
            }
            report($exception);

            return back()->withInput($request->only('document_name'))
                ->with('error', 'Dokumen gagal diunggah. Silakan coba kembali.');
        }

        LogHelper::record(
            'Dokumen',
            'Mengunggah kelengkapan penyelenggara '.$displayName.' untuk pelatihan '.$training->nama_pelatihan
        );

        return back()->with('success', 'Dokumen '.$displayName.' berhasil diunggah ke Kelengkapan Penyelenggara.');
    }

    public function teacherMonitoring(Request $request)
    {
        $user = Auth::user();
        abort_unless(in_array($user->role, ['superadmin', 'admin_bidang'], true), 403);

        $now = Carbon::now('Asia/Jakarta');
        $year = (int) $request->query('year', $now->year);
        $month = (int) $request->query('month', $now->month);
        $year = ($year >= 2000 && $year <= $now->year + 1) ? $year : $now->year;
        $month = ($month >= 1 && $month <= 12) ? $month : $now->month;

        $scopeSchedules = fn () => Schedule::query()
            ->whereNotNull('pengajar_id')
            ->when($user->role === 'admin_bidang', fn ($query) => $query->whereHas('training', fn ($trainingQuery) => $trainingQuery->where('bidang', $user->bidang))
            );

        $teacherIds = $scopeSchedules()->distinct()->pluck('pengajar_id');
        $teachers = User::with('pengajar')->whereIn('id', $teacherIds)->orderBy('name')->get();

        $yearSchedules = $scopeSchedules()
            ->with(['training', 'pengajar'])
            ->whereYear('date', $year)
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        $lifetimeStats = $scopeSchedules()
            ->select('pengajar_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN COALESCE(duration_unit, 'JP') = 'JP' THEN jp ELSE 0 END), 0) as total_jp")
            ->selectRaw("COALESCE(SUM(CASE WHEN duration_unit = 'OJ' THEN jp ELSE 0 END), 0) as total_oj")
            ->selectRaw('COUNT(*) as total_sessions')
            ->selectRaw('COUNT(DISTINCT training_id) as total_trainings')
            ->groupBy('pengajar_id')
            ->get()
            ->keyBy('pengajar_id');

        $teacherMonitoring = $teachers->map(function ($teacher) use ($yearSchedules, $lifetimeStats, $month) {
            $teacherYearSchedules = $yearSchedules->where('pengajar_id', $teacher->id)->values();
            $teacherMonthSchedules = $teacherYearSchedules
                ->filter(fn ($schedule) => (int) Carbon::parse($schedule->date)->month === $month)
                ->values();
            $trainingBreakdown = $teacherYearSchedules
                ->groupBy('training_id')
                ->map(function ($schedules) use ($month) {
                    $monthSchedules = $schedules->filter(
                        fn ($schedule) => (int) Carbon::parse($schedule->date)->month === $month
                    );

                    return [
                        'training' => $schedules->first()->training,
                        'sessions' => $schedules->count(),
                        'jp' => (int) $schedules->where('duration_unit', '!=', 'OJ')->sum('jp'),
                        'oj' => (int) $schedules->where('duration_unit', 'OJ')->sum('jp'),
                        'month_jp' => (int) $monthSchedules->where('duration_unit', '!=', 'OJ')->sum('jp'),
                        'month_oj' => (int) $monthSchedules->where('duration_unit', 'OJ')->sum('jp'),
                        'units' => (int) $schedules->sum('jp'),
                        'month_units' => (int) $monthSchedules->sum('jp'),
                        'first_date' => $schedules->min('date'),
                        'last_date' => $schedules->max('date'),
                        'details' => $schedules->values(),
                    ];
                })
                ->sortByDesc('first_date')
                ->values();
            $lifetime = $lifetimeStats->get($teacher->id);

            return [
                'teacher' => $teacher,
                'month_jp' => (int) $teacherMonthSchedules->where('duration_unit', '!=', 'OJ')->sum('jp'),
                'month_oj' => (int) $teacherMonthSchedules->where('duration_unit', 'OJ')->sum('jp'),
                'month_units' => (int) $teacherMonthSchedules->sum('jp'),
                'month_sessions' => $teacherMonthSchedules->count(),
                'year_jp' => (int) $teacherYearSchedules->where('duration_unit', '!=', 'OJ')->sum('jp'),
                'year_oj' => (int) $teacherYearSchedules->where('duration_unit', 'OJ')->sum('jp'),
                'year_units' => (int) $teacherYearSchedules->sum('jp'),
                'year_sessions' => $teacherYearSchedules->count(),
                'year_trainings' => $teacherYearSchedules->pluck('training_id')->unique()->count(),
                'lifetime_jp' => (int) ($lifetime?->total_jp ?? 0),
                'lifetime_oj' => (int) ($lifetime?->total_oj ?? 0),
                'lifetime_units' => (int) (($lifetime?->total_jp ?? 0) + ($lifetime?->total_oj ?? 0)),
                'lifetime_sessions' => (int) ($lifetime?->total_sessions ?? 0),
                'lifetime_trainings' => (int) ($lifetime?->total_trainings ?? 0),
                'training_breakdown' => $trainingBreakdown,
            ];
        });

        $availableYears = $scopeSchedules()
            ->selectRaw('YEAR(date) as teaching_year')
            ->distinct()
            ->orderByDesc('teaching_year')
            ->pluck('teaching_year')
            ->map(fn ($availableYear) => (int) $availableYear)
            ->push($year)
            ->unique()
            ->sortDesc()
            ->values();

        $summary = [
            'teachers' => $teacherMonitoring->count(),
            'month_jp' => (int) $teacherMonitoring->sum('month_jp'),
            'year_jp' => (int) $teacherMonitoring->sum('year_jp'),
            'lifetime_jp' => (int) $teacherMonitoring->sum('lifetime_jp'),
            'month_oj' => (int) $teacherMonitoring->sum('month_oj'),
            'year_oj' => (int) $teacherMonitoring->sum('year_oj'),
            'month_units' => (int) $teacherMonitoring->sum('month_units'),
            'year_units' => (int) $teacherMonitoring->sum('year_units'),
            'lifetime_units' => (int) $teacherMonitoring->sum('lifetime_units'),
            'reached_32' => $teacherMonitoring->where('year_units', '>=', 32)->count(),
        ];
        $scopeLabel = $user->role === 'admin_bidang' ? $user->bidang : 'Seluruh Bidang';

        return view('trainings.teacher_monitoring', compact(
            'teacherMonitoring', 'summary', 'year', 'month', 'availableYears', 'scopeLabel'
        ));
    }

    public function exportTeacherMonitoring(Request $request)
    {
        $data = $this->teacherMonitoring($request)->getData();
        $export = new TeacherMonitoringExport(
            $data['teacherMonitoring'], $data['summary'], $data['year'], $data['month'], $data['scopeLabel']
        );
        $fileName = 'MONITORING_PENGAJAR_'.$data['year'].'_'
            .str_pad((string) $data['month'], 2, '0', STR_PAD_LEFT).'.xlsx';

        return Excel::download($export, $fileName);
    }

    public function teacherSchedulesGlobal(Request $request)
    {
        $user = Auth::user();
        abort_unless(in_array($user->role, ['superadmin', 'admin_bidang'], true), 403);

        $data = $this->buildTeacherScheduleData($request);

        return view('trainings.teacher_schedules_global', $data);
    }

    public function exportTeacherSchedulesGlobal(Request $request)
    {
        $user = Auth::user();
        abort_unless(in_array($user->role, ['superadmin', 'admin_bidang'], true), 403);

        $data = $this->buildTeacherScheduleData($request);
        $fileName = 'JADWAL_PENGAJAR_'.Carbon::parse($data['dateFrom'])->format('Ymd')
            .'_SD_'.Carbon::parse($data['dateTo'])->format('Ymd').'.xlsx';

        return Excel::download(new TeacherScheduleExport($data['schedules']), $fileName);
    }

    private function buildTeacherScheduleData(Request $request): array
    {
        $today = Carbon::now('Asia/Jakarta');
        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->query('date_from'))->toDateString()
            : $today->copy()->startOfMonth()->toDateString();
        $dateTo = $request->filled('date_to')
            ? Carbon::parse($request->query('date_to'))->toDateString()
            : $today->copy()->endOfMonth()->toDateString();
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $search = trim((string) $request->query('search'));
        $teacherId = $request->integer('teacher_id');
        $bidang = trim((string) $request->query('bidang'));

        $query = Schedule::with(['pengajar.pengajar', 'training'])
            ->whereNotNull('pengajar_id')
            ->whereBetween('date', [$dateFrom, $dateTo])
            ->when($teacherId, fn ($builder) => $builder->where('pengajar_id', $teacherId))
            ->when($bidang !== '', fn ($builder) => $builder->whereHas('training', fn ($training) => $training->where('bidang', $bidang)))
            ->when($search !== '', function ($builder) use ($search) {
                $builder->where(function ($filter) use ($search) {
                    $filter->where('activity', 'like', '%'.$search.'%')
                        ->orWhereHas('pengajar', fn ($teacher) => $teacher->where('name', 'like', '%'.$search.'%')->orWhere('nip_nik', 'like', '%'.$search.'%'))
                        ->orWhereHas('training', fn ($training) => $training->where('nama_pelatihan', 'like', '%'.$search.'%'));
                });
            })
            ->orderBy('date')
            ->orderBy('start_time');

        $schedules = $query->get();
        $schedules->each(function ($schedule) use ($schedules, $today) {
            $start = Carbon::parse($schedule->date.' '.$schedule->start_time, 'Asia/Jakarta');
            $end = Carbon::parse($schedule->date.' '.$schedule->end_time, 'Asia/Jakarta');
            $hasConflict = $schedules->contains(function ($other) use ($schedule, $start, $end) {
                if ($other->id === $schedule->id || $other->pengajar_id !== $schedule->pengajar_id || (string) $other->date !== (string) $schedule->date) {
                    return false;
                }
                $otherStart = Carbon::parse($other->date.' '.$other->start_time, 'Asia/Jakarta');
                $otherEnd = Carbon::parse($other->date.' '.$other->end_time, 'Asia/Jakarta');

                return $start->lt($otherEnd) && $end->gt($otherStart);
            });
            $status = $today->lt($start) ? 'upcoming' : ($today->gt($end) ? 'finished' : 'ongoing');
            $schedule->setAttribute('has_conflict', $hasConflict);
            $schedule->setAttribute('monitoring_status', $status);
        });

        $weekStart = $today->copy()->startOfWeek()->toDateString();
        $weekEnd = $today->copy()->endOfWeek()->toDateString();
        $summary = [
            'today' => $schedules->where('date', $today->toDateString())->count(),
            'week' => $schedules->filter(fn ($schedule) => (string) $schedule->date >= $weekStart && (string) $schedule->date <= $weekEnd)->count(),
            'teachers' => $schedules->pluck('pengajar_id')->unique()->count(),
            'conflicts' => $schedules->where('has_conflict', true)->count(),
        ];

        $teachers = User::whereIn('id', Schedule::whereNotNull('pengajar_id')->distinct()->pluck('pengajar_id'))->orderBy('name')->get();
        $fields = Training::whereNotNull('bidang')->distinct()->orderBy('bidang')->pluck('bidang');
        $groupedSchedules = $schedules->groupBy(fn ($schedule) => (string) $schedule->date);

        return compact('schedules', 'groupedSchedules', 'summary', 'teachers', 'fields', 'dateFrom', 'dateTo', 'search', 'teacherId', 'bidang');
    }

    public function exportParticipants($id)
    {
        $training = Training::findOrFail($id);
        $this->authorizeTrainingEdit($training);
        $export = new ParticipantExport($id);
        $fileName = 'DATA_PESERTA_'.str_replace(' ', '_', $training->nama_pelatihan).'.xlsx';

        $fileContent = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
        DocumentController::archiveInternal($id, 'DATA PESERTA PELATIHAN', $fileName, $fileContent, 'xlsx');

        return response()->streamDownload(function () use ($fileContent) {
            echo $fileContent;
        }, $fileName);
    }

    /**
     * Menampilkan daftar pelatihan dan jadwal sesi yang diajar oleh Pengajar yang login
     */
    public function pengajarSchedules()
    {
        $user = Auth::user();

        abort_unless(
            $user?->canAccessNarasumberPortal(),
            403,
            'Anda belum memiliki akses sebagai pengajar.'
        );

        // Ambil hanya pelatihan dan sesi yang ditugaskan kepada akun yang sedang login.
        $myTrainings = Training::whereHas('schedules', function ($query) use ($user) {
            $query->where('pengajar_id', $user->id);
        })->with(['schedules' => function ($query) use ($user) {
            $query->where('pengajar_id', $user->id)
                ->with(['bookings.asset', 'pengajarDocuments'])
                ->orderBy('date')
                ->orderBy('start_time');
        }])->orderByDesc('tgl_mulai')->get();

        return view('pengajar.schedule', compact('myTrainings', 'user'));
    }

    /**
     * Download Template Excel Jadwal Pelatihan
     */
    public function downloadScheduleTemplate()
    {
        return Excel::download(new ScheduleTemplateExport, 'template_jadwal_pelatihan.xlsx');
    }

    /**
     * Import Jadwal Pelatihan dari Excel
     */
    public function importSchedules(Request $request, $id)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls|max:5120',
        ], [
            'file.required' => 'Silakan pilih file Excel terlebih dahulu.',
            'file.mimes' => 'Format file harus berupa (.xlsx atau .xls).',
            'file.max' => 'Ukuran file maksimal 5MB.',
        ]);

        Excel::import(new ScheduleImport($id), $request->file('file'));

        return redirect()->back()->with('success', 'Jadwal pelatihan berhasil diimport.');
    }

    /**
     * Menampilkan riwayat pelatihan yang telah selesai diajar oleh Pengajar
     */
    public function pengajarHistory(Request $request)
    {
        $user = Auth::user();
        $search = trim((string) $request->query('search'));

        abort_unless(
            $user?->canAccessNarasumberPortal(),
            403,
            'Anda belum memiliki akses sebagai pengajar.'
        );

        $historySchedules = Schedule::where('pengajar_id', $user->id)
            ->whereHas('training', fn ($query) => $query->whereDate('tgl_selesai', '<', now('Asia/Jakarta')->toDateString()));

        $totalJpRiwayat = (clone $historySchedules)->sum('jp');
        $totalSesiRiwayat = (clone $historySchedules)->count();
        $totalPelatihanRiwayat = (clone $historySchedules)->distinct('training_id')->count('training_id');

        $trainings = Training::whereHas('schedules', function ($query) use ($user) {
            $query->where('pengajar_id', $user->id);
        })
            ->whereDate('tgl_selesai', '<', now('Asia/Jakarta')->toDateString())
            ->when($search !== '', function ($query) use ($search, $user) {
                $query->where(function ($filter) use ($search, $user) {
                    $filter->where('nama_pelatihan', 'LIKE', "%{$search}%")
                        ->orWhere('bidang', 'LIKE', "%{$search}%")
                        ->orWhere('lokasi', 'LIKE', "%{$search}%")
                        ->orWhereHas('schedules', function ($scheduleQuery) use ($search, $user) {
                            $scheduleQuery->where('pengajar_id', $user->id)
                                ->where('activity', 'LIKE', "%{$search}%");
                        });
                });
            })
            ->with(['schedules' => function ($query) use ($user) {
                $query->where('pengajar_id', $user->id)
                    ->with(['bookings.asset', 'pengajarDocuments'])
                    ->orderBy('date')
                    ->orderBy('start_time');
            }])
            ->latest('tgl_selesai')
            ->paginate(10)
            ->withQueryString();

        return view('pengajar.history', compact(
            'trainings', 'user', 'search', 'totalJpRiwayat', 'totalSesiRiwayat', 'totalPelatihanRiwayat'
        ));
    }

    public function approveParticipant($id)
    {
        $participant = Participant::findOrFail($id);
        $training = Training::findOrFail($participant->training_id);
        $this->authorizeTrainingEdit($training);
        if (!isset(Training::PROGRAM_SPACES[$training->program_space]) && !$participant->has_completed_documents) {
            return redirect()->back()->with('error', 'Peserta belum dapat disetujui karena dokumen kelengkapannya belum lengkap.');
        }
        $participant->update(['registration_status' => 'approved']);

        return redirect()->back()->with('success', 'Pendaftaran '.$participant->name.' telah disetujui.');
    }

    public function approveParticipantsBulk(Request $request, $id)
    {
        $training = Training::findOrFail($id);
        $this->authorizeTrainingEdit($training);

        $data = $request->validate([
            'mode' => ['required', Rule::in(['selected', 'all'])],
            'participant_ids' => ['nullable', 'array'],
            'participant_ids.*' => ['integer'],
        ]);

        $query = Participant::where('training_id', $id)
            ->where('registration_status', 'pending');
        if (!isset(Training::PROGRAM_SPACES[$training->program_space])) {
            $query->whereNotNull('biodata_file_id')->whereNotNull('surat_tugas_file_id')->whereNotNull('pas_foto_file_id');
        }

        if ($data['mode'] === 'selected') {
            $participantIds = collect($data['participant_ids'] ?? [])->filter()->unique()->values();
            if ($participantIds->isEmpty()) {
                return back()->with('error', 'Pilih minimal satu peserta yang akan disetujui.');
            }
            $query->whereIn('id', $participantIds);
        }

        $approvedCount = $query->update(['registration_status' => 'approved']);

        return back()->with(
            $approvedCount > 0 ? 'success' : 'error',
            $approvedCount > 0
                ? $approvedCount.' peserta berhasil disetujui.'
                : 'Tidak ada peserta pending yang dapat disetujui.'
        );
    }

    public function rejectParticipant($id)
    {
        $participant = Participant::findOrFail($id);
        $this->authorizeTrainingEdit(Training::findOrFail($participant->training_id));
        $participant->update(['registration_status' => 'rejected']);

        return redirect()->back()->with('success', 'Pendaftaran '.$participant->name.' telah ditolak.');
    }
}
