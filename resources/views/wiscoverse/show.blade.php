@extends('layouts.master')
@section('title',$knowledge->title)
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @if($fromHome)
        <a href="{{ route('wiscoverse.index', ['q'=>request('q') ?: null, 'page'=>request('page',1)]) }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali ke Beranda</a>
    @else
        @include('wiscoverse.hero')
        @include('wiscoverse.nav')
        <a href="{{ route('wiscoverse.index',['tab'=>$knowledge->canEdit(auth()->user())?'mine':'repository']) }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
    @endif
    @php $contents=$knowledge->contents; $user=auth()->user(); @endphp
    <div class="row g-3">
        <div class="col-lg-8"><article class="card card-body p-4">
            <div class="d-flex flex-wrap gap-2 mb-3"><span class="badge bg-label-success">{{ $knowledge->category?->name ?? 'Pengetahuan' }}</span><span class="badge bg-label-{{ $knowledge->status==='published'?'success':'warning' }}">{{ \App\Models\WiscoverseKnowledge::STATUSES[$knowledge->status] }}</span></div>
            <h2>{{ $knowledge->title }}</h2><p class="text-muted">{{ $knowledge->authors->pluck('name')->join(', ') }} · {{ $knowledge->knowledge_date->format('d/m/Y') }}</p>
            <div class="wis-comment mb-4"><h6>Rangkuman</h6><div class="wis-text">{{ $knowledge->summary }}</div></div>
            @if(!empty($contents['text']))<h5>Tulisan</h5><div class="wis-text mb-4">{{ $contents['text'] }}</div>@endif
            @if(!empty($contents['video']))<h5>Video</h5>@if($embed = $knowledge->youtubeEmbedUrl())<div class="ratio ratio-16x9 mb-3"><iframe src="{{ $embed }}" title="Video pengetahuan" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>@endif<a class="btn btn-outline-success align-self-start mb-4" href="{{ $contents['video'] }}" target="_blank" rel="noopener noreferrer"><i class="bx bx-play-circle"></i> Buka video</a>@endif
            @if(!empty($contents['article']))<h5>Artikel</h5><a class="text-break mb-4" href="{{ $contents['article'] }}" target="_blank" rel="noopener noreferrer">{{ $contents['article'] }}</a>@endif
            @if(!empty($contents['pp_number']))<h5>Peraturan Pemerintah</h5><div class="border rounded p-3 mb-4"><strong>PP Nomor {{ $contents['pp_number'] }} Tahun {{ $contents['pp_year'] }}</strong><p>{{ $contents['pp_subject'] }}</p>@if(!empty($contents['pp_reference']))<div>Referensi: {{ $contents['pp_reference'] }}</div>@endif @if(!empty($contents['pp_derivative']))<div>Turunan: {{ $contents['pp_derivative'] }}</div>@endif</div>@endif
            @foreach($contents['materials'] ?? [] as $material)<div class="border rounded p-3 mb-3"><h6>{{ $material['title'] }}</h6><small class="text-muted">{{ $material['training'] }}</small><div class="wis-text">{{ $material['text'] }}</div>@if(!empty($material['url']) && in_array(parse_url($material['url'], PHP_URL_SCHEME),['http','https']))<a href="{{ $material['url'] }}" target="_blank" rel="noopener noreferrer">Buka materi</a>@endif</div>@endforeach
            @if(!empty($contents['files']))<h5>Dokumen dan lampiran</h5>@foreach($contents['files'] as $index=>$file) @if(in_array(strtolower(pathinfo($file['path'],PATHINFO_EXTENSION)),['jpg','jpeg','png','webp']))<img src="{{ route('wiscoverse.preview',[$knowledge,$index]) }}" class="wis-feed-img mb-2" alt="{{ $file['name'] }}" loading="lazy">@elseif(in_array(strtolower(pathinfo($file['path'],PATHINFO_EXTENSION)),['mp4','webm']))<video controls preload="metadata" class="w-100 rounded mb-2" src="{{ route('wiscoverse.preview',[$knowledge,$index]) }}"></video>@elseif($fromHome && strtolower(pathinfo($file['path'],PATHINFO_EXTENSION))==='pdf')<details class="wis-content mb-3"><summary><i class="bx bxs-file-pdf me-1"></i>Baca PDF · {{ $file['name'] }}</summary><iframe class="wis-pdf-reader" src="{{ route('wiscoverse.preview',[$knowledge,$index]) }}" title="Baca {{ $file['name'] }}" loading="lazy"></iframe></details>@endif <a class="wis-file mb-2" href="{{ route('wiscoverse.download',[$knowledge,$index]) }}"><i class="bx bx-file fs-3"></i><div class="flex-grow-1 text-break">{{ $file['name'] }}<small class="d-block text-muted">{{ ['documents'=>'Dokumen','video_file'=>'Video','innovation'=>'File Inovasi','innovation_proof'=>'Bukti Inovasi','material'=>'Materi Pelatihan'][$file['kind']] ?? 'Lampiran' }}</small></div><i class="bx bx-download fs-4"></i></a>@endforeach @endif
        </article></div>
        <aside class="col-lg-4">
            <div class="card card-body mb-3"><h5>Informasi Pengetahuan</h5><small class="text-muted">Visibilitas</small><p>{{ \App\Models\WiscoverseKnowledge::VISIBILITIES[$knowledge->visibility] }}</p><small class="text-muted">Instansi</small><p>{{ $knowledge->creator?->instansi ?? 'Belum tercatat' }}</p><small class="text-muted">Kata kunci</small><p>{{ $knowledge->keywords ?: '—' }}</p>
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
        </aside>
    </div>
</div>
@endsection
