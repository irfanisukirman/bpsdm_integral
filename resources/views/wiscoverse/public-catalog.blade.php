<section id="pengetahuan" class="wiscoverse wis-public-section py-5">
    <div class="container py-4">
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
        <form method="get" action="{{ route('landing') }}#pengetahuan" class="wis-catalog-search mb-4" role="search">
            @foreach(['program','q','pelatihan'] as $parameter)
                @if(request()->filled($parameter) && is_scalar(request($parameter)))<input type="hidden" name="{{ $parameter }}" value="{{ request($parameter) }}">@endif
            @endforeach
            <i class="bx bx-search" aria-hidden="true"></i>
            <input name="pengetahuan_q" type="search" class="form-control" value="{{ $knowledgeSearch }}" placeholder="Cari pengetahuan di Wiscoverse..." aria-label="Cari pengetahuan" maxlength="200">
            @if($knowledgeSearch !== '')<a href="{{ route('landing',request()->only(['program','q','pelatihan'])) }}#pengetahuan" class="wis-clear-search" aria-label="Hapus pencarian"><i class="bx bx-x"></i></a>@endif
            <button class="btn btn-success">Cari</button>
        </form>
        <div class="wis-catalog-grid">
            @forelse($publicKnowledge as $entry)
                @php
                    $isKnowledge = true;
                    $presentation = $entry->catalogPresentation(true);
                    $title = $entry->title;
                    $summary = $entry->summary;
                    $category = $entry->category?->name;
                    $author = $entry->creator;
                    $link = route('public.wiscoverse.show',[$entry,'pengetahuan_q'=>$knowledgeSearch ?: null,'pengetahuan'=>$publicKnowledge->currentPage()]);
                @endphp
                @include('wiscoverse.catalog-card')
            @empty
                <div class="wis-catalog-empty"><i class="bx bx-book-open"></i><h5>{{ $knowledgeSearch !== '' ? 'Pengetahuan tidak ditemukan' : 'Belum ada pengetahuan publik yang tersedia' }}</h5></div>
            @endforelse
        </div>
        @if($publicKnowledge->hasPages())<div class="mt-4">{{ $publicKnowledge->links() }}</div>@endif
    </div>
</section>