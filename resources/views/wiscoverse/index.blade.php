@extends('layouts.master')
@section('title','Wiscoverse')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @include('wiscoverse.hero')
    @include('wiscoverse.nav')
    @if($tab === 'settings')
        <div class="card"><div class="card-body">
            <h5>Kategori Pengetahuan</h5>
            <p class="text-muted">Tetapkan Admin KMS melalui Kelola User → Kelola Peran. Admin KMS meninjau pengetahuan dari instansinya.</p>
            <a href="{{ route('users.index') }}" class="btn btn-outline-success mb-3">Kelola Peran User</a>
            <form action="{{ route('wiscoverse.category.store') }}" method="post" class="d-flex gap-2 mb-4">@csrf
                <input name="name" class="form-control" placeholder="Nama kategori baru" required><button class="btn btn-success">Tambah</button>
            </form>
            @foreach($categories as $category)
                <div class="d-flex gap-2 mb-2">
                    <form action="{{ route('wiscoverse.category.update',$category) }}" method="post" class="d-flex gap-2 flex-grow-1">@csrf @method('patch')
                        <input name="name" class="form-control" value="{{ $category->name }}" required><button class="btn btn-outline-success">Simpan</button>
                    </form>
                    <form action="{{ route('wiscoverse.category.destroy',$category) }}" method="post" onsubmit="return confirm('Hapus kategori ini?')">@csrf @method('delete')<button class="btn btn-outline-danger"><i class="bx bx-trash"></i></button></form>
                </div>
            @endforeach
        </div></div>
    @else
        @if($tab !== 'feed')
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h5 class="mb-0">{{ ['home'=>'Jelajahi Pengetahuan','repository'=>'Repository Pengetahuan','mine'=>'Pengetahuan Saya','review'=>'Persetujuan Pengetahuan','saved'=>'Koleksi Tersimpan','manage'=>'Kelola Pengetahuan'][$tab] }}</h5>
                <a class="btn btn-success" href="{{ route('wiscoverse.create') }}"><i class="bx bx-plus me-1"></i>Buat Pengetahuan</a>
            </div>
            <form class="wis-search card card-body mb-3" method="get">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="row g-2"><div class="col-md-5"><input name="q" value="{{ $search }}" class="form-control" placeholder="Cari judul, rangkuman, kata kunci..."></div>
                <div class="col-md-3"><select name="category" class="form-select"><option value="">Semua kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>@endforeach</select></div>
                <div class="col-md-2"><select name="sort" class="form-select"><option value="latest">Terbaru</option><option value="popular" @selected(request('sort')==='popular')>Populer</option></select></div>
                <div class="col-md-2"><button class="btn btn-success w-100"><i class="bx bx-search"></i> Cari</button></div>
                <div class="col-md-5"><input name="institution" class="form-control" value="{{ request('institution') }}" placeholder="Filter perangkat daerah / instansi"></div>
                @if($tab==='manage')<div class="col-md-3"><select name="status" class="form-select"><option value="">Semua status</option>@foreach(\App\Models\WiscoverseKnowledge::STATUSES as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select></div>@endif
                </div>
            </form>
            <div class="row g-3 mb-3">
                @forelse($entries as $entry)
                    <div class="col-md-6 col-xl-4"><a class="card wis-entry h-100 text-decoration-none" href="{{ route('wiscoverse.show',$entry) }}">
                        <div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><span class="wis-symbol"><i class="bx bx-book-open"></i></span><span class="badge bg-label-{{ $entry->status==='published' ? 'success' : 'warning' }} align-self-start">{{ \App\Models\WiscoverseKnowledge::STATUSES[$entry->status] }}</span></div>
                        <small class="text-success fw-semibold">{{ $entry->category?->name ?? 'Pengetahuan' }}</small><h5 class="mt-2 mb-2">{{ $entry->title }}</h5><p class="text-muted wis-summary">{{ $entry->summary }}</p>
                        <div class="small text-muted"><i class="bx bx-user"></i> {{ $entry->creator?->name }} · {{ $entry->creator?->instansi }}</div></div>
                        <div class="card-footer d-flex justify-content-between small text-muted"><span><i class="bx bx-calendar"></i> {{ $entry->knowledge_date->format('d/m/Y') }}</span><span><i class="bx bx-bookmark"></i> {{ $entry->favorites_count }}</span></div>
                    </a></div>
                @empty
                    <div class="col-12"><div class="card card-body text-center py-5"><i class="bx bx-book-open fs-1 text-success mb-2"></i><p class="mb-0">Belum ada pengetahuan yang tersedia.</p></div></div>
                @endforelse
            </div>
            {{ $entries->links() }}
        @endif
        @if($posts !== null)
            <div class="d-flex align-items-center justify-content-between mb-3 mt-4"><h5 class="mb-0">{{ $tab === 'saved' ? 'Postingan Tersimpan' : 'Feed Pengetahuan' }}</h5>@if($tab !== 'feed')<a href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" class="btn btn-outline-success">Buka Feed</a>@endif</div>
            @if($tab === 'feed')
                @include('wiscoverse.feed-form')
            @endif
            @forelse($posts as $post)
                @include('wiscoverse.feed-card', ['detail' => false])
            @empty
                <div class="card card-body text-center text-muted">Belum ada postingan.</div>
            @endforelse
            {{ $posts->links() }}
        @endif
    @endif
</div>
@endsection
