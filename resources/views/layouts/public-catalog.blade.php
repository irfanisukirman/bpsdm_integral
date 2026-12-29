<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Integral</title>
    <link rel="icon" href="{{ asset('assets/img/favicon/inte.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-footer.css') }}">
    @stack('css')
    <style>
        body { background:#f8faf9; color:#26372e; font-family:Lato,sans-serif; }
        .public-catalog-hero { text-align:center; padding:clamp(1.5rem,4vw,3.5rem) 1rem 1.25rem; }
        .public-catalog-hero img { display:block; width:clamp(114px,17vw,190px); height:auto; aspect-ratio:1; object-fit:contain; margin:0 auto .85rem; }
        .public-catalog-hero h1 { color:#173b2c; font-size:clamp(2rem,5vw,3.25rem); line-height:1.12; margin-bottom:.45rem; }
        .public-catalog-hero p { color:#536860; margin:0; }
        .wis-library-hero h1 { font-family:Georgia,serif; font-weight:normal; }
        .wis-library .wis-public-section { background:transparent; }
        .wis-library .wis-catalog-search { width:min(100%, 650px); }
        .public-training-standalone .catalog-search { width:min(100%, 650px); }
    </style>
</head>
<body>
    <header class="bg-white border-bottom py-3">
        <div class="container-fluid px-3 px-lg-5 d-flex align-items-center justify-content-between gap-2">
            <a class="btn btn-sm btn-outline-success" href="{{ route('landing') }}#layanan-pembelajaran"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Integral</a>
            @auth
                <a class="btn btn-sm btn-success" href="{{ route('dashboard') }}"><i class="bx bx-home-alt me-1" aria-hidden="true"></i>Dashboard</a>
            @else
                <a class="btn btn-sm btn-success" href="{{ route('login') }}"><i class="bx bx-log-in me-1" aria-hidden="true"></i>Login</a>
            @endauth
        </div>
    </header>
    <main>@yield('content')</main>
    @include('partials.integral-public-footer')
</body>
</html>
