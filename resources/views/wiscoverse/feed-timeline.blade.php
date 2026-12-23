@extends('layouts.master')
@section('title','Feed Wiscoverse')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-bookmark">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @include('wiscoverse.nav')
    <div class="wis-social-layout">
        <aside class="wis-social-profile">
            <div class="card wis-social-profile-card">
                <div class="wis-social-profile-banner"></div>
                <div class="wis-social-profile-content">
                    @include('wiscoverse.feed-avatar',['author'=>$viewer])
                    <h5 class="mb-1">{{ $viewer->name }}</h5>
                    <p class="small text-muted mb-3">{{ $viewer->instansi ?: 'Pengguna Integral' }}</p>
                    <div class="wis-social-profile-stats">
                        <a href="{{ route('wiscoverse.index',['tab'=>'feed','author'=>$viewer->id]) }}"><span>Feed saya</span><strong>{{ number_format($myPosts,0,',','.') }}</strong></a>
                        <a href="{{ route('wiscoverse.index',['tab'=>'mine']) }}"><span>Pengetahuan terbit</span><strong>{{ number_format($myKnowledge,0,',','.') }}</strong></a>
                        <a href="{{ route('wiscoverse.index',['tab'=>'saved']) }}"><span>Feed tersimpan</span><strong data-saved-count>{{ number_format($mySaved,0,',','.') }}</strong></a>
                    </div>
                </div>
            </div>
        </aside>
        <main class="wis-social-main">
            <div class="card wis-social-compose">
                @include('wiscoverse.feed-avatar',['author'=>$viewer])
                <a href="{{ route('wiscoverse.feed.create') }}" class="wis-social-compose-input">Apa yang ingin Anda bagikan?</a>
                <a href="{{ route('wiscoverse.feed.create') }}" class="btn btn-success wis-social-compose-button" title="Buat Feed" aria-label="Buat Feed"><i class="bx bx-edit-alt"></i><span>Buat Feed</span></a>
            </div>
            <form method="get" action="{{ route('wiscoverse.index') }}" class="wis-social-search mt-3" role="search">
                <input type="hidden" name="tab" value="feed">
                @if($authorId)<input type="hidden" name="author" value="{{ $authorId }}">@endif
                <i class="bx bx-search" aria-hidden="true"></i><input type="search" name="q" value="{{ $search }}" placeholder="Cari judul, isi atau nama pengguna..." class="form-control" aria-label="Cari feed" maxlength="200">
                <button type="submit" class="btn btn-outline-success btn-sm">Cari</button>
            </form>
            <div class="d-flex align-items-center justify-content-between gap-2 mt-3 mb-2">
                <h6 class="mb-0">{{ $authorId ? 'Feed kontributor' : 'Feed terbaru' }}</h6>
                @if($authorId || $search !== '')<a href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" class="small text-success">Lihat semua</a>@else<small class="text-muted">{{ number_format($posts->total(),0,',','.') }} postingan</small>@endif
            </div>
            @forelse($posts as $post)
                @include('wiscoverse.timeline-card')
            @empty
                <div class="card card-body text-center py-5"><i class="bx bx-conversation fs-1 text-success mb-2"></i><h6>{{ $authorId || $search !== '' ? 'Feed tidak ditemukan' : 'Belum ada feed' }}</h6><p class="mb-0 text-muted small">{{ $authorId || $search !== '' ? 'Coba cari dengan kata kunci lain.' : 'Bagikan wawasan Anda melalui tombol Buat Feed.' }}</p></div>
            @endforelse
            <div class="mt-3">{{ $posts->links() }}</div>
        </main>
        <aside class="wis-social-recommendations">
            <div class="card wis-social-side-card">
                <h6><span class="wis-side-icon is-hot"><i class="bx bxs-hot"></i></span>Feed Populer</h6>
                @forelse($popularPosts as $item)
                    <a class="wis-social-side-feed" href="{{ route('wiscoverse.index',['tab'=>'feed','post'=>$item->id]) }}">
                        <span class="wis-side-title">{{ $item->title ?: \Illuminate\Support\Str::limit($item->body,85) }}</span>
                        <span class="small text-muted">{{ $item->author?->name }}</span>
                        <span class="small text-muted"><i class="bx bx-heart"></i> {{ $item->likes_count }} <span class="mx-1">·</span><i class="bx bx-show"></i> {{ $item->view_count }}</span>
                    </a>
                @empty<p class="small text-muted mb-0">Belum ada feed populer.</p>@endforelse
            </div>
            <div class="card wis-social-side-card">
                <h6><span class="wis-side-icon"><i class="bx bx-group"></i></span>Kontributor Aktif</h6>
                @forelse($contributors as $contributor)
                    <a href="{{ route('wiscoverse.index',['tab'=>'feed','author'=>$contributor->user_id]) }}" class="wis-social-contributor">
                        @include('wiscoverse.feed-avatar',['author'=>$contributor->author])
                        <span class="min-w-0"><strong>{{ $contributor->author?->name }}</strong><small class="text-muted">{{ $contributor->total }} feed</small></span>
                    </a>
                @empty<p class="small text-muted mb-0">Belum ada kontributor.</p>@endforelse
            </div>
            <div class="card wis-social-side-card">
                <h6><span class="wis-side-icon"><i class="bx bx-book-open"></i></span>Pengetahuan Terbaru</h6>
                @forelse($latestKnowledge as $item)
                    <a href="{{ route('wiscoverse.show',[$item,'from'=>'feed']) }}" class="wis-social-knowledge">
                        <img src="{{ $item->thumbnailUrl() }}" alt="" loading="lazy">
                        <span class="wis-side-title">{{ $item->title }}</span>
                    </a>
                @empty<p class="small text-muted mb-0">Belum ada pengetahuan.</p>@endforelse
                <a href="{{ route('wiscoverse.index') }}" class="small text-success fw-semibold mt-2">Jelajahi pengetahuan <i class="bx bx-right-arrow-alt"></i></a>
            </div>
        </aside>
    </div>
    <div id="wis-social-notice" class="wis-social-notice" role="status" aria-live="polite" hidden></div>
</div>
@endsection
@push('js')
<script src="{{ asset('assets/js/wiscoverse-social.js') }}?v=1"></script>
@endpush