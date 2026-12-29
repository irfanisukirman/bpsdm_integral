@extends('layouts.master')

@php
    $title = $space === 'sistapraja' ? 'Sistapraja Kolaborasi' : 'MyTalenta Kolaborasi';
@endphp
@section('title', $title)
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/integral-collaboration-cards.css') }}">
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
    @media(max-width:575px) { .collaboration-hero { padding:1.15rem; gap:1rem; } .collaboration-hero-brand img { width:53px; height:53px; } .collaboration-hero-count { width:100%; padding:.6rem .8rem; display:flex; gap:.6rem; align-items:center; } .collaboration-hero-count strong { font-size:1.3rem; } }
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
                @include('partials.collaboration-card', [
                    'cardUrl' => route('participant.'.$space.'.collaboration.trainings', $organizer->portal_slug),
                    'trainingCount' => $stats?->catalog_count ?? 0,
                    'cardAction' => 'Lihat Pelatihan',
                ])
            </div>
        @empty
            <div class="col-12"><div class="card card-body text-center py-5"><i class="bx bx-building-house fs-1 text-success mb-2"></i><h5>{{ $search !== '' ? 'Penyelenggara tidak ditemukan' : 'Belum ada penyelenggara kolaborasi' }}</h5>@if($search !== '')<a class="btn btn-outline-success align-self-center mt-2" href="{{ route('participant.'.$space.'.collaboration') }}">Lihat semua penyelenggara</a>@endif</div></div>
        @endforelse
    </div>
    @if($organizers->hasPages())<div class="mt-4">{{ $organizers->links() }}</div>@endif
</div>
@endsection