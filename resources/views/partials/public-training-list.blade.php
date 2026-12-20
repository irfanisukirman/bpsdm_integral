<section id="daftar-pelatihan" class="welcome-catalog py-5" style="scroll-margin-top: 5rem">
    <div class="container py-3 py-lg-4">
        <div class="catalog-heading d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
            <div>
                <h2 class="fw-bold text-dark mb-1">Daftar Pelatihan</h2>
                <p class="text-muted mb-0">Pilih pembelajaran yang sesuai dengan kebutuhan Anda.</p>
            </div>
            <form method="GET" action="{{ route('landing') }}#daftar-pelatihan" class="catalog-search" role="search">
                @if($publicProgram)<input type="hidden" name="program" value="{{ $publicProgram }}">@endif
                <label for="catalog-search" class="visually-hidden">Cari pelatihan</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bx bx-search" aria-hidden="true"></i></span>
                    <input class="form-control" type="search" name="q" id="catalog-search" maxlength="120" value="{{ $search }}" placeholder="Cari pelatihan atau penyelenggara">
                    @if($search !== '')<a href="{{ route('landing', array_filter(['program' => $publicProgram])) }}#daftar-pelatihan" class="btn btn-outline-secondary" aria-label="Hapus pencarian"><i class="bx bx-x" aria-hidden="true"></i></a>@endif
                    <button type="submit" class="btn btn-success">Cari</button>
                </div>
            </form>
        </div>
        <div class="catalog-filter-bar mb-4">
            <nav class="d-flex flex-wrap gap-2" aria-label="Program pelatihan">
                @foreach(['' => 'Semua', 'pelatihan' => 'Blended Learning', ...\App\Models\Training::PROGRAM_SPACE_METHODS] as $key => $label)
                    <a href="{{ route('landing', array_filter(['program' => $key, 'q' => $search], fn ($value) => filled($value))) }}#daftar-pelatihan"
                       class="catalog-filter {{ ($publicProgram ?? '') === $key ? 'is-active' : '' }}"
                       @if(($publicProgram ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <span class="catalog-result-count text-muted small">{{ number_format($publicTrainings->total(), 0, ',', '.') }} pelatihan</span>
        </div>
        @include('partials.public-training-cards')
    </div>
</section>
