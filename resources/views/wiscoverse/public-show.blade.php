<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $knowledge->title }} | Wiscoverse Integral</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon/inte.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-pdf">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-footer.css') }}">
    <style>
        body { background:#f4f8f5; font-family:'Lato',sans-serif; color:#29392f; }
        .wis-public-header { background:white; border-bottom:1px solid #dce7df; }
        .wis-public-header a { color:#084e35; text-decoration:none; }
        .wis-public-header strong { font-weight:800; letter-spacing:.04em; }
        .wis-public-reader-article { border:1px solid #e0e9e3; border-radius:18px; box-shadow:0 7px 25px rgba(14,80,47,.07); }
        .wis-public-reader-article h1 { font-size:clamp(1.5rem,3.8vw,2.35rem); }
    </style>
</head>
<body>
    @php
        $back = request('from') === 'library' ? route('public.wiscoverse.index', request()->only(['pengetahuan_q','pengetahuan']))
            : route('landing', request()->only(['pengetahuan_q','pengetahuan','audience'])).'#pengetahuan';
    @endphp
    <header class="wis-public-header py-3">
        <div class="container d-flex align-items-center justify-content-between gap-3">
            <a href="{{ route('landing') }}" class="d-flex align-items-center gap-2">
                <img src="{{ asset('assets/img/favicon/inte.png') }}" alt="" width="38" height="38"><strong>INTEGRAL</strong>
            </a>
            <a href="{{ $back }}" class="d-flex align-items-center gap-2 fw-semibold">
                <img src="{{ asset('assets/img/icons/wiscoverse.png') }}?v=928d067c519e" alt="" width="31" height="31" style="object-fit:contain">Wiscoverse
            </a>
        </div>
    </header>
    <main class="container wiscoverse py-4">
        <div class="wis-reader">
            <a href="{{ $back }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali ke Pengetahuan</a>
            <article class="card card-body wis-public-reader-article p-4 p-md-5 mb-4">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge bg-label-success">{{ $knowledge->category?->name ?? 'Pengetahuan' }}</span>
                    <span class="badge bg-label-secondary"><i class="bx bx-show me-1"></i>{{ number_format($knowledge->view_count,0,',','.') }} dibaca</span>
                </div>
                <h1 class="fw-bold mb-3">{{ $knowledge->title }}</h1>
                <p class="text-muted mb-4">{{ $knowledge->authors->pluck('name')->join(', ') ?: $knowledge->creator?->name }} · {{ $knowledge->knowledge_date->format('d/m/Y') }}@if($knowledge->creator?->instansi) · {{ $knowledge->creator->instansi }}@endif</p>
                @include('wiscoverse.knowledge-content',[
                    'contents'=>$knowledge->contents,
                    'fromHome'=>true,
                    'previewRoute'=>'public.wiscoverse.preview',
                    'downloadRoute'=>'public.wiscoverse.download',
                ])
            </article>
        </div>
    </main>
    @include('partials.integral-public-footer')
</body>
</html>