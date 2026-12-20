<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $organizer->name }} | Portal Pelatihan</title>
    <link rel="stylesheet" href="{{ asset('assets/css/integral-fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-training.css') }}?v=20261220-registration-period">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-footer.css') }}">
    <style>
        body { font-family: Lato, sans-serif; background: #fff; }
        .portal-brand { text-decoration: none; min-width: 0; }
        .portal-logo { width: 42px; height: 42px; object-fit: contain; }
        .portal-hero {
            padding: clamp(2rem, 5vw, 3.75rem) 0 3.5rem;
            background: linear-gradient(115deg, rgba(0, 33, 19, .62), rgba(4, 54, 30, .38)), var(--portal-color);
        }
        .portal-hero-logo {
            display: block;
            width: 72px;
            height: 72px;
            object-fit: contain;
            margin: 0 auto .85rem;
            filter: drop-shadow(0 2px 8px rgba(0, 0, 0, .20));
        }
        .portal-hero h1 { font-size: clamp(1.8rem, 4.5vw, 3rem); }
        .portal-description { max-width: 45rem; color: rgba(255, 255, 255, .92); }
        .portal-search {
            position: relative;
            z-index: 1;
            max-width: 39rem;
            margin: -1.5rem auto 2.25rem;
            padding: .35rem;
        }
        .portal-search .form-control { min-width: 0; }
        .portal-search .form-control:focus { box-shadow: none; }
        .portal-search:focus-within { outline: 2px solid #198754; outline-offset: 2px; }
        .portal-card-count { background: #e7f4ec; color: #155b37; }
    </style>
</head>
<body>
<header class="bg-white border-bottom">
    <div class="container d-flex align-items-center justify-content-between gap-3 py-3">
        <a href="{{ route('organizer.portal', $organizer->portal_slug) }}" class="portal-brand d-flex align-items-center gap-3 text-dark">
            <img class="portal-logo rounded border p-1" src="{{ $organizer->logo_url }}" alt="">
            <strong class="text-break">{{ $organizer->name }}</strong>
        </a>
        <a href="{{ auth()->check() ? route('dashboard') : route('login', ['portal' => $organizer->portal_slug]) }}" class="btn btn-sm btn-success rounded-pill px-3 flex-shrink-0">{{ auth()->check() ? 'Akun Saya' : 'Masuk' }}</a>
    </div>
</header>
<main>
    <section class="portal-hero text-center text-white" style="--portal-color: {{ $organizer->brand_color }}">
        <div class="container">
            <img class="portal-hero-logo" src="{{ $organizer->logo_url }}" width="72" height="72" alt="">
            <h1 class="text-white fw-bold mb-2">Portal Pembelajaran</h1>
            <p class="fs-5 fw-semibold text-white mb-1">{{ $organizer->name }}</p>
            @if($organizer->description)<p class="portal-description mx-auto mt-2 mb-0">{{ $organizer->description }}</p>@endif
        </div>
    </section>
    <div class="container">
        <form method="GET" action="{{ route('organizer.portal', $organizer->portal_slug) }}#katalog" class="portal-search d-flex align-items-center gap-2 bg-white rounded-pill shadow">
            <input type="hidden" name="platform" value="{{ $space }}">
            <i class="bx bx-search ms-3 text-muted" aria-hidden="true"></i>
            <input type="search" name="q" class="form-control border-0 px-0" value="{{ $search }}" placeholder="Cari nama pelatihan" aria-label="Cari nama pelatihan">
            <button class="btn btn-success rounded-pill px-3">Cari</button>
        </form>
    </div>
    <section class="container pb-5" id="katalog">
        @if(session('error'))<div class="alert alert-warning" role="alert">{{ session('error') }}</div>@endif
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h2 class="h4 fw-bold mb-0">Katalog Pelatihan</h2>
            <span class="badge rounded-pill portal-card-count">{{ $publicTrainings->total() }} pelatihan tersedia</span>
        </div>
        <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Platform pembelajaran">
            @foreach(['sistapraja' => 'Sistapraja untuk ASN', 'my-talenta-jabar' => 'MyTalenta Jabar untuk Masyarakat'] as $key => $label)
                <a href="{{ route('organizer.portal', ['slug' => $organizer->portal_slug, 'platform' => $key, 'q' => $search ?: null]) }}#katalog"
                    class="btn {{ $space === $key ? 'btn-success' : 'btn-outline-success' }}" @if($space === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @include('partials.public-training-cards', ['registrationPortal' => $organizer->portal_slug])
        <a href="{{ route('landing') }}#kolaborasi" class="btn btn-outline-secondary mt-4"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kolaborasi Integral</a>
    </section>
</main>
@include('partials.integral-public-footer')
</body>
</html>
