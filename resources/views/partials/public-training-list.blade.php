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
        @include('partials.public-training-cards')
    </div>
</section>
