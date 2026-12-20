<div class="row g-4">
    @forelse($publicTrainings as $training)
        @php
            $start = \Carbon\Carbon::parse($training->tgl_mulai);
            $end = \Carbon\Carbon::parse($training->tgl_selesai);
            $period = $training->registrationPeriodStatus($today);
            [$status, $tone] = match ($period) {
                'upcoming' => ['Mendatang', 'warning'],
                'closed' => ['Selesai', 'secondary'],
                default => ['Berjalan', 'success'],
            };
            $thumbnail = $training->thumbnail_path
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($training->thumbnail_path)
                : asset('assets/img/illustrations/man-with-laptop-light.png');
            $isProgramSpace = isset(\App\Models\Training::PROGRAM_SPACES[$training->program_space]);
            $learningType = $isProgramSpace ? (\App\Models\Training::PROGRAM_SPACE_METHODS[$training->metode] ?? null) : 'Blended Learning';
            $canRegister = $isProgramSpace && in_array($training->registration_mode, ['public', 'approval'], true);
            $enrollment = ($showEnrollment ?? false) ? $training->participants->first() : null;
            $organizer = $training->learningOrganizer;
            $platformLabel = \App\Models\Training::PROGRAM_SPACES[$training->program_space] ?? 'Integral';
            $platformLogo = match ($training->program_space) {
                'sistapraja' => 'assets/img/icons/sistapraja.png',
                'my-talenta-jabar' => 'assets/img/icons/my-talenta-jabar.png',
                default => 'assets/img/favicon/inte.png',
            };
        @endphp
        <div class="col-sm-6 col-lg-4">
            <article class="card h-100 overflow-hidden border-0 shadow-sm public-training-card">
                <div class="public-training-cover">
                    <img src="{{ $thumbnail }}" alt="" loading="lazy" class="w-100 d-block public-training-image" style="aspect-ratio:16/9;object-fit:cover;background:#e9f4ed">
                    <span class="catalog-card-status catalog-card-status-{{ $tone }}"><i class="bx bx-{{ $tone === 'success' ? 'pulse' : ($tone === 'warning' ? 'calendar' : 'check-circle') }}" aria-hidden="true"></i>{{ $status }}</span>
                    @if($enrollment?->registration_status === 'approved')
                        <div class="public-training-register">
                            <a href="{{ route($isProgramSpace ? 'participant.learning.room' : 'participant.training.show', $training) }}" class="btn btn-sm btn-success"
                               aria-label="Buka Ruang Belajar {{ $training->nama_pelatihan }}">{{ $isProgramSpace ? 'Buka Ruang Belajar' : 'Detail Pelatihan' }}</a>
                        </div>
                    @elseif($period === 'open' && !$isProgramSpace && (!$enrollment || $enrollment->registration_status === 'rejected'))
                        <div class="public-training-register">
                            <a href="{{ route('participant.special-registration', $training) }}" class="btn btn-sm btn-success">
                                <i class="bx bx-key me-1" aria-hidden="true"></i>Daftar dengan Token
                            </a>
                        </div>
                    @elseif($period === 'open' && $canRegister && !$enrollment)
                        <div class="public-training-register">
                            <a href="{{ (isset($registrationPortal) && auth()->guest()
                                ? route('login', ['portal' => $registrationPortal, 'program' => $training->proper_uid])
                                : route('participant.program-registration', $training->proper_uid)) }}" class="btn btn-sm btn-success"
                               aria-label="Daftar Pelatihan {{ $training->nama_pelatihan }}">Daftar Pelatihan</a>
                        </div>
                    @endif
                </div>
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap gap-1 mb-2 catalog-card-tags">
                        @if($organizer)<span class="badge bg-label-info">Pelatihan Kolaborasi</span>@endif
                        @if(!$isProgramSpace && isset(\App\Models\Training::SPECIAL_AUDIENCES[$training->special_audience]))
                            <span class="badge bg-label-info">{{ \App\Models\Training::SPECIAL_AUDIENCES[$training->special_audience] }}</span>
                        @endif
                        @if($learningType)<span class="badge bg-label-success">{{ $learningType }}</span>@endif
                        <span class="badge {{ $canRegister ? 'bg-success text-white' : 'bg-label-secondary' }}">{{ $canRegister ? 'Umum' : 'Khusus' }}</span>
                    </div>
                    <h3 class="h5 fw-bold text-break mb-3 catalog-card-title">{{ $training->nama_pelatihan }}</h3>
                    <div class="d-flex flex-wrap gap-3 small text-muted catalog-card-meta">
                        <span><i class="bx bx-group text-primary me-1" aria-hidden="true"></i>{{ number_format($training->approved_participants_count, 0, ',', '.') }} peserta</span>
                        <span><i class="bx bx-time-five text-primary me-1" aria-hidden="true"></i>{{ $training->jp ?? '–' }} JP</span>
                        <span><i class="bx bx-calendar text-primary me-1" aria-hidden="true"></i>{{ $start->translatedFormat('d M Y') }}@if(!$start->isSameDay($end)) &ndash; {{ $end->translatedFormat('d M Y') }}@endif</span>
                    </div>
                    @if($enrollment)
                        <p class="small text-muted mb-0 mt-3">{{ match($enrollment->registration_status) {
                            'approved' => 'Anda sudah terdaftar.',
                            'pending' => 'Sedang menunggu persetujuan pengelola.',
                            'rejected' => 'Pendaftaran tidak disetujui.',
                            default => 'Status pendaftaran belum tersedia.',
                        } }}</p>
                    @elseif($period !== 'open' && (!$isProgramSpace || $canRegister))
                        <p class="catalog-registration-note small mb-0 mt-3"><i class="bx bx-lock-alt me-1" aria-hidden="true"></i>{{ $period === 'upcoming' ? 'Pendaftaran dibuka '.$start->translatedFormat('d M Y').'.' : 'Pendaftaran sudah ditutup.' }}</p>
                    @elseif(!$isProgramSpace)
                        <p class="small text-muted mb-0 mt-3">Pendaftaran dengan token undangan.</p>
                    @elseif($isProgramSpace && !$canRegister)
                        <p class="small text-muted mb-0 mt-3">Peserta ditambahkan oleh admin.</p>
                    @elseif($canRegister && $training->registration_mode === 'approval')
                        <small class="d-block text-muted mt-3">Perlu persetujuan pengelola.</small>
                    @elseif($canRegister && $training->registration_password_hash)
                        <small class="d-block text-muted mt-3">Perlu kata sandi pendaftaran.</small>
                    @endif
                </div>
                <div class="card-footer d-flex align-items-center gap-2 border-top py-3 mt-auto catalog-card-organizer">
                    <img src="{{ $organizer?->logo_url ?? asset('assets/img/favicon/inte.png') }}" alt=""
                        width="38" height="38" loading="lazy" class="rounded flex-shrink-0" style="object-fit: contain">
                    <div class="small text-break flex-grow-1">
                        <span class="d-block text-muted">Penyelenggara</span>
                        <strong class="d-block">{{ $organizer?->name ?? 'Integral' }}</strong>
                        @if($isProgramSpace || $organizer)<span class="text-muted">{{ $platformLabel }}</span>@endif
                    </div>
                    @if($isProgramSpace || $organizer)
                        <img src="{{ asset($platformLogo) }}" alt="{{ $platformLabel }}" width="25" height="25"
                            loading="lazy" class="flex-shrink-0" style="object-fit: contain">
                    @endif
                </div>
            </article>
        </div>
    @empty
        <div class="col-12 text-center text-muted py-4">{{ filled($search ?? '') ? 'Pelatihan tidak ditemukan.' : 'Belum ada pelatihan.' }}</div>
    @endforelse
</div>
@if($publicTrainings->hasPages())<div class="mt-4">{{ $publicTrainings->links() }}</div>@endif
