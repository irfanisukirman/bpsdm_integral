@php
    $catalogRoute = isset($publicCatalogPlatform) ? 'public.training.catalog' : 'landing';
    $catalogParams = isset($publicCatalogPlatform) ? ['platform' => $publicCatalogPlatform] : array_filter(['audience' => $audience]);
@endphp
<section id="daftar-pelatihan" class="welcome-catalog {{ isset($publicCatalogPlatform) ? 'pb-5' : 'py-5' }}" style="scroll-margin-top: 5rem">
    <div class="{{ isset($publicCatalogPlatform) ? 'container-fluid px-3 px-lg-5' : 'container' }} py-3 py-lg-4">
        <div class="catalog-heading d-flex flex-wrap align-items-end {{ isset($publicCatalogPlatform) ? 'justify-content-center' : 'justify-content-between' }} gap-3 mb-4">
            @unless(isset($publicCatalogPlatform))
            <div>
                <h2 class="fw-bold text-dark mb-1">{{ match ($audience) { 'asn' => 'Pelatihan ASN', 'public' => 'Pelatihan Masyarakat', default => 'Daftar Pelatihan' } }}</h2>
                <p class="text-muted mb-0">Pilih pembelajaran yang sesuai dengan kebutuhan Anda.</p>
            </div>
            @endunless
            <form method="GET" action="{{ route($catalogRoute, isset($publicCatalogPlatform) ? $catalogParams : []) }}#daftar-pelatihan" class="catalog-search" role="search">
                @if($audience && !isset($publicCatalogPlatform))<input type="hidden" name="audience" value="{{ $audience }}">@endif
                @if($publicProgram)<input type="hidden" name="program" value="{{ $publicProgram }}">@endif
                <label for="catalog-search" class="visually-hidden">Cari pelatihan</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bx bx-search" aria-hidden="true"></i></span>
                    <input class="form-control" type="search" name="q" id="catalog-search" maxlength="120" value="{{ $search }}" placeholder="Cari pelatihan atau penyelenggara">
                    @if($search !== '')<a href="{{ route($catalogRoute, $catalogParams + array_filter(['program' => $publicProgram])) }}#daftar-pelatihan" class="btn btn-outline-secondary" aria-label="Hapus pencarian"><i class="bx bx-x" aria-hidden="true"></i></a>@endif
                    <button type="submit" class="btn btn-success">Cari</button>
                </div>
            </form>
        </div>
        <div class="mb-4 {{ isset($publicCatalogPlatform) ? 'd-flex flex-column align-items-center gap-3' : 'catalog-filter-bar' }}">
            <nav class="d-flex flex-wrap gap-2 {{ isset($publicCatalogPlatform) ? 'justify-content-center' : '' }}" aria-label="Program pelatihan">
                @foreach(['' => 'Semua', 'pelatihan' => 'Blended Learning', ...\App\Models\Training::PROGRAM_SPACE_METHODS] as $key => $label)
                    <a href="{{ route($catalogRoute, $catalogParams + array_filter(['program' => $key, 'q' => $search], fn ($value) => filled($value))) }}#daftar-pelatihan"
                       class="{{ isset($publicCatalogPlatform)
                           ? 'btn btn-sm rounded-pill px-3 '.(($publicProgram ?? '') === $key ? 'btn-success' : 'btn-outline-success')
                           : 'catalog-filter '.(($publicProgram ?? '') === $key ? 'is-active' : '') }}"
                       @if(($publicProgram ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            @if($audience && !isset($publicCatalogPlatform))<a class="small fw-semibold text-success" href="{{ route('landing') }}#daftar-pelatihan">Lihat semua sasaran</a>@endif
            <span class="catalog-result-count text-muted small">{{ number_format($publicTrainings->total(), 0, ',', '.') }} pelatihan</span>
        </div>
        @include('partials.public-training-cards')
    </div>
</section>
