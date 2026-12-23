@extends('layouts.master')
@section('title',$knowledge->title)
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-pdf">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @if($fromHome)
        <a href="{{ request('from') === 'feed' ? route('wiscoverse.index',['tab'=>'feed']) : route('wiscoverse.index', ['q'=>request('q') ?: null, 'page'=>request('page',1)]) }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>{{ request('from') === 'feed' ? 'Kembali ke Feed' : 'Kembali ke Beranda' }}</a>
    @else
        @include('wiscoverse.nav')
        <a href="{{ route('wiscoverse.index',['tab'=>$knowledge->canEdit(auth()->user())?'mine':'repository']) }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
    @endif
    @php $contents=$knowledge->contents; $user=auth()->user(); @endphp
    <div class="row g-3">
        <div class="col-lg-8"><article class="card card-body p-4">
            <div class="d-flex flex-wrap gap-2 mb-3"><span class="badge bg-label-success">{{ $knowledge->category?->name ?? 'Pengetahuan' }}</span><span class="badge bg-label-{{ $knowledge->status==='published'?'success':'warning' }}">{{ \App\Models\WiscoverseKnowledge::STATUSES[$knowledge->status] }}</span></div>
            <h2>{{ $knowledge->title }}</h2><p class="text-muted">{{ $knowledge->authors->pluck('name')->join(', ') }} · {{ $knowledge->knowledge_date->format('d/m/Y') }}</p>
            @include('wiscoverse.knowledge-content')
        </article></div>
        <aside class="col-lg-4">
            <div class="card card-body mb-3"><h5>Informasi Pengetahuan</h5><small class="text-muted">Visibilitas</small><p>{{ \App\Models\WiscoverseKnowledge::VISIBILITIES[$knowledge->visibility] }}</p><small class="text-muted">Instansi</small><p>{{ $knowledge->creator?->instansi ?? 'Belum tercatat' }}</p><small class="text-muted">Kata kunci</small>
                <div class="d-flex flex-wrap gap-1 mb-3">
                    @forelse(\App\Models\WiscoverseKnowledge::keywordTags($knowledge->keywords) as $tag)
                        <a class="wis-keyword-chip" href="{{ route('wiscoverse.index',['q'=>$tag]) }}">{{ $tag }}</a>
                    @empty<span class="text-muted">—</span>@endforelse
                </div>
            @if($knowledge->reviewer)<small class="text-muted">Admin persetujuan</small><p>{{ $knowledge->reviewer->name }}</p>@endif
            @if($knowledge->review_note && ($knowledge->canEdit($user) || \App\Models\WiscoverseKnowledge::whereKey($knowledge->id)->reviewableBy($user)->exists()))<div class="alert alert-warning">{{ $knowledge->review_note }}</div>@endif
            @if($knowledge->status==='published')<form method="post" action="{{ route('wiscoverse.favorite',$knowledge) }}">@csrf<button class="btn btn-outline-success w-100"><i class="bx bx-bookmark"></i> {{ $knowledge->favorites()->where('users.id',$user->id)->exists()?'Hapus dari koleksi':'Simpan pengetahuan' }}</button></form>@endif
            @if(!$fromHome && $knowledge->canEdit($user))
                @unless($knowledge->status==='pending')<a href="{{ route('wiscoverse.edit',$knowledge) }}" class="btn btn-outline-success mt-2">Edit Pengetahuan</a>@endunless
                <form method="post" action="{{ route('wiscoverse.destroy',$knowledge) }}" class="mt-2" onsubmit="return confirm('Hapus pengetahuan dan lampirannya?')">@csrf @method('delete')<button class="btn btn-outline-danger w-100">Hapus Pengetahuan</button></form>
            @endif
            </div>
            @if(!$fromHome && $knowledge->canEdit($user) && in_array($knowledge->status,['draft','revision','rejected']))
                <form action="{{ route('wiscoverse.submit',$knowledge) }}" method="post" class="card card-body mb-3">@csrf<h5>Kirim untuk persetujuan</h5><label class="form-label">Pilih Admin KMS</label><select name="reviewer_id" class="form-select mb-3" required><option value="">Pilih admin</option>@foreach($reviewers as $reviewer)<option value="{{ $reviewer->id }}">{{ $reviewer->name }} — {{ $reviewer->instansi ?? 'Superadmin Integral' }}</option>@endforeach</select><button class="btn btn-success">Kirim Pengetahuan</button></form>
            @endif
            @if(!$fromHome && $knowledge->status==='pending' && \App\Models\WiscoverseKnowledge::whereKey($knowledge->id)->reviewableBy($user)->exists())
                <form method="post" action="{{ route('wiscoverse.review',$knowledge) }}" class="card card-body mb-3">@csrf<h5>Review Pengetahuan</h5><textarea name="review_note" class="form-control mb-3" rows="4" placeholder="Catatan persetujuan / revisi"></textarea><div class="d-grid gap-2"><button class="btn btn-success" name="status" value="published">Setujui & Terbitkan</button><button class="btn btn-outline-warning" name="status" value="revision">Minta Perbaikan</button><button class="btn btn-outline-danger" name="status" value="rejected">Tolak</button></div></form>
            @endif
            @if(!$fromHome && ($knowledge->canEdit($user) || \App\Models\WiscoverseKnowledge::whereKey($knowledge->id)->reviewableBy($user)->exists()))
                <div class="card card-body"><h5>Riwayat Pengetahuan</h5>@foreach($knowledge->revisions()->with('actor')->latest()->get() as $revision)<div class="border-bottom py-2"><strong>{{ $revision->action }}</strong><small class="d-block text-muted">{{ $revision->actor?->name }} · {{ $revision->created_at->format('d/m/Y H:i') }}</small><details class="small mt-1"><summary>Detail versi</summary><strong>{{ $revision->snapshot['title'] ?? '' }}</strong><div class="wis-text">{{ $revision->snapshot['summary'] ?? '' }}</div><div>Status: {{ \App\Models\WiscoverseKnowledge::STATUSES[$revision->snapshot['status'] ?? 'draft'] ?? '' }}</div></details></div>@endforeach</div>
            @endif
            @if($fromHome && $knowledge->category_id)
                <div class="card card-body mb-3 wis-related-content">
                    <h5 class="mb-3"><i class="bx bx-book-open text-success me-1" aria-hidden="true"></i>Related Content</h5>
                    @forelse($relatedContent as $related)
                        <a class="wis-related-item" href="{{ route('wiscoverse.show',[$related,'from'=>request('from','home'),'q'=>request('q') ?: null,'page'=>request('page',1)]) }}">
                            <img src="{{ $related->thumbnailUrl() }}" alt="" loading="lazy">
                            <div class="min-w-0 flex-grow-1">
                                <strong>{{ $related->title }}</strong>
                                <small class="text-muted"><i class="bx bx-show" aria-hidden="true"></i> {{ number_format($related->view_count,0,',','.') }}</small>
                            </div>
                            <i class="bx bx-chevron-right text-success" aria-hidden="true"></i>
                        </a>
                    @empty
                        <p class="text-muted small mb-0">Belum ada pengetahuan lainnya dalam kategori ini.</p>
                    @endforelse
                </div>
            @endif
        </aside>
    </div>
</div>
@endsection
