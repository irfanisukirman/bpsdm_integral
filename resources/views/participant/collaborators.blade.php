@extends('layouts.master')

@php
    $title = $space === 'sistapraja' ? 'Sistapraja Kolaborasi' : 'MyTalenta Kolaborasi';
@endphp
@section('title', $title)
@push('css')
<style>
    .collaboration-page { --collab-green:#087b54; --collab-border:var(--integral-border,#dce7e0); }
    .collaboration-hero { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1.4rem; padding:1.7rem 2rem; border-radius:20px; background:radial-gradient(circle at 88% 0%,rgba(255,255,255,.17),transparent 38%),linear-gradient(115deg,#07573c,#15976a); color:white; box-shadow:0 10px 24px #087b541c; }
    .collaboration-hero-brand { display:flex; gap:1rem; align-items:center; }
    .collaboration-hero-brand img { width:68px; height:68px; object-fit:contain; padding:.4rem; background:white; border-radius:16px; }
    .collaboration-page .collaboration-hero h1 { font-size:clamp(1.35rem,2.2vw,1.9rem); font-weight:800; color:white!important; margin:0 0 .25rem; }
    .collaboration-page .collaboration-hero p { color:#e3f7eb!important; margin:0; font-size:.9rem; }
    .collaboration-hero-count { border:1px solid #ffffff61; border-radius:12px; padding:.75rem 1rem; min-width:145px; background:#ffffff13; }
    .collaboration-hero-count strong { color:white!important; font-size:1.65rem; display:block; line-height:1.2; }
    .collaboration-hero-count span { color:#e3f7eb!important; font-size:.8rem; }
    .collaboration-search { max-width:440px; width:100%; display:flex; align-items:center; gap:.5rem; padding:.35rem .55rem .35rem .85rem; background:var(--integral-surface,#fff); border:1px solid var(--collab-border); border-radius:12px; }
    .collaboration-search > i { font-size:1.3rem; color:var(--collab-green); }
    .collaboration-search .form-control { border:0!important; box-shadow:none; min-width:0; background:transparent!important; }
    .collaboration-search:focus-within { border-color:var(--collab-green); }
    .collab-card { position:relative; display:flex; flex-direction:column; height:100%; background:var(--integral-surface,#fff); border:1px solid var(--collab-border); border-radius:16px; overflow:hidden; text-decoration:none; transition:transform .23s ease,box-shadow .23s ease,border-color .23s ease; box-shadow:0 5px 18px rgba(24,72,48,.04); }
    .collab-card:hover,.collab-card:focus-visible { transform:translateY(-5px); border-color:var(--collab-green); box-shadow:0 12px 28px rgba(8,123,84,.13); }
    .collab-card-top { height:100px; position:relative; background:radial-gradient(circle at 85% 5%,#ffffff35,transparent 45%),linear-gradient(115deg,#07573c,#15976a); }
    .collab-card-top::after { content:""; position:absolute; width:115px; height:115px; right:-26px; top:-45px; border:18px solid #ffffff15; border-radius:50%; }
    .collab-card-logo { position:absolute; z-index:1; bottom:-35px; left:1.1rem; width:78px; height:78px; padding:.5rem; object-fit:contain; background:#fff; border:3px solid #fff; border-radius:16px; box-shadow:0 4px 12px #052a1b24; }
    .collab-card-type { position:absolute; top:.8rem; right:.8rem; border:1px solid #ffffff60; border-radius:20px; background:#ffffffed; color:#07573c!important; padding:.38rem .65rem; font-size:.73rem; font-weight:700; }
    .collab-card-body { padding:2.8rem 1.1rem 1rem; display:flex; flex-direction:column; flex:1; }
    .collab-card-title { font-size:1.1rem; font-weight:750; line-height:1.45; margin:0 0 .5rem; overflow-wrap:anywhere; }
    .collab-card-description { color:var(--integral-muted,#64796c); font-size:.85rem; line-height:1.6; margin:0 0 1.1rem; min-height:3em; display:-webkit-box; -webkit-line-clamp:3; -webkit-box-orient:vertical; overflow:hidden; overflow-wrap:anywhere; }
    .collab-card-metrics { margin-top:auto; border:1px solid var(--collab-border); border-radius:10px; background:var(--integral-raised,#f4f8f5); padding:.6rem .75rem; }
    .collab-card-metric { display:flex; align-items:center; gap:.6rem; }
    .collab-card-metric i { font-size:1.25rem; color:var(--collab-green); }
    .collab-card-metric strong { color:var(--integral-text,#263b31); font-size:1.15rem; font-weight:750; }
    .collab-card-metric small { color:var(--integral-muted,#64796c); font-size:.82rem; }
    .collab-card-footer { display:flex; align-items:center; justify-content:space-between; gap:.5rem; padding:.9rem 1.1rem; border-top:1px solid var(--collab-border); margin-top:.15rem; color:var(--collab-green)!important; font-size:.85rem; font-weight:700; }
    .collab-card-footer i { font-size:1.35rem; transition:transform .2s; }
    .collab-card:hover .collab-card-footer i { transform:translateX(4px); }
    [data-integral-theme="dark"] .collaboration-page :is(.collab-card-footer,.collab-card-metric i) { color:#91dfae!important; }
    @media(max-width:575px) { .collaboration-hero { padding:1.15rem; gap:1rem; } .collaboration-hero-brand img { width:53px; height:53px; } .collaboration-hero-count { width:100%; padding:.6rem .8rem; display:flex; gap:.6rem; align-items:center; } .collaboration-hero-count strong { font-size:1.3rem; } .collab-card-description { min-height:0; } }
    @media(prefers-reduced-motion:reduce) { .collab-card,.collab-card-footer i { transition:none; } }
</style>
@endpush

@section('content')
<div class="container-xxl container-p-y collaboration-page">
    <header class="collaboration-hero mb-4">
        <div class="collaboration-hero-brand">
            <img src="{{ asset('assets/img/icons/'.$space.'.png') }}" alt="">
            <div><h1>{{ $title }}</h1><p>Temukan pelatihan dari mitra penyelenggara {{ $space === 'sistapraja' ? 'untuk ASN' : 'untuk masyarakat' }}.</p></div>
        </div>
        <div class="collaboration-hero-count"><strong>{{ number_format($organizers->total(),0,',','.') }}</strong><span>Mitra penyelenggara</span></div>
    </header>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <h5 class="mb-0 fw-bold">Jelajahi Penyelenggara</h5>
        <form method="get" action="{{ route('participant.'.$space.'.collaboration') }}" class="collaboration-search" role="search">
            <i class="bx bx-search" aria-hidden="true"></i><input type="search" name="q" class="form-control" placeholder="Cari penyelenggara..." aria-label="Cari penyelenggara" value="{{ $search }}" maxlength="120">
            @if($search !== '')<a href="{{ route('participant.'.$space.'.collaboration') }}" class="btn btn-sm" aria-label="Hapus pencarian"><i class="bx bx-x"></i></a>@endif
            <button type="submit" class="btn btn-success btn-sm">Cari</button>
        </form>
    </div>
    <div class="row g-3 g-xl-4">
        @forelse($organizers as $organizer)
            @php
                $stats = $statistics->get($organizer->id);
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <a href="{{ route('participant.'.$space.'.collaboration.trainings', $organizer->portal_slug) }}" class="collab-card">
                    <div class="collab-card-top">
                        <span class="collab-card-type"><i class="bx {{ $organizer->type==='internal'?'bx-building-house':'bx-network-chart' }} me-1" aria-hidden="true"></i>{{ $organizer->type==='internal'?'Internal':'Eksternal' }}</span>
                        <img class="collab-card-logo" src="{{ $organizer->logo_url }}" alt="Logo {{ $organizer->name }}" loading="lazy">
                    </div>
                    <div class="collab-card-body">
                        <h5 class="collab-card-title">{{ $organizer->name }}</h5>
                        @if(filled($organizer->description))<p class="collab-card-description">{{ $organizer->description }}</p>@endif
                        <div class="collab-card-metrics">
                            <div class="collab-card-metric"><i class="bx bx-book-open" aria-hidden="true"></i><strong>{{ number_format($stats?->catalog_count ?? 0,0,',','.') }}</strong><small>Pelatihan tersedia</small></div>
                        </div>
                    </div>
                    <div class="collab-card-footer"><span>Lihat Pelatihan</span><i class="bx bx-right-arrow-alt" aria-hidden="true"></i></div>
                </a>
            </div>
        @empty
            <div class="col-12"><div class="card card-body text-center py-5"><i class="bx bx-building-house fs-1 text-success mb-2"></i><h5>{{ $search !== '' ? 'Penyelenggara tidak ditemukan' : 'Belum ada penyelenggara kolaborasi' }}</h5>@if($search !== '')<a class="btn btn-outline-success align-self-center mt-2" href="{{ route('participant.'.$space.'.collaboration') }}">Lihat semua penyelenggara</a>@endif</div></div>
        @endforelse
    </div>
    @if($organizers->hasPages())<div class="mt-4">{{ $organizers->links() }}</div>@endif
</div>
@endsection