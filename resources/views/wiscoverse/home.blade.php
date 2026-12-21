@extends('layouts.master')
@section('title','Wiscoverse')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse wis-catalog">
    @include('wiscoverse.nav')
    <form method="get" action="{{ route('wiscoverse.index') }}" class="wis-catalog-search mb-4" role="search">
        <i class="bx bx-search" aria-hidden="true"></i>
        <input type="search" name="q" value="{{ $search }}" maxlength="200" placeholder="Cari pengetahuan di Wiscoverse..." aria-label="Cari pengetahuan" class="form-control">
        @if($search !== '')<a href="{{ route('wiscoverse.index') }}" class="wis-clear-search" title="Hapus pencarian" aria-label="Hapus pencarian"><i class="bx bx-x"></i></a>@endif
        <button class="btn btn-success" type="submit">Cari</button>
    </form>
    <div class="wis-catalog-grid">
        @forelse($results as $result)
            @php
                $entry = $result['entry'];
                $isKnowledge = $result['kind'] === 'knowledge';
                $presentation = $isKnowledge ? $entry->catalogPresentation() : [
                    'type'=>'Artikel','icon'=>'bx-news','tone'=>'slate',
                    'thumbnail'=>$entry->photo ? route('wiscoverse.feed.photo',$entry) : null,
                ];
                $title = $isKnowledge ? $entry->title : ($entry->title ?: \Illuminate\Support\Str::limit($entry->body, 90));
                $summary = $isKnowledge ? $entry->summary : $entry->body;
                $category = $isKnowledge ? $entry->category?->name : null;
                $author = $isKnowledge ? $entry->creator : $entry->author;
                $params = [$entry, 'from'=>'home', 'q'=>$search ?: null, 'page'=>$results->currentPage()];
                $link = route($isKnowledge ? 'wiscoverse.show' : 'wiscoverse.feed.show', $params);
            @endphp
            <a class="wis-catalog-card" href="{{ $link }}">
                <div class="wis-catalog-cover wis-cover-{{ $presentation['tone'] }}">
                    <div class="wis-cover-fallback" aria-hidden="true">
                        <i class="bx {{ $presentation['icon'] }}"></i><span>{{ $presentation['type'] }}</span>
                    </div>
                    @if($presentation['thumbnail'])
                        <img src="{{ $presentation['thumbnail'] }}" alt="" loading="lazy" onerror="this.hidden=true">
                    @endif
                    <span class="wis-catalog-type"><i class="bx {{ $presentation['icon'] }}"></i>{{ $presentation['type'] }}</span>
                    @if($category)<span class="wis-catalog-category">{{ $category }}</span>@endif
                </div>
                <div class="wis-catalog-body">
                    <h5>{{ $title }}</h5>
                    <p>{{ $summary }}</p>
                    <div class="wis-catalog-meta">
                        <span title="Jumlah dibaca"><i class="bx bx-show"></i>{{ number_format($entry->view_count, 0, ',', '.') }}</span>
                        <span title="{{ $isKnowledge?'Disimpan':'Disukai' }}"><i class="bx {{ $isKnowledge?'bx-bookmark':'bx-like' }}"></i>{{ number_format($isKnowledge ? $entry->favorites_count : $entry->likes_count, 0, ',', '.') }}</span>
                        <span class="wis-catalog-author" title="{{ $author?->instansi ?: $author?->name }}">{{ $author?->instansi ?: $author?->name }}</span>
                    </div>
                </div>
            </a>
        @empty
            <div class="wis-catalog-empty"><i class="bx bx-book-open"></i><h5>{{ $search !== '' ? 'Pengetahuan tidak ditemukan' : 'Belum ada pengetahuan yang tersedia' }}</h5>@if($search !== '')<a href="{{ route('wiscoverse.index') }}" class="btn btn-outline-success">Lihat semua pengetahuan</a>@endif</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $results->links() }}</div>
</div>
@endsection