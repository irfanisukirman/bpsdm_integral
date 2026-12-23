<div class="wis-catalog-grid wis-home-knowledge-grid">
    @forelse($knowledgeItems as $entry)
        @php
            $isKnowledge = true;
            $presentation = $entry->catalogPresentation();
            $title = $entry->title;
            $summary = $entry->summary;
            $category = $entry->category?->name;
            $author = $entry->creator;
            $link = route('wiscoverse.show',[$entry,'from'=>'home','q'=>$search ?: null,'page'=>$latest->currentPage()]);
        @endphp
        @include('wiscoverse.catalog-card')
    @empty
        <div class="wis-catalog-empty"><i class="bx bx-book-open"></i><h5>{{ $search !== '' ? 'Pengetahuan tidak ditemukan' : 'Belum ada pengetahuan yang tersedia' }}</h5>@if($search !== '')<a href="{{ route('wiscoverse.index') }}" class="btn btn-outline-success">Lihat semua pengetahuan</a>@endif</div>
    @endforelse
</div>