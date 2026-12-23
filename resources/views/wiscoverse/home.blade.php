@extends('layouts.master')
@section('title','Wiscoverse')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-bookmark">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse wis-catalog">
    @include('wiscoverse.nav')
    <div class="wis-home-layout">
        <aside class="wis-home-feed">
            <div class="wis-home-feed-heading">
                <a href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" class="wis-home-feed-title">Feed Pengetahuan <i class="bx bx-chevron-right" aria-hidden="true"></i></a>
                <a class="btn btn-success wis-home-feed-add" href="{{ route('wiscoverse.feed.create') }}" title="Buat Feed" aria-label="Buat Feed"><i class="bx bx-plus" aria-hidden="true"></i></a>
            </div>
            <div class="wis-home-feed-list">
                @forelse($sidebarPosts as $post)
                    @include('wiscoverse.feed-teaser',['sourceTab'=>'feed'])
                @empty
                    <p class="text-muted small p-3 mb-0">{{ $search !== '' ? 'Feed tidak ditemukan.' : 'Belum ada feed.' }}</p>
                @endforelse
            </div>
            <a href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" class="wis-home-feed-all">Lihat semua feed <i class="bx bx-right-arrow-alt" aria-hidden="true"></i></a>
        </aside>
        <main class="wis-home-knowledge">
            <form method="get" action="{{ route('wiscoverse.index') }}" class="wis-catalog-search wis-home-search mb-4" role="search">
                <i class="bx bx-search" aria-hidden="true"></i>
                <input type="search" name="q" value="{{ $search }}" maxlength="200" placeholder="Cari pengetahuan di Wiscoverse..." aria-label="Cari pengetahuan" class="form-control">
                @if($search !== '')<a href="{{ route('wiscoverse.index') }}" class="wis-clear-search" title="Hapus pencarian" aria-label="Hapus pencarian"><i class="bx bx-x"></i></a>@endif
                <button class="btn btn-success" type="submit">Cari</button>
            </form>
            @if($popular->isNotEmpty())
                <section class="wis-home-section mb-4" aria-labelledby="wis-popular-title">
                    <div class="wis-home-section-heading">
                        <span class="wis-home-section-icon is-popular"><i class="bx bxs-hot" aria-hidden="true"></i></span>
                        <div><h5 id="wis-popular-title">Populer</h5><small class="text-muted">Pengetahuan paling banyak dibaca</small></div>
                    </div>
                    @include('wiscoverse.home-knowledge-cards',['knowledgeItems'=>$popular])
                </section>
            @endif
            <section class="wis-home-section" aria-labelledby="wis-latest-title">
                <div class="wis-home-section-heading">
                    <span class="wis-home-section-icon"><i class="bx bx-time-five" aria-hidden="true"></i></span>
                    <div><h5 id="wis-latest-title">{{ $search !== '' ? 'Hasil Pencarian' : 'Terbaru' }}</h5><small class="text-muted">{{ $search !== '' ? $latest->total().' pengetahuan ditemukan' : 'Pengetahuan terbaru di Wiscoverse' }}</small></div>
                </div>
                @include('wiscoverse.home-knowledge-cards',['knowledgeItems'=>$latest])
                @if($latest->hasPages())<div class="mt-4">{{ $latest->links() }}</div>@endif
            </section>
        </main>
    </div>
</div>
@endsection