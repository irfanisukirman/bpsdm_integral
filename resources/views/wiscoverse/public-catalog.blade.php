@php
    $standalone = $standalone ?? false;
    $catalogUrl = $standalone ? route('public.wiscoverse.index') : route('landing').'#pengetahuan';
    $clearUrl = $standalone ? $catalogUrl : route('landing', request()->only(['program', 'q', 'pelatihan', 'audience'])).'#pengetahuan';
@endphp
<section id="pengetahuan" class="wiscoverse wis-public-section {{ $standalone ? '' : 'py-5' }}">
    <div class="{{ $standalone ? 'container-fluid px-3 px-lg-5' : 'container' }} py-4">
        @unless($standalone)
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <img src="{{ asset('assets/img/icons/wiscoverse.png') }}?v=928d067c519e" width="35" height="35" alt="" style="object-fit:contain">
                    <span class="text-success fw-semibold">Wiscoverse</span>
                </div>
                <h2 class="fw-bold text-dark mb-1">Daftar Pengetahuan</h2>
                <p class="text-muted mb-0">Jelajahi pengetahuan yang tersedia untuk ASN dan masyarakat.</p>
            </div>
            <span class="text-muted small">{{ number_format($publicKnowledge->total(),0,',','.') }} pengetahuan</span>
        </div>
        @endunless
        <form method="get" action="{{ $catalogUrl }}" class="wis-catalog-search mb-4" role="search">
            @unless($standalone)
            @foreach(['program','q','pelatihan','audience'] as $parameter)
                @if(request()->filled($parameter) && is_scalar(request($parameter)))<input type="hidden" name="{{ $parameter }}" value="{{ request($parameter) }}">@endif
            @endforeach
            @endunless
            <i class="bx bx-search" aria-hidden="true"></i>
            <input name="pengetahuan_q" type="search" class="form-control" value="{{ $knowledgeSearch }}" placeholder="Cari pengetahuan di Wiscoverse..." aria-label="Cari pengetahuan" maxlength="200">
            @if($knowledgeSearch !== '')<a href="{{ $clearUrl }}" class="wis-clear-search" aria-label="Hapus pencarian"><i class="bx bx-x"></i></a>@endif
            <button class="btn btn-success">Cari</button>
        </form>
        @if($standalone && $popularKnowledge->isNotEmpty())
            <h3 class="h5 fw-bold mb-3"><i class="bx bxs-hot text-success me-1"></i>Populer</h3>
            @include('wiscoverse.public-catalog-grid', ['knowledgeItems' => $popularKnowledge])
        @endif
        @if($standalone && $knowledgeSearch === '')
            <h3 class="h5 fw-bold mb-3 mt-4"><i class="bx bx-time-five text-success me-1"></i>Terbaru</h3>
        @endif
        @include('wiscoverse.public-catalog-grid', ['knowledgeItems' => $publicKnowledge])
        @if($publicKnowledge->hasPages())<div class="mt-4">{{ $publicKnowledge->links() }}</div>@endif
    </div>
</section>