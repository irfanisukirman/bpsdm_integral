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
</head>
<body style="background:#f4f8f5">
    <header class="bg-white border-bottom py-3">
        <div class="container d-flex align-items-center justify-content-between">
            <a href="{{ $backUrl }}" class="d-flex align-items-center gap-2 text-success fw-bold">
                <img src="{{ request('from') === 'portal' && $organizer ? ($organizer->logo_url ?? asset('assets/img/favicon/inte.png')) : asset('assets/img/favicon/inte.png') }}" width="38" height="38" alt="" style="object-fit:contain">
                {{ request('from') === 'portal' && $organizer ? $organizer->name : 'INTEGRAL' }}
            </a>
        </div>
    </header>
    <main>@yield('content')</main>
    @include('partials.integral-public-footer')
</body>
</html>
