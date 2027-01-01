<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\LearningOrganizer;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Folder;
use App\Models\File;
use App\Models\Attendance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;
use App\Support\ProfileInstitution;
use App\Services\LearningCompletion;

class ParticipantController extends Controller
{
    /**
     * Tampilan Dashboard khusus Peserta
     */
    public function index()
    {
        if (Auth::user()->role !== 'participant') {
            return redirect()->route('dashboard');
        }

        $user = Auth::user();
        $currentYear = date('Y');

        // 1. Hitung total pelatihan yang pernah diikuti (seluruh waktu)
        $totalFollowed = \App\Models\Participant::where('nip_nik', $user->nip_nik)->count();

        // 2. Hitung Total JP Tahun Ini
        // Mengambil data dari tabel participant -> join ke training -> ambil kolom JP -> filter tahun berjalan
        $myJpThisYear = \App\Models\Participant::where('nip_nik', $user->nip_nik)
            ->whereHas('training', function ($q) use ($currentYear) {
                $q->whereYear('tgl_mulai', $currentYear);
            })
            ->with('training')
            ->get()
            ->sum(function ($p) {
                return $p->training->jp;
            });

        $postEvaluationTrainings = Participant::with('training')
            ->whereHas('training', fn ($query) => $query->visibleInCatalog())
            ->where('user_id', $user->id)
            ->where('registration_status', 'approved')
            ->get()
            ->filter(
                fn($participant) =>
                $participant->is_core_training_complete
                    && $participant->is_post_evaluation_due
                    && !$participant->hasFilledL34Mandiri()
            )
            ->sortBy(fn($participant) => $participant->training?->tgl_sebar_l34)
            ->values();

        $myTrainings = $this->activeSpecialTrainings($user);
        $specialParticipants = new \Illuminate\Database\Eloquent\Collection(
            $myTrainings->flatMap->participants->where('registration_status', 'approved')->all()
        );
        $specialProgress = app(LearningCompletion::class)->byParticipant($specialParticipants);

        return view('participant.dashboard', compact(
            'user',
            'totalFollowed',
            'myJpThisYear',
            'postEvaluationTrainings',
            'myTrainings',
            'specialProgress'
        ) + $this->activeIndependentTrainingData($user));
    }

    /**
     * Menu: Daftar Pelatihan (Melihat semua pelatihan yang dibuka oleh Bidang)
     */
    public function availableTrainings()
    {
        return to_route('participant.dashboard')->withFragment('pelatihan-aktif');
    }

    private function activeIndependentTrainingData(User $user): array
    {
        $programEnrollments = $this->publicProgramEnrollments($user)->with('training')->get();
        $programProgress = app(LearningCompletion::class)->byParticipant($programEnrollments->where('registration_status', 'approved'));
        $independentTrainings = $programEnrollments
            ->reject(fn ($participant) => $programProgress->get($participant->id)['complete'] ?? false)
            ->sortByDesc(fn ($participant) => $participant->training->tgl_mulai);

        return compact('independentTrainings', 'programProgress');
    }

    private function activeSpecialTrainings(User $user)
    {
        return Training::where('program_space', 'pelatihan')
            ->with(['participants' => fn ($query) => $query->where('user_id', $user->id)])
            ->with([
                'stages',
                'schedules' => fn ($query) => $query->with(['pengajar', 'bookings.asset'])->orderBy('date')->orderBy('start_time'),
            ])
            ->whereHas('participants', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })
            ->orderByDesc('tgl_mulai')
            ->get()
            ->filter(function ($training) {
                $participant = $training->participants->first();
                $participant->setRelation('training', $training);
                return !$participant->is_core_training_complete
                    || ($participant->is_post_evaluation_due && !$participant->hasFilledL34Mandiri());
            })
            ->values();
    }

    public function collaborators(Request $request)
    {
        $space = $request->user()->publicTrainingSpace();
        abort_unless($space === $request->route('program_space'), 404);

        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $organizers = $this->visibleCollaborators()
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name','like','%'.$search.'%')->orWhere('description','like','%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        $statistics = Training::visibleInCatalog()
            ->forParticipantAudience($request->user()->profile_category)
            ->where('program_space',$space)
            ->whereIn('learning_organizer_id',$organizers->pluck('id'))
            ->whereKeyNot($this->completedPublicTrainingIds($request->user(),$space)->all())
            ->selectRaw('learning_organizer_id, COUNT(*) as catalog_count')
            ->groupBy('learning_organizer_id')->get()->keyBy('learning_organizer_id');

        return view('participant.collaborators', compact('organizers','space','search','statistics'));
    }

    private function visibleCollaborators()
    {
        return LearningOrganizer::where('portal_active', true)->where('show_collaboration_card', true);
    }

    public function publicTrainings(Request $request)
    {
        $space = $request->user()->publicTrainingSpace();
        abort_unless($space === $request->route('program_space'), 404);
        $slug = $request->route('organizerSlug');
        $organizer = $slug ? $this->visibleCollaborators()->where('portal_slug', $slug)->firstOrFail() : null;
        $today = now('Asia/Jakarta')->toDateString();
        $method = $request->query('program');
        $method = is_string($method) && in_array($method, ['pelatihan', ...array_keys(Training::PROGRAM_SPACE_METHODS)], true) ? $method : null;
        if ($organizer && $method === 'pelatihan') {
            $method = null;
        }
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $completedTrainings = $this->completedPublicTrainingIds($request->user(),$space);
        $publicTrainings = Training::visibleInCatalog()
            ->forParticipantAudience($request->user()->profile_category)
            ->when($method === 'pelatihan', fn ($query) => $query->where('program_space', 'pelatihan'),
                fn ($query) => $query->whereIn('program_space', !$method && !$organizer ? [$space, 'pelatihan'] : [$space]))
            ->when($organizer, fn ($query) => $query->whereBelongsTo($organizer, 'learningOrganizer'))
            ->with('learningOrganizer:id,name,logo_path')
            ->whereKeyNot($completedTrainings->all())
            ->when($method && $method !== 'pelatihan', fn ($query) => $query->where('metode', $method))
            ->searchPublicCatalog($search)
            ->with(['participants' => fn ($query) => $query->where(fn ($identity) => $identity
                ->where('user_id', $request->user()->id)
                ->when(filled($request->user()->nip_nik), fn ($identity) => $identity->orWhere(fn ($legacy) =>
                    $legacy->whereNull('user_id')->where('nip_nik', $request->user()->nip_nik))))
                ->orderByDesc('user_id')])
            ->forPublicCatalog($today)->paginate(9, ['*'], 'pelatihan')
            ->appends(array_filter(['program' => $method, 'q' => $search], fn ($value) => filled($value)));

        return view('participant.public-trainings', compact('publicTrainings', 'space', 'today', 'method', 'organizer', 'search'));
    }

    private function completedPublicTrainingIds(User $user, string $space)
    {
        $enrolled = $this->publicProgramEnrollments($user,$space)->get();
        $completedIds = app(LearningCompletion::class)->completedParticipantIds($enrolled->where('registration_status','approved'));

        return $enrolled->whereIn('id',$completedIds)->pluck('training_id');
    }
    private function publicProgramEnrollments(User $user, ?string $space = null)
    {
        return Participant::whereHas('training', fn ($query) => $query->visibleInCatalog()
            ->whereIn('program_space', $space ? [$space] : array_keys(Training::PROGRAM_SPACES)))
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id);
                if (filled($user->nip_nik)) {
                    $query->orWhere(fn ($legacy) => $legacy->whereNull('user_id')->where('nip_nik', $user->nip_nik));
                }
            });
    }

    public function specialRegistration(Request $request, Training $training)
    {
        abort_unless($training->program_space === 'pelatihan', 404);
        $enrollment = $training->participants()->where('user_id', $request->user()->id)->first();
        if ($enrollment?->registration_status === 'approved') {
            return to_route('participant.training.show', $training);
        }

        abort_unless($enrollment || $training->allowsSpecialAudience($request->user()), 403, 'Pelatihan ini tidak sesuai kategori akun Anda.');

        return view('participant.special-registration', compact('training', 'enrollment'));
    }

    public function enrollByCode(Request $request, ?Training $training = null)
    {
        if ($training) {
            abort_unless($training->program_space === 'pelatihan', 404);
            abort_unless($training->registrationPeriodStatus() === 'open', 403, $training->registrationPeriodMessage());
        }
        $request->validate([
            'invitation_code' => ['required', 'string', 'max:6'],
            'biodata' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'surat_tugas' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'pas_foto' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:5120'],
        ], [
            'biodata.required' => 'Dokumen biodata wajib diunggah.',
            'surat_tugas.required' => 'Surat tugas wajib diunggah.',
            'pas_foto.required' => 'Pas foto wajib diunggah.',
        ]);

        if (blank($request->user()->nip_nik)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['invitation_code' => 'Lengkapi NIP/NIK pada profil sebelum mendaftar.']);
        }
        $enrollments = Participant::with('training')
            ->where('user_id', auth()->id())
            ->where('program_space', 'pelatihan')
            ->get();
        if (!$this->canJoinNewTraining($enrollments)) {
            return redirect()->back()->with('error', 'Selesaikan pelatihan yang sedang diikuti, lengkapi tiga berkas, dan isi seluruh Evaluasi Level 1 sebelum mengikuti pelatihan baru.');
        }

        // Cari pelatihan berdasarkan kode
        $training = Training::where('program_space', 'pelatihan')
            ->when($training, fn ($query) => $query->whereKey($training->id))
            ->where('invitation_code', strtoupper(trim($request->invitation_code)))->first();

        if (!$training) {
            return redirect()->back()->with('error', 'Kode Undangan tidak valid atau pelatihan tidak ditemukan.');
        }
        if (!$training->allowsSpecialAudience($request->user())) {
            return redirect()->back()->with('error', 'Pelatihan ini tidak sesuai kategori ASN atau Masyarakat pada profil Anda.');
        }
        abort_unless($training->registrationPeriodStatus() === 'open', 403, $training->registrationPeriodMessage());


        // Gunakan fungsi enroll yang sudah kita buat sebelumnya (Tinggal panggil logikanya)
        return $this->enroll($request, $training->id);
    }

    public function programRegistration(Request $request, string $token)
    {
        $training = $this->programForRegistration($token)->firstOrFail();
        $enrollment = $training->participants()->where('user_id', $request->user()->id)->first();

        if ($training->learning_organizer_id && !$enrollment
            && $request->user()->publicTrainingSpace() !== $training->program_space) {
            return $this->organizerProgramCategoryRedirect($request, $training, $token);
        }
        if ($enrollment?->registration_status === 'approved') {
            return to_route('participant.learning.room', $training);
        }

        return view('participant.program-registration', compact('training', 'enrollment', 'token'));
    }

    public function registerForProgram(Request $request, string $token)
    {
        $data = $request->validate(['password' => 'nullable|string|max:72']);
        $user = $request->user();
        $program = $this->programForRegistration($token)->firstOrFail();
        $alreadyEnrolled = $program->participants()->where('user_id', $user->id)->exists();
        if (!$alreadyEnrolled) {
            abort_unless($program->registrationPeriodStatus() === 'open', 403, $program->registrationPeriodMessage());
        }
        if ($program->learning_organizer_id && $user->publicTrainingSpace() !== $program->program_space
            && !$alreadyEnrolled) {
            return $this->organizerProgramCategoryRedirect($request, $program, $token);
        }
        if (blank($user->nip_nik)) {
            $request->session()->put('url.intended', route('participant.program-registration', $token));
            return redirect()->route('participant.profile.complete')->with('error', 'Lengkapi NIP/NIK sebelum mendaftar.');
        }

        [$training, $enrollment] = DB::transaction(function () use ($token, $data, $user) {
            $training = $this->programForRegistration($token)->lockForUpdate()->firstOrFail();
            $enrollment = $training->participants()->where(fn ($query) => $query->where('user_id', $user->id)
                ->orWhere('nip_nik', $user->nip_nik))->first();
            if ($enrollment) {
                abort_unless((int) $enrollment->user_id === (int) $user->id, 409, 'NIP/NIK sudah terdaftar. Hubungi pengelola.');
                return [$training, $enrollment];
            }
            abort_unless($training->registrationPeriodStatus() === 'open', 403, $training->registrationPeriodMessage());
            if ($training->registration_mode === 'public' && $training->registration_password_hash
                && !\Illuminate\Support\Facades\Hash::check($data['password'] ?? '', $training->registration_password_hash)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['password' => 'Kata sandi pendaftaran salah.']);
            }

            $enrollment = $training->participants()->create([
                'user_id' => $user->id, 'nip_nik' => $user->nip_nik, 'name' => $user->name,
                'gender' => $user->gender, 'phone' => $user->whatsapp, 'jabatan' => $user->jabatan,
                'instansi' => $user->instansi, 'provinsi' => $user->provinsi, 'kabupaten_kota' => $user->kota,
                'kecamatan' => $user->kecamatan, 'kelurahan' => $user->kelurahan,
                'status_kepegawaian' => $user->status_kepegawaian,
                'registration_status' => $training->registration_mode === 'approval' ? 'pending' : 'approved',
            ]);

            return [$training, $enrollment];
        });

        return $enrollment->registration_status === 'approved'
            ? to_route('participant.learning.room', $training)
            : to_route('participant.program-registration', $token);
    }

    private function organizerProgramCategoryRedirect(Request $request, Training $training, string $token)
    {
        if (!$request->user()->publicTrainingSpace()) {
            $request->session()->put('url.intended', route('participant.program-registration', $token));
            return to_route('profile.edit')->with('error', 'Pilih kategori ASN atau Masyarakat pada profil sebelum mendaftar.');
        }

        $audience = $training->program_space === 'sistapraja' ? 'ASN' : 'Masyarakat (Non-ASN)';
        return to_route('organizer.portal', ['slug' => $training->learningOrganizer->portal_slug, 'platform' => $training->program_space])
            ->with('error', 'Pelatihan ini tersedia untuk '.$audience.'.');
    }

    private function programForRegistration(string $token)
    {
        return Training::visibleInCatalog()->where('proper_uid', $token)->whereIn('program_space', array_keys(Training::PROGRAM_SPACES))
            ->whereIn('registration_mode', ['public', 'approval']);
    }

    private function canJoinNewTraining($enrollments): bool
    {
        return $enrollments->isEmpty() || $enrollments->every(
            fn($participant) =>
            $participant->registration_status === 'rejected' || $participant->is_core_training_complete
        );
    }

    /**
     * Halaman Lengkapi Profil (Muncul setelah login Google pertama kali)
     */
    public function completeProfile()
    {
        $user = Auth::user();
        abort_unless($user->role === 'participant', 403, 'Form registrasi ini hanya untuk akun pengguna publik.');
        $employmentStatuses = \App\Models\EmploymentStatus::where('is_active', true)->orderBy('sort_order')->get();
        $institutions = \App\Models\Institution::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $municipalities = ProfileInstitution::municipalities($user);
        $missing = \App\Support\ParticipantProfileCompletion::missing($user);
        return view('participant.complete_profile', compact('user', 'employmentStatuses', 'institutions', 'municipalities', 'missing'));
    }

    /**
     * Simpan Pelengkapan Profil
     */
    public function storeProfile(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->role === 'participant', 403, 'Form registrasi ini hanya untuk akun pengguna publik.');

        $province = $request->input('provinsi');
        $isWestJava = is_string($province) && strcasecmp(trim($province), 'Jawa Barat') === 0;

        // Submissions from the previous form only supported the ASN path.
        if (! $request->hasAny(['profile_category', 'profile_residence'])) {
            $request->merge([
                'profile_category' => $user->profile_category ?? 'asn',
                'profile_residence' => $isWestJava ? 'west_java' : 'outside_west_java',
            ]);
        }

        $isPublic = $request->input('profile_category') === 'public';
        $employmentRules = $isPublic ? [] : [
            ...ProfileInstitution::rules($request, $user),
            'nip' => ['required', 'digits:18', \Illuminate\Validation\Rule::unique('users', 'nip')->ignore($user->id), \Illuminate\Validation\Rule::unique('users', 'nip_nik')->ignore($user->id)],
            'jabatan' => 'required',
            'golongan' => 'nullable|in:I/a,II/a,II/b,II/c,II/d,III/a,III/b,III/c,III/d,IV/a,IV/b,IV/c,V,VI,VII,VIII,IX,X,XI,XII,XIII,XIV',
            'employment_status_id' => ['required', \Illuminate\Validation\Rule::exists('employment_statuses', 'id')->where('is_active', true)],
        ];

        $validated = $request->validate([
            ...$employmentRules,
            'profile_category' => ['required', \Illuminate\Validation\Rule::in(array_keys(User::PROFILE_CATEGORIES))],
            'profile_residence' => ['required', \Illuminate\Validation\Rule::in($isWestJava ? ['west_java'] : ['outside_west_java'])],
            'nik' => ['required', 'digits:16', \Illuminate\Validation\Rule::unique('users', 'nik')->ignore($user->id), \Illuminate\Validation\Rule::unique('users', 'nip_nik')->ignore($user->id)],
            'whatsapp' => 'required',
            'gender' => 'required',
            'birth_place' => 'required|string|max:255',
            'birth_date' => 'required|date|before_or_equal:today',
            'provinsi' => 'required|string',
            'kota' => 'required', // <--- Gunakan 'kota'
            'kecamatan' => 'required',
            'kelurahan' => 'required',
            'address' => 'required|string|max:1000',
            'password' => [\Illuminate\Validation\Rule::requiredIf(fn () => (bool) $user->must_change_password), 'nullable', 'string', 'min:8', 'confirmed'],
        ], [
            'institution_unit_id.required' => 'Pilih unit kerja yang tersedia pada instansi Anda.',
            'profile_residence.in' => 'Provinsi tempat tinggal harus sesuai dengan domisili yang dipilih pada langkah Identitas.',
        ]);

        $employmentStatus = $isPublic ? null : \App\Models\EmploymentStatus::findOrFail($validated['employment_status_id']);
        $previousIdentity = $user->nip_nik;
        $publicPrimary = $user->primaryRole() === 'participant';
        $requestedType = !$publicPrimary && filled($user->user_type) ? $user->user_type : 'peserta';
        $role = $publicPrimary ? 'participant' : $user->primaryRole();
        $typeStatus = in_array($requestedType, ['peserta', 'narasumber'], true) ? 'approved' : 'pending';
        $user->update([
            'user_type' => $requestedType,
            'user_type_status' => $typeStatus,
            // Peran tambahan hanya diberikan oleh admin, bukan melalui formulir publik.
            'role' => $role,
            'bidang' => $user->primaryRole() === 'participant' ? null : $user->getRawOriginal('bidang'),
            'profile_category' => $validated['profile_category'],
            'nip' => $validated['nip'] ?? null,
            'nik' => $request->nik,
            'nip_nik' => $isPublic ? $validated['nik'] : $validated['nip'],
            'whatsapp' => $request->whatsapp,
            'gender' => $request->gender,
            'birth_place' => $request->birth_place,
            'birth_date' => $request->birth_date,
            'jabatan' => $validated['jabatan'] ?? null,
            'golongan' => $validated['golongan'] ?? null,
            ...($isPublic
                ? array_fill_keys(['institution_scope', 'institution_id', 'institution_unit_id', 'institution_municipality_id', 'institution_external_option_id', 'instansi'], null)
                : ProfileInstitution::attributes($validated)),
            'employment_status_id' => $employmentStatus?->id,
            'status_kepegawaian' => $employmentStatus?->name,
            'provinsi' => $request->provinsi,
            'kota' => $request->kota, // <--- Simpan ke kolom 'kota'
            'kecamatan' => $request->kecamatan,
            'kelurahan' => $request->kelurahan,
            'address' => $validated['address'],
            'must_complete_profile' => false,
            'must_change_password' => false,
            ...($request->filled('password') ? ['password' => Hash::make($request->password)] : []),
        ]);

        // Sinkronisasi ke tabel participants
        \App\Models\Participant::where(function ($query) use ($user, $previousIdentity) {
            $query->where('user_id', $user->id);
            if (filled($previousIdentity)) $query->orWhere('nip_nik', $previousIdentity);
        })->update([
            'nip_nik' => $user->nip_nik,
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->whatsapp,
            'gender' => $user->gender,
            'jabatan' => $user->jabatan,
            'instansi' => $user->instansi,
            'provinsi' => $user->provinsi,
            'kabupaten_kota' => $user->kota,
            'kecamatan' => $user->kecamatan,
            'kelurahan' => $user->kelurahan,
            'status_kepegawaian' => $user->status_kepegawaian,
        ]);

        $intendedPath = parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH);
        if (preg_match('~/participant/pendaftaran-program/([0-9a-f-]{36})$~i', (string) $intendedPath, $match) && \Illuminate\Support\Str::isUuid($match[1])) {
            $request->session()->forget('url.intended');
            return to_route('participant.program-registration', $match[1])->with('success', 'Profil berhasil disimpan.');
        }

        return redirect()->route('participant.dashboard')->with('success', 'Profil berhasil disimpan.');
    }

    // Proses Daftar dengan Kode
    public function enroll(Request $request, $id)
    {
        $training = Training::where('program_space', 'pelatihan')->findOrFail($id);
        $user = Auth::user();

        // Validasi Token
        if (strtoupper(trim($request->invitation_code)) !== strtoupper($training->invitation_code)) {
            return redirect()->back()->with('error', 'Kode Undangan Salah!');
        }

        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $training, $user, $id, &$storedPaths) {
                $locked = Training::lockForUpdate()->findOrFail($id);
                if ($locked->registrationPeriodStatus() !== 'open') {
                    throw \Illuminate\Validation\ValidationException::withMessages(['invitation_code' => $locked->registrationPeriodMessage()]);
                }
                if (!$locked->allowsSpecialAudience($user)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['invitation_code' => 'Pelatihan ini tidak sesuai kategori akun Anda.']);
                }
                $existing = $training->participants()->where(fn ($query) => $query->where('user_id', $user->id)
                    ->orWhere('nip_nik', $user->nip_nik))->first();
                if ($existing && ((int) $existing->user_id !== (int) $user->id || $existing->registration_status !== 'rejected')) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['invitation_code' => 'Peserta sudah terdaftar. Periksa daftar pelatihan atau hubungi pengelola.']);
                }
                $participant = $existing ?? new Participant(['training_id' => $id, 'nip_nik' => $user->nip_nik]);
                $participant->fill([
                    'user_id'            => $user->id,
                    'registration_status' => 'pending',
                    'name'               => $user->name,
                    'gender'             => $user->gender,
                    'jabatan'            => $user->jabatan,
                    'instansi'           => $user->instansi,
                    'provinsi'           => $user->provinsi,
                    'kabupaten_kota'     => $user->kota,
                    'kecamatan'          => $user->kecamatan,
                    'kelurahan'          => $user->kelurahan,
                    'status_kepegawaian' => $user->status_kepegawaian,
                ])->save();

                foreach (['biodata', 'surat_tugas', 'pas_foto'] as $type) {
                    $storedPaths[] = $this->storeRequirementFile(
                        $request->file($type),
                        $type,
                        $training,
                        $participant,
                        $user
                    );
                }
            });
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }
            report($exception);

            return redirect()->back()->withInput($request->only('invitation_code'))
                ->with('error', 'Pendaftaran gagal disimpan. Silakan coba unggah kembali dokumen Anda.');
        }

        return to_route('participant.dashboard')->withFragment('pelatihan-aktif')
            ->with('success', 'Pendaftaran dan dokumen kelengkapan berhasil dikirim. Silakan menunggu pemeriksaan admin.');
    }

    private function storeRequirementFile($uploadedFile, string $type, Training $training, Participant $participant, User $user): string
    {
        $parentFolder = Folder::firstOrCreate(
            ['training_id' => $training->id, 'parent_id' => null],
            [
                'name' => $training->nama_pelatihan . ' - Angkatan ' . $training->angkatan,
                'bidang' => $training->bidang,
                'user_id' => $user->id,
            ]
        );
        $requirementsFolder = Folder::firstOrCreate([
            'name' => 'KELENGKAPAN PESERTA',
            'parent_id' => $parentFolder->id,
            'training_id' => $training->id,
            'bidang' => $training->bidang,
        ], ['user_id' => $user->id]);
        $participantFolder = Folder::firstOrCreate([
            'name' => strtoupper($participant->name),
            'parent_id' => $requirementsFolder->id,
            'training_id' => $training->id,
            'bidang' => $training->bidang,
        ], ['user_id' => $user->id]);

        $extension = strtolower($uploadedFile->getClientOriginalExtension());
        $fileName = strtoupper($type) . '_' . Str::slug($user->name, '_') . '_' . Str::uuid() . '.' . $extension;
        $path = $uploadedFile->storeAs('documents', $fileName, 'public');
        $fileRecord = File::create([
            'folder_id' => $participantFolder->id,
            'display_name' => $uploadedFile->getClientOriginalName(),
            'file_path' => $path,
            'file_type' => $extension,
            'file_size' => $uploadedFile->getSize(),
            'user_id' => $user->id,
        ]);

        $participant->update([$type . '_file_id' => $fileRecord->id]);

        return $path;
    }

    public function showTrainingDetail($id)
    {
        $training = Training::visibleInCatalog()->with([
            'stages',
            'schedules' => fn($query) => $query
                ->with('pengajar')
                ->orderBy('date')
                ->orderBy('start_time'),
            'participants' => fn($query) => $query
                ->with('user')
                ->where('registration_status', 'approved')
                ->orderBy('name'),
        ])->findOrFail($id);
        $user = Auth::user();

        // Cari data peserta yang sinkron dengan User Login
        $participant = Participant::where('training_id', $id)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('nip_nik', $user->nip_nik);
            })->first();

        // 1. Jika data peserta tidak ditemukan sama sekali
        if (!$participant) {
            return to_route('participant.dashboard')->withFragment('pelatihan-aktif')->with('error', 'Akses ditolak. Anda belum terdaftar di pelatihan ini.');
        }

        // 2. Jika status masih PENDING, jangan biarkan masuk detail
        if ($participant->registration_status === 'pending') {
            return to_route('participant.dashboard')->withFragment('pelatihan-aktif')->with('error', 'Pendaftaran Anda sedang menunggu persetujuan (Approval) dari Admin Bidang.');
        }

        // 3. Jika status REJECTED
        if ($participant->registration_status === 'rejected') {
            return to_route('participant.dashboard')->withFragment('pelatihan-aktif')->with('error', 'Maaf, pendaftaran Anda ditolak oleh Admin.');
        }

        // Ambil form evaluasi
        $formsL1 = \App\Models\EvaluationFormL1::with(['training','schedule.pengajar'])->where('training_id', $id)->get();
        $roomQuizPhases = $training->learning_published && $training->program_evaluasi === 'Teknis'
            ? \App\Models\LearningActivity::where('training_id', $training->id)->where('type', 'quiz')
                ->whereNotNull('quiz_phase')->get(['id', 'title', 'quiz_phase'])->keyBy('quiz_phase')
            : collect();
        $finalQuiz = $training->finalQuiz;
        $finalQuizAttempt = $finalQuiz?->attempts()->where('participant_id', $participant->id)->first();
        $finalQuizScheduleMessage = $finalQuiz?->scheduleMessage();
        $pretestQuiz = $training->pretestQuiz;
        $pretestAttempt = $pretestQuiz?->attempts()->where('participant_id', $participant->id)->first();
        $pretestScheduleMessage = $pretestQuiz?->scheduleMessage();
        $finalQuizScore = $finalQuizAttempt && $finalQuizScheduleMessage === null
            ? (float) ($participant->evaluationL2?->postest ?? $finalQuizAttempt->score)
            : null;
        $participantAttendances = Attendance::with('schedule')
            ->where('participant_id', $participant->id)
            ->whereHas('schedule', fn($query) => $query->where('training_id', $training->id))
            ->get()
            ->keyBy(fn($attendance) => (string) $attendance->schedule->date);
        $attendanceDays = $training->schedules
            ->groupBy(fn($schedule) => (string) $schedule->date)
            ->map(function ($schedules, $date) use ($participantAttendances) {
                return [
                    'date' => $date,
                    'setup' => $schedules->first(),
                    'attendance' => $participantAttendances->get($date),
                ];
            })
            ->sortBy('date')
            ->values();

        $participantCertificate = \App\Models\ParticipantCertificate::where('training_id', $training->id)
            ->where('participant_id', $participant->id)
            ->first();

        $identityCardSetting = \App\Models\TrainingIdentityCardSetting::where('training_id', $training->id)->first();
        $identityCard = \App\Models\ParticipantIdentityCard::where('participant_id', $participant->id)->first();

        $learningCompletion = $training->learning_published && $participant->registration_status === 'approved'
            ? app(\App\Services\LearningCompletion::class)->forParticipant($participant)
            : null;

        return view('participant.training_detail', compact('training', 'participant', 'formsL1', 'user', 'attendanceDays', 'participantCertificate', 'identityCardSetting', 'identityCard', 'finalQuiz', 'finalQuizAttempt', 'finalQuizScore', 'finalQuizScheduleMessage', 'pretestQuiz', 'pretestAttempt', 'pretestScheduleMessage', 'roomQuizPhases', 'learningCompletion'));
    }

    public function myHistory(Request $request)
    {
        $user = auth()->user();
        $search = trim((string) $request->query('search'));
        $searchError = $request->query->has('search') && $search === ''
            ? 'Kata kunci pencarian wajib diisi.'
            : null;

        $historyItems = Participant::with(['training', 'certificate'])
            ->whereHas('training', fn ($query) => $query->visibleInCatalog())
            ->where('registration_status', 'approved')
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id);
                if (filled($user->nip_nik)) {
                    $query->orWhere('nip_nik', $user->nip_nik);
                }
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->whereHas('training', function ($training) use ($search) {
                    $training->where('nama_pelatihan', 'like', '%' . $search . '%')
                        ->orWhere('bidang', 'like', '%' . $search . '%')
                        ->orWhere('model', 'like', '%' . $search . '%')
                        ->orWhereYear('tgl_mulai', is_numeric($search) ? (int) $search : 0);
                });
            })
            ->get()
            ->sortByDesc(fn($participant) => $participant->training?->tgl_selesai)
            ->values();

        $programProgress = app(LearningCompletion::class)->byParticipant(
            $historyItems->filter(fn ($participant) => $participant->training->isPublicProgram())
        );
        $completion = $historyItems->mapWithKeys(fn ($participant) => [
            $participant->id => $participant->training->isPublicProgram()
                ? ($programProgress->get($participant->id)['complete'] ?? false)
                : $participant->is_core_training_complete,
        ]);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 10;
        $history = new \Illuminate\Pagination\LengthAwarePaginator(
            $historyItems->forPage($page, $perPage)->values(),
            $historyItems->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $summary = [
            'trainings' => $completion->filter()->count(),
            'certificates' => $historyItems->filter(fn ($participant) => ($participant->training->isPublicProgram()
                ? ($programProgress->get($participant->id)['learning_complete'] ?? false)
                : $completion[$participant->id])
                && filled($participant->certificate?->final_file_path) && filled($participant->certificate?->sent_at))->count(),
            'latest_year' => $historyItems->first()?->training?->tgl_selesai
                ? \Carbon\Carbon::parse($historyItems->first()->training->tgl_selesai)->year
                : null,
        ];

        return view('participant.history', compact('history', 'summary', 'search', 'searchError', 'completion', 'programProgress'));
    }

    // Upload Kelengkapan & Masuk Folder Otomatis
    public function uploadRequirement(Request $request, $id)
    {
        $allowedMimes = ($request->type == 'pas_foto') ? 'jpeg,png,jpg' : 'pdf';

        $request->validate([
            'file' => "required|mimes:$allowedMimes|max:5120",
            'type' => 'required|in:biodata,surat_tugas,pas_foto,sertifikat'
        ]);

        $user = Auth::user();
        $training = Training::with('folder')->findOrFail($id);

        // PERBAIKAN: Pencarian data peserta agar tidak langsung menampilkan 404
        $participant = Participant::where('training_id', $id)
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhere('nip_nik', $user->nip_nik);
            })->first();

        // Jika tidak ditemukan juga, beri pesan error yang jelas 
        if (!$participant) {
            return redirect()->route('participant.training.show', ['id' => $id, 'tab' => 'kelengkapan'])
                ->with('error', 'Data peserta tidak ditemukan. Pastikan Anda sudah terdaftar di pelatihan ini.');
        }

        // Pastikan user_id terhubung jika sebelumnya kosong
        if (empty($participant->user_id)) {
            $participant->update(['user_id' => $user->id]);
        }

        // PERBAIKAN: Cari peserta berdasarkan training_id DAN (user_id ATAU nip_nik)
        $participant = Participant::where('training_id', $id)
            ->where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhere('nip_nik', $user->nip_nik);
            })->first();

        // Jika tidak ditemukan juga, baru kita beri pesan error yang jelas (bukan 404)
        if (!$participant) {
            return redirect()->route('participant.training.show', ['id' => $id, 'tab' => 'kelengkapan'])
                ->with('error', 'Data peserta tidak ditemukan. Pastikan Anda sudah terdaftar di pelatihan ini.');
        }

        // Pastikan user_id terhubung jika sebelumnya kosong
        if (empty($participant->user_id)) {
            $participant->update(['user_id' => $user->id]);
        }

        // 1. Dapatkan/Buat Folder Utama Pelatihan
        $parentFolder = Folder::firstOrCreate(
            ['training_id' => $id, 'parent_id' => null],
            [
                'name' => $training->nama_pelatihan,
                'bidang' => $training->bidang,
                'user_id' => Auth::id() ?? 1
            ]
        );

        // 2. Dapatkan/Buat Sub-Folder "KELENGKAPAN PESERTA"
        $subFolder = Folder::firstOrCreate([
            'name' => 'KELENGKAPAN PESERTA',
            'parent_id' => $parentFolder->id, // <--- PERBAIKI INI: Gunakan $parentFolder->id
            'training_id' => $id,
            'bidang' => $training->bidang
        ], ['user_id' => Auth::id() ?? 1]);

        $participantFolder = Folder::firstOrCreate([
            'name' => strtoupper($participant->name),
            'parent_id' => $subFolder->id,
            'training_id' => $id,
            'bidang' => $training->bidang,
        ], ['user_id' => $user->id]);

        // 3. Simpan File
        $extension = $request->file('file')->getClientOriginalExtension();
        $fileName = strtoupper($request->type) . '_' . str_replace(' ', '_', $user->name) . '_' . time() . '.' . $extension;
        $path = $request->file('file')->storeAs('documents', $fileName, 'public');

        // 4. Catat ke tabel Files
        $fileRecord = File::create([
            'folder_id' => $participantFolder->id,
            'display_name' => $fileName,
            'file_path' => $path,
            'file_type' => $extension,
            'file_size' => $request->file('file')->getSize(),
            'user_id' => $user->id
        ]);

        // 5. Update referensi file di tabel Participants
        $column = $request->type . '_file_id';
        $participant->update([$column => $fileRecord->id]);

        $redirectTab = ($request->type === 'sertifikat') ? 'sertifikat' : 'kelengkapan';

        return redirect()->route('participant.training.show', ['id' => $id, 'tab' => $redirectTab])
            ->with('success', 'Berkas ' . strtoupper($request->type) . ' berhasil diunggah.');
    }
}
