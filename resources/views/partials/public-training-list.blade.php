<section id="daftar-pelatihan" class="py-5 bg-light" style="scroll-margin-top: 5rem">
    <div class="container py-3 py-lg-4">
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
            <h2 class="fw-bold text-dark mb-0">Daftar Pelatihan</h2>
            <span class="text-muted">{{ number_format($publicTrainings->total(), 0, ',', '.') }} pelatihan</span>
        </div>
        <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Program pelatihan">
            @foreach(['' => 'Semua', 'pelatihan' => 'Blended Learning', ...\App\Models\Training::PROGRAM_SPACE_METHODS] as $key => $label)
                <a href="{{ route('landing', $key !== '' ? ['program' => $key] : []) }}#daftar-pelatihan"
                   class="btn btn-sm {{ ($publicProgram ?? '') === $key ? 'btn-success' : 'btn-outline-success' }}"
                   @if(($publicProgram ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="row g-4">
            @forelse($publicTrainings as $training)
                @php
                    $start = \Carbon\Carbon::parse($training->tgl_mulai);
                    $end = \Carbon\Carbon::parse($training->tgl_selesai);
                    [$status, $tone] = match (true) {
                        $start->toDateString() > $today => ['Mendatang', 'warning'],
                        $end->toDateString() < $today => ['Selesai', 'secondary'],
                        default => ['Berjalan', 'success'],
                    };
                    $thumbnail = $training->thumbnail_path
                        ? \Illuminate\Support\Facades\Storage::disk('public')->url($training->thumbnail_path)
                        : asset('assets/img/illustrations/man-with-laptop-light.png');
                    $isProgramSpace = isset(\App\Models\Training::PROGRAM_SPACES[$training->program_space]);
                    $learningType = $isProgramSpace ? (\App\Models\Training::PROGRAM_SPACE_METHODS[$training->metode] ?? null) : null;
                    $canRegister = $isProgramSpace && in_array($training->registration_mode, ['public', 'approval'], true);
                @endphp
                <div class="col-sm-6 col-lg-4">
                    <article class="card h-100 overflow-hidden border-0 shadow-sm">
                        <div class="public-training-cover">
                            <img src="{{ $thumbnail }}" alt="" loading="lazy" class="w-100 d-block" style="aspect-ratio:16/9;object-fit:cover;background:#e9f4ed">
                            @if($canRegister)
                                <div class="public-training-register">
                                    <a href="{{ route('participant.program-registration', $training->proper_uid) }}" class="btn btn-sm btn-success"
                                       aria-label="Daftar Pelatihan {{ $training->nama_pelatihan }}">Daftar Pelatihan</a>
                                </div>
                            @endif
                        </div>
                        <div class="card-body p-4">
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                <span class="badge bg-label-{{ $tone }}">{{ $status }}</span>
                                @if($learningType)<span class="badge bg-label-success">{{ $learningType }}</span>@endif
                                <span class="badge {{ $canRegister ? 'bg-success text-white' : 'bg-label-secondary' }}">{{ $canRegister ? 'Umum' : 'Khusus' }}</span>
                            </div>
                            <h3 class="h5 fw-bold text-break mb-3">{{ $training->nama_pelatihan }}</h3>
                            <div class="d-flex flex-wrap gap-3 small text-muted">
                                <span><i class="bx bx-group text-primary me-1" aria-hidden="true"></i>{{ number_format($training->approved_participants_count, 0, ',', '.') }} peserta</span>
                                <span><i class="bx bx-calendar text-primary me-1" aria-hidden="true"></i>{{ $start->translatedFormat('d M Y') }}@if(!$start->isSameDay($end)) &ndash; {{ $end->translatedFormat('d M Y') }}@endif</span>
                                @if(filled($training->kerjasama))
                                    <span><i class="bx bx-buildings text-primary me-1" aria-hidden="true"></i>{{ $training->kerjasama }}</span>
                                @endif
                            </div>
                            @if($isProgramSpace && !$canRegister)
                                <p class="small text-muted mb-0 mt-3">Peserta ditambahkan oleh admin.</p>
                            @elseif($canRegister && $training->registration_mode === 'approval')
                                <small class="d-block text-muted mt-3">Perlu persetujuan pengelola.</small>
                            @elseif($canRegister && $training->registration_password_hash)
                                <small class="d-block text-muted mt-3">Perlu kata sandi pendaftaran.</small>
                            @endif
                        </div>
                    </article>
                </div>
            @empty
                <div class="col-12 text-center text-muted py-4">Belum ada pelatihan.</div>
            @endforelse
        </div>
        @if($publicTrainings->hasPages())<div class="mt-4">{{ $publicTrainings->links() }}</div>@endif
    </div>
</section>
