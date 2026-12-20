<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Training extends Model
{
    public const COOPERATION_OPTIONS = ['APBD Provinsi/Mandiri', 'Kerjasama/Fasilitasi', 'Kerjasama/Pengiriman'];
    public const FUNDING_SOURCE_OPTIONS = ['APBN', 'APBD', 'APBD Kab/Kota'];
    public const PROGRAM_SPACES = ['sistapraja' => 'Sistapraja', 'my-talenta-jabar' => 'MyTalentaJabar'];
    public const PROGRAM_SPACE_METHODS = ['mooc' => 'MOOC', 'webinar' => 'Webinar', 'micro teaching' => 'Micro Teaching'];
    public const SPECIAL_AUDIENCES = ['asn' => 'ASN', 'public' => 'Masyarakat (Non-ASN)'];
    public const REGISTRATION_MODES = ['private' => 'Private', 'public' => 'Publik', 'approval' => 'Approval'];

    protected $hidden = ['registration_password_hash', 'registration_password_encrypted'];
    protected $attributes = ['forum_enabled' => true];

    public function scopeVisibleInCatalog(Builder $query): Builder
    {
        return $query->where(fn ($visibility) => $visibility
            ->whereNotIn('program_space', array_keys(self::PROGRAM_SPACES))
            ->orWhere('learning_published', true))
            ->where(fn ($portal) => $portal->whereNull('learning_organizer_id')
                ->orWhereHas('learningOrganizer', fn ($organizer) => $organizer->where('portal_active', true)));
    }

    public function scopeForumAccessibleTo(Builder $query, User $user): Builder
    {
        $query->where('forum_enabled', true);
        return match ($user->role) {
            'superadmin' => $query,
            'admin_bidang' => filled($user->bidang) ? $query->whereNull('learning_organizer_id')->where('bidang', $user->bidang) : $query->whereRaw('1 = 0'),
            'penyelenggara_pelatihan' => $user->learning_organizer_id
                ? $query->whereIn('program_space', array_keys(self::PROGRAM_SPACES))->where('learning_organizer_id', $user->learning_organizer_id)
                : $query->whereRaw('1 = 0'),
            default => $query->when($user->role === 'participant', fn ($query) => $query->visibleInCatalog())->where(function ($access) use ($user) {
                $access->whereHas('schedules', fn ($schedule) => $schedule->where('pengajar_id', $user->id))
                    ->orWhereHas('participants', fn ($participant) => $participant
                        ->where(fn ($identity) => $identity->where('user_id', $user->id)
                            ->when(filled($user->nip_nik ?: $user->username), fn ($legacy) => $legacy->orWhere(fn ($unlinked) => $unlinked
                                ->whereNull('user_id')->where('nip_nik', $user->nip_nik ?: $user->username))))
                        ->where(fn ($status) => $status->where('registration_status', 'approved')->orWhereNull('registration_status')));
            }),
        };
    }

    public function scopeForParticipantAudience(Builder $query, ?string $category): Builder
    {
        return $query->where(fn (Builder $scope) => $scope
            ->where('program_space', '!=', 'pelatihan')
            ->orWhereNull('special_audience')
            ->orWhere('special_audience', $category));
    }

    public function allowsSpecialAudience(User $user): bool
    {
        return $this->special_audience === null || $this->special_audience === $user->profile_category;
    }

    public function scopeForPublicCatalog(Builder $query, string $today): Builder
    {
        return $query->withCount(['participants as approved_participants_count' => fn ($participants) => $participants->where('registration_status', 'approved')])
            ->orderByRaw('CASE WHEN tgl_mulai <= ? AND tgl_selesai >= ? THEN 0 WHEN tgl_mulai > ? THEN 1 ELSE 2 END', [$today, $today, $today])
            ->orderByRaw('CASE WHEN tgl_mulai > ? THEN tgl_mulai END ASC', [$today])
            ->orderByDesc('tgl_mulai')->orderByDesc('id');
    }

    public function scopeSearchPublicCatalog(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
            ->where('nama_pelatihan', 'like', '%'.$search.'%')
            ->when(str_contains('integral', mb_strtolower($search)), fn ($matches) => $matches->orWhereNull('learning_organizer_id'))
            ->orWhereHas('learningOrganizer', fn ($organizer) => $organizer->where('name', 'like', '%'.$search.'%'))));
    }

    public function registrationPeriodStatus(?string $today = null): string
    {
        $today ??= now('Asia/Jakarta')->toDateString();
        if (!$this->tgl_mulai || !$this->tgl_selesai) return 'closed';

        return match (true) {
            $today < Carbon::parse($this->tgl_mulai)->toDateString() => 'upcoming',
            $today > Carbon::parse($this->tgl_selesai)->toDateString() => 'closed',
            default => 'open',
        };
    }

    public function registrationPeriodMessage(): string
    {
        return match ($this->registrationPeriodStatus()) {
            'upcoming' => 'Pendaftaran dibuka pada '.Carbon::parse($this->tgl_mulai)->translatedFormat('d F Y').'.',
            'closed' => 'Pendaftaran pelatihan sudah ditutup.',
            default => 'Pendaftaran dibuka.',
        };
    }

    public static function programListRoute(?string $space): string
    {
        return isset(self::PROGRAM_SPACES[$space]) ? $space.'.index' : 'trainings.index';
    }

    public function learningOrganizer()
    {
        return $this->belongsTo(LearningOrganizer::class);
    }

    public function isPublicProgram(): bool
    {
        return isset(self::PROGRAM_SPACES[$this->program_space]);
    }

    public function classroomRoute(string $action): string
    {
        return isset(self::PROGRAM_SPACES[$this->program_space])
            ? $this->program_space.'.kelas.'.$action
            : 'learning.'.$action;
    }

    public function getProgramEvaluasiAttribute($value): string
    {
        return \App\Support\EvaluationProgram::normalize($value);
    }

    public function setProgramEvaluasiAttribute($value): void
    {
        $this->attributes['program_evaluasi'] = \App\Support\EvaluationProgram::normalize($value);
    }

    public function evaluationRoles(): array
    {
        return \App\Support\EvaluationProgram::roles($this->program_evaluasi);
    }

    public function evaluationRoleLabels(): array
    {
        return array_intersect_key(['mandiri' => 'Mandiri', 'atasan' => 'Atasan Langsung', 'rekan' => 'Rekan Kerja'], array_flip($this->evaluationRoles()));
    }

    protected $guarded = [];

    protected $fillable = [
        'nama_pelatihan',
        'invitation_code',
        'link_lms',
        'bidang',
        'program_evaluasi',
        'model',
        'metode',
        'lokasi',
        'angkatan',
        'kerjasama',
        'program_space',
        'learning_organizer_id',
        'registration_mode',
        'registration_password_hash',
        'registration_password_encrypted',
        'sumber_anggaran',
        'is_pemdi',
        'special_audience',
        'jumlah_peserta',
        'jp',
        'tgl_mulai',
        'tgl_selesai',
        'evaluation_l1_opens_on',
        'evaluation_l34_opens_on',
        'created_by',
    ];

    protected $casts = [
        'is_pemdi' => 'boolean',
        'forum_enabled' => 'boolean',
        'registration_password_encrypted' => 'encrypted',
        'l34_report_signatories' => 'array', 'monitoring_report_signatories' => 'array',
        'evaluation_l1_opens_on' => 'date', 'evaluation_l34_opens_on' => 'date',
        'technical_l2_recap' => 'array', 'pkp_level2' => 'array',
    ];

    public function monitoringReportSignatories(): array
    {
        return array_replace([
            'head_title' => 'Kepala Bidang Sertifikasi Kompetensi dan Pengelolaan Kelembagaan',
            'head_name' => 'RISGIYANTO S.Si., M.Kom.', 'head_nip' => '197011012007011010',
            'monitor_title' => 'Tim Monitoring', 'monitor_name' => 'Tantan Gunawan, M.I.Kom',
            'monitor_nip' => '197307012014111001',
        ], $this->monitoring_report_signatories ?? []);
    }

    public function l34ReportSignatories(): array
    {
        return array_replace([
            'head_title' => 'Kepala Bidang Sertifikasi Kompetensi dan Pengelolaan Kelembagaan',
            'head_name' => 'Angga Muchlis Al-Rachmat,S.I.P., M.Si.',
            'head_nip' => '197905012009021001',
            'monitor_title' => 'Tim Monitoring',
            'monitor_name' => 'Lucky Rizki Rachmadi, S.Pi.',
            'monitor_nip' => '198904112014031002',
        ], $this->l34_report_signatories ?? []);
    }

    public function getSisaHariAttribute()
    {
        $today = Carbon::now()->startOfDay();
        $end = Carbon::parse($this->tgl_selesai)->startOfDay();
        
        return (int) $today->diffInDays($end, false);
    }

    /**
     * Relasi ke Tabel Schedule (Satu Pelatihan memiliki Banyak Jadwal)
     */
    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }
    public function stages() {
        return $this->hasMany(TrainingStage::class);
    }

    /**
     * Relasi ke Tabel Participant (Satu Pelatihan memiliki Banyak Peserta)
     */
    public function identityCardSetting()
    {
        return $this->hasOne(TrainingIdentityCardSetting::class);
    }

    public function participants()
    {
        return $this->hasMany(Participant::class);
    }

    public function finalQuiz()
    {
        return $this->quizFor('posttest');
    }

    public function pretestQuiz()
    {
        return $this->quizFor('pretest');
    }

    public function quizFor(string $kind)
    {
        return $this->hasOne(TrainingFinalQuiz::class)->withAttributes(['kind' => $kind]);
    }

    public function level2Questions(): array
    {
        return $this->finalQuiz?->questions ?? $this->pretestQuiz?->questions ?? [];
    }

    public function level2PublicToken(): ?string
    {
        return collect([$this->finalQuiz, $this->pretestQuiz])->filter()->sortBy('id')->first()?->public_token;
    }

    public function evaluationL1TextSummary()
    {
        return $this->hasOne(EvaluationL1TextSummary::class);
    }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function messages() { return $this->hasMany(TrainingMessage::class); }

    public function monitoringResults()
    {
        return $this->hasMany(MonitoringResult::class);
    }

    public function summaries() { 
        return $this->hasMany(MonitoringSummary::class); 
    }

    public function getCurrentActivityAttribute()
    {
        // Pastikan timezone sudah Asia/Jakarta di config/app.php atau .env
        $now = \Carbon\Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();
        $currentTime = $now->toTimeString();

        return $this->schedules()
            ->where('date', $today)
            ->where('start_time', '<=', $currentTime)
            ->where('end_time', '>=', $currentTime)
            ->first(); // Mengambil sesi pertama yang cocok
    }

    public function getTglSebarL34Attribute(): ?Carbon
    {
        return $this->evaluation_l34_opens_on
            ? Carbon::parse($this->evaluation_l34_opens_on->toDateString(), 'Asia/Jakarta')
            : null;
    }

    public function isL34Open(): bool
    {
        $opensAt = $this->tgl_sebar_l34;

        return $opensAt !== null && now('Asia/Jakarta')->greaterThanOrEqualTo($opensAt);
    }

    /**
     * Menghitung Sisa Hari Menuju Sebar Kuisioner
     */
    public function getSisaHariSebarAttribute(): ?int
    {
        $today = \Carbon\Carbon::now('Asia/Jakarta')->startOfDay();
        $target = $this->tgl_sebar_l34;

        // Menghasilkan angka positif jika masa depan, negatif jika sudah lewat
        return $target ? (int) $today->diffInDays($target, false) : null;
    }
    
    protected static function boot() {
        parent::boot();
        static::creating(function ($model) {
            $model->proper_uid = (string) \Illuminate\Support\Str::uuid();
            $model->invitation_code = strtoupper(\Illuminate\Support\Str::random(6));
        });
    }

    public function folder() {
        return $this->hasOne(Folder::class, 'training_id');
    }

    public function activityReport() { return $this->hasOne(TrainingActivityReport::class); }
    public function activityDocumentations() { return $this->hasMany(TrainingActivityDocumentation::class); }
    public function executionNotes() { return $this->hasMany(TrainingExecutionNote::class); }
    public function participantCertificates() { return $this->hasMany(ParticipantCertificate::class); }
    public function qualityDocuments() { return $this->hasMany(QualityDocumentRecord::class); }

}
