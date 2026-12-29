<div class="wis-catalog-grid">
    @forelse($knowledgeItems as $entry)
        @php
            $isKnowledge = true;
            $presentation = $entry->catalogPresentation(true);
            $title = $entry->title;
            $summary = $entry->summary;
            $category = $entry->category?->name;
            $author = $entry->creator;
            $link = route('public.wiscoverse.show',[$entry,'pengetahuan_q'=>$knowledgeSearch ?: null,'pengetahuan'=>$publicKnowledge->currentPage(),'from'=>$standalone ? 'library' : null]);
        @endphp
        @include('wiscoverse.catalog-card')
    @empty
        <div class="wis-catalog-empty"><i class="bx bx-book-open"></i><h5>{{ $knowledgeSearch !== '' ? 'Pengetahuan tidak ditemukan' : 'Belum ada pengetahuan publik yang tersedia' }}</h5></div>
    @endforelse
</div>
