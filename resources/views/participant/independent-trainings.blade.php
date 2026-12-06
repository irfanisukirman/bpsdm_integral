<section class="mb-4" aria-labelledby="independent-training-title">
    <h2 id="independent-training-title" class="h5 fw-bold mb-3">Pembelajaran Mandiri</h2>

    <div class="d-grid gap-3">
        @foreach($independentTrainings as $enrollment)
            @php
                $training = $enrollment->training;
                $thumbnail = $training->thumbnail_path
                    ? \Illuminate\Support\Facades\Storage::disk('public')->url($training->thumbnail_path)
                    : asset('assets/img/illustrations/man-with-laptop-light.png');
                $progress = $programProgress->get($enrollment->id);
            @endphp
            <article class="card shadow-sm border-0 overflow-hidden">
                <div class="card-body d-flex flex-column flex-md-row align-items-md-center gap-3">
                    <img src="{{ $thumbnail }}" loading="lazy" alt="" class="independent-training-cover rounded">
                    <div class="flex-grow-1">
                        <span class="badge bg-label-primary mb-2">{{ \App\Models\Training::PROGRAM_SPACE_METHODS[$training->metode] ?? ($training->metode ?: 'Jenis belum ditentukan') }}</span>
                        <h3 class="h6 fw-bold text-break mb-2">{{ $training->nama_pelatihan }}</h3>
                        <p class="small text-muted mb-2"><i class="bx bx-time-five me-1" aria-hidden="true"></i>{{ $training->jp ?? '–' }} JP</p>
                        @if($enrollment->registration_status === 'pending')
                            <span class="badge bg-label-warning">Menunggu Persetujuan</span>
                        @elseif($enrollment->registration_status === 'rejected')
                            <span class="badge bg-label-danger">Pendaftaran Ditolak</span>
                        @else
                            @include('participant.learning-progress', ['percent' => $progress['percent'] ?? 0])
                        @endif
                    </div>
                    @if($enrollment->registration_status === 'approved')
                        <a href="{{ route('participant.learning.room', $training) }}" class="btn btn-success flex-shrink-0">
                            <i class="bx bx-book-open me-1" aria-hidden="true"></i>Buka Ruang Belajar
                        </a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</section>

@push('css')
<style>
    .independent-training-cover {
        width: min(100%, 10rem);
        aspect-ratio: 16 / 9;
        object-fit: cover;
        flex-shrink: 0;
        background: var(--integral-raised, #e9f4ed);
    }
    @media (max-width: 767.98px) {
        .independent-training-cover { width: 100%; }
    }
</style>
@endpush
