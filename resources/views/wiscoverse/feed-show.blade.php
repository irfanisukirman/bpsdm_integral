@extends('layouts.master')
@section('title',$post->title ?: 'Feed Wiscoverse')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-bookmark">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @include('wiscoverse.nav',['tab'=>'feed'])
    @php
        $from = request('from') === 'home' ? 'home' : (request('from') === 'saved' ? 'saved' : 'feed');
        $back = $from === 'home'
            ? route('wiscoverse.index',['q'=>request('q') ?: null,'page'=>request('page',1)])
            : route('wiscoverse.index',['tab'=>$from,'feed_page'=>request('feed_page',1),'author'=>request('author'),'q'=>request('q')]);
    @endphp
    <a href="{{ $back }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>{{ $from==='home'?'Kembali ke Pengetahuan':($from==='saved'?'Kembali ke Koleksi':'Kembali ke Feed') }}</a>
    <div class="row g-3">
        <div class="col-lg-8">@include('wiscoverse.feed-card', ['detail'=>true])</div>
        <aside class="col-lg-4">
            <div class="card card-body">
                <h5 class="mb-3">Feed lainnya</h5>
                <div class="wis-feed-related">
                    @forelse($otherPosts as $other)
                        @include('wiscoverse.feed-teaser',['post'=>$other,'sourceTab'=>'feed'])
                    @empty
                        <p class="text-muted mb-0">Belum ada feed lainnya.</p>
                    @endforelse
                </div>
                <a href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" class="btn btn-outline-success mt-3">Lihat Semua Feed</a>
            </div>
        </aside>
    </div>
</div>
@endsection
@push('js')
<script src="{{ asset('assets/js/wiscoverse-social.js') }}?v=4"></script>
@endpush
