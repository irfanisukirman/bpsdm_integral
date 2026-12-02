<!DOCTYPE html>
<html lang="id" class="light-style">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Integral | Technology</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon/inte.png') }}" />

    <!-- Fonts -->
    <link rel="stylesheet" href="{{ asset('assets/css/integral-fonts.css') }}?v=20261117">

    <!-- Icons -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}" />

    <!-- Core CSS -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}" />
    
    <!-- Animate.css & AOS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>

    <style>
        /* Smooth Scroll */
        html {
            scroll-behavior: smooth;
        }

        :root {
            --integral-primary: #008444;
            --integral-dark: #004d29;
            --integral-gradient: linear-gradient(135deg, #008444 0%, #006430 100%);
        }

        body {
            font-family: 'Lato', sans-serif;
            background-color: #fff;
            color: #424242;
        }

        /* Modern Glassmorphism Navbar */
        .navbar-custom {
            padding: 15px 0;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.3);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1050;
            transition: all 0.3s ease;
        }

        .navbar-custom.scrolled {
            padding: 10px 0;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        /* Hero Section */
        .hero-section {
            padding-top: 140px;
            padding-bottom: 80px;
            background: radial-gradient(circle at 10% 20%, rgba(22, 167, 92, 0.05) 0%, rgba(255, 255, 255, 1) 90.2%);
            min-height: 100vh;
            display: flex;
            align-items: center;
        }

        .hero-title {
            font-size: 3.8rem;
            font-weight: 800;
            line-height: 1.1;
            color: var(--integral-dark);
            margin-bottom: 1.5rem;
        }

        .hero-title span {
            color: var(--integral-primary);
        }

        .hero-brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 8px 14px;
            border: 1px solid rgba(22, 167, 92, .2);
            border-radius: 999px;
            background: rgba(255, 255, 255, .82);
            color: #006430;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            box-shadow: 0 8px 25px rgba(0, 100, 48, .08);
        }

        .hero-brand-mark img { width: 26px; height: 26px; object-fit: contain; }
        .hero-integral-title { font-size: clamp(3rem, 5vw, 4.6rem); letter-spacing: -.04em; margin: 18px 0 0; }
        .hero-integral-title span { background: linear-gradient(120deg, #008444, #70cd94); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .hero-system-name { font-size: clamp(1.15rem, 2vw, 1.55rem); font-weight: 700; color: #212121; letter-spacing: .02em; margin-bottom: 18px; }
        .hero-description { max-width: 720px; line-height: 1.75; font-size: 1.04rem; color: #616161; }
        .hero-illustration-wrap { position: relative; display: flex; align-items: center; justify-content: center; min-height: 460px; }
        .hero-illustration-wrap::before { content: ""; position: absolute; width: 360px; height: 360px; border-radius: 50%; background: radial-gradient(circle, rgba(22,167,92,.16) 0%, rgba(22,167,92,0) 68%); }
        .hero-illustration-wrap .hero-img { position: relative; z-index: 1; width: 104%; max-width: 640px; }
        .hero-copy-minimal { position: relative; z-index: 2; }
        .hero-copy-minimal::before { content: ""; position: absolute; left: -28px; top: 22px; width: 5px; height: 116px; border-radius: 8px; background: linear-gradient(180deg, #008444, #70cd94); }
        .hero-actions { flex-wrap: nowrap !important; align-items: center; }
        .hero-actions .btn { padding: 11px 20px; font-size: .92rem; white-space: nowrap; }
        .hero-capabilities { display: flex; flex-wrap: wrap; gap: 9px; margin: 24px 0 30px; }
        .hero-capabilities span { display: inline-flex; align-items: center; gap: 6px; padding: 8px 11px; border-radius: 10px; background: #fff; border: 1px solid #dfe9e3; color: #424242; font-size: .78rem; font-weight: 600; box-shadow: 0 5px 16px rgba(0, 80, 40, .05); }
        .hero-capabilities i { color: var(--integral-primary); font-size: 1rem; }
        .integral-showcase { position: relative; max-width: 480px; margin-left: auto; padding: 28px; border-radius: 30px; color: #fff; background: linear-gradient(145deg, #006430 0%, #008444 52%, #16a75c 100%); box-shadow: 0 30px 65px rgba(0, 100, 48, .3); overflow: hidden; }
        .integral-showcase::before,.integral-showcase::after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.09)}
        .integral-showcase::before{width:220px;height:220px;right:-80px;top:-90px}.integral-showcase::after{width:150px;height:150px;left:-65px;bottom:-75px}
        .showcase-logo { position: relative; z-index: 1; width: 86px; height: 86px; padding: 10px; object-fit: contain; border-radius: 22px; background: rgba(255,255,255,.14); backdrop-filter: blur(8px); }
        .showcase-title { position: relative; z-index: 1; font-size: 2.1rem; font-weight: 800; letter-spacing: .08em; margin: 18px 0 2px; }
        .showcase-subtitle { position: relative; z-index: 1; color: rgba(255,255,255,.72); font-size: .82rem; }
        .showcase-grid { position: relative; z-index: 1; display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 26px; }
        .showcase-item { min-height: 92px; padding: 14px; border: 1px solid rgba(255,255,255,.14); border-radius: 15px; background: rgba(255,255,255,.1); backdrop-filter: blur(7px); }
        .showcase-item i { font-size: 23px; color: #fff; }.showcase-item strong,.showcase-item small{display:block}.showcase-item strong{margin-top:8px;font-size:.82rem}.showcase-item small{color:rgba(255,255,255,.62);font-size:.68rem;margin-top:3px}

        /* Floating Animation untuk Ilustrator Baru */
        .hero-img {
            max-width: 100%;
            height: auto;
            animation: floating 3.5s ease-in-out infinite;
            filter: drop-shadow(0 20px 30px rgba(22, 167, 92, 0.2));
        }

        @keyframes floating {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-25px); }
            100% { transform: translateY(0px); }
        }

        /* Feature Cards */
        .feature-card {
            border: 1px solid #f0f2f4;
            padding: 40px;
            border-radius: 20px;
            background: #fff;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            height: 100%;
        }

        .feature-card:hover {
            transform: translateY(-15px);
            box-shadow: 0 20px 40px rgba(22, 167, 92, 0.12);
            border-color: var(--integral-primary);
        }

        .icon-box {
            width: 70px;
            height: 70px;
            background: var(--integral-gradient);
            color: #fff;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 35px;
            margin-bottom: 25px;
            box-shadow: 0 10px 20px rgba(22, 167, 92, 0.3);
        }

        /* Custom Button */
        .btn-integral {
            padding: 12px 35px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        .navbar-custom .btn-integral {
            padding: 10px 16px;
            display: inline-flex;
            align-items: center;
        }

        .btn-primary-gradient {
            background: var(--integral-gradient);
            color: #fff;
            border: none;
            box-shadow: 0 4px 15px rgba(22, 167, 92, 0.4);
        }

        .btn-primary-gradient:hover {
            transform: scale(1.05);
            box-shadow: 0 8px 25px rgba(22, 167, 92, 0.5);
            color: #fff;
        }

        /* Section Title */
        .section-tag {
            font-weight: 700;
            color: var(--integral-primary);
            text-transform: uppercase;
            letter-spacing: 2px;
            font-size: 0.85rem;
            margin-bottom: 10px;
            display: block;
        }

        .footer {
            background-color: var(--integral-dark);
            padding: 80px 0 30px;
            color: #fff;
        }

        /* Mobile Adjustments */
        @media (max-width: 768px) {
            .hero-title { font-size: 2.5rem; text-align: center; }
            .hero-subtitle { text-align: center; }
            .hero-btns { justify-content: center; }
            .hero-copy { text-align: center; }
            .hero-brand-mark { margin-inline: auto; }
            .hero-description { margin-inline: auto; }
            .hero-capabilities { justify-content: center; }
            .integral-showcase { margin-inline: auto; }
            .hero-copy-minimal::before { display: none; }
            .hero-illustration-wrap { min-height: 360px; margin-top: 20px; }
            .hero-illustration-wrap .hero-img { width: 94%; }
            .hero-actions { justify-content: center; gap: 8px !important; }
            .hero-actions .btn { padding: 10px 12px; font-size: .78rem; }
        }
        /* Animasi Titik Merah Live */
        .live-pulse-red {
            width: 12px;
            height: 12px;
            background: #ff3e1d;
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 0 rgba(255, 62, 29, 0.4);
            animation: pulse-red 1.5s infinite;
            vertical-align: middle;
        }

        @keyframes pulse-red {
            0% { box-shadow: 0 0 0 0 rgba(255, 62, 29, 0.7); }
            70% { box-shadow: 0 0 0 10px rgba(255, 62, 29, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 62, 29, 0); }
        }

        .bg-label-white {
            background-color: rgba(255,255,255,0.2) !important;
            color: #fff !important;
        }

        .icon-box-white {
            width: 60px;
            height: 60px;
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(5px);
            color: #fff;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        /* Styling Dasar Link */
    .navbar-nav .nav-link {
        position: relative;
        color: #fff !important;
        transition: all 0.3s ease;
        white-space: nowrap;
    }

    /* Efek Hover Warna Teks */
    .navbar-nav .nav-link:hover {
        color: #fff !important;
        transform: translateY(-2px); /* Sedikit mengangkat teks */
    }

    /* Menciptakan Garis Bawah yang Animatif */
    .navbar-nav .nav-link::after {
        content: '';
        position: absolute;
        width: 0;
        height: 2px;
        bottom: 5px;
        left: 50%;
        background-color: var(--integral-primary);
        transition: all 0.3s ease;
        transform: translateX(-50%);
        border-radius: 2px;
    }

    /* Garis memanjang saat di-hover */
    .navbar-nav .nav-link:hover::after {
        width: 60%;
    }

    /* Interaksi Tombol Utama (Button) */
    .btn-integral-primary {
        transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        white-space: nowrap;
    }

    .btn-integral-primary:hover {
        transform: scale(1.05) translateY(-3px);
        box-shadow: 0 10px 20px rgba(22, 167, 92, 0.4) !important;
    }
    .active-link {
        color: var(--integral-primary) !important;
    }
    .active-link::after {
        width: 60% !important;
    }
    

        /* Integrasi Aplikasi */
        .integration-section {
            position: relative;
            overflow: hidden;
            background: linear-gradient(180deg, #f0f8f2 0%, #ffffff 100%);
        }
        .integration-section::before,
        .integration-section::after {
            content: '';
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
        }
        .integration-section::before {
            width: 360px;
            height: 360px;
            left: -190px;
            top: 80px;
            background: rgba(22, 167, 92, .07);
        }
        .integration-section::after {
            width: 280px;
            height: 280px;
            right: -150px;
            bottom: 20px;
            background: rgba(3, 195, 236, .07);
        }
        .integration-group-label {
            display: flex;
            align-items: center;
            gap: .75rem;
            margin-bottom: 1.25rem;
            color: #424242;
            font-size: .76rem;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
        }
        .integration-group-label::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, #c3e9d0, transparent);
        }
        .integration-card {
            --app-color: #008444;
            position: relative;
            display: flex;
            flex-direction: column;
            min-height: 100%;
            padding: 1.5rem;
            overflow: hidden;
            border: 1px solid #dfe9e3;
            border-radius: 1.1rem;
            background: rgba(255, 255, 255, .95);
            box-shadow: 0 .35rem 1.2rem rgba(67, 89, 113, .07);
            transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease;
        }
        .integration-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--app-color);
        }
        .integration-card::after {
            content: '';
            position: absolute;
            width: 120px;
            height: 120px;
            top: -70px;
            right: -65px;
            border-radius: 50%;
            background: var(--app-color);
            opacity: .08;
        }
        .integration-card:hover {
            transform: translateY(-7px);
            border-color: color-mix(in srgb, var(--app-color) 38%, #dfe9e3);
            box-shadow: 0 1rem 2.2rem rgba(67, 89, 113, .15);
        }
        .integration-card__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.15rem;
        }
        .integration-card__logo {
            display: grid;
            place-items: center;
            flex: 0 0 62px;
            width: 62px;
            height: 62px;
            border-radius: 17px;
            background: color-mix(in srgb, var(--app-color) 11%, white);
            color: var(--app-color);
            font-size: 1.85rem;
        }
        .integration-card__logo img {
            width: 46px;
            height: 46px;
            object-fit: contain;
        }
        .integration-card__status {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            padding: .3rem .55rem;
            border-radius: 50rem;
            background: #eaf8f0;
            color: #218657;
            font-size: .67rem;
            font-weight: 700;
        }
        .integration-card__status::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #28a66a;
            box-shadow: 0 0 0 3px rgba(40, 166, 106, .13);
        }
        .integration-card h3 {
            margin-bottom: .6rem;
            color: #004d29;
            font-size: 1.08rem;
            font-weight: 700;
        }
        .integration-card p {
            flex: 1;
            margin-bottom: 1.25rem;
            color: #616161;
            font-size: .84rem;
            line-height: 1.6;
        }
        .integration-card__link {
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            width: 100%;
            padding: .7rem .85rem;
            border-radius: .7rem;
            background: color-mix(in srgb, var(--app-color) 9%, white);
            color: var(--app-color);
            font-size: .8rem;
            font-weight: 700;
            text-decoration: none;
            transition: .2s ease;
        }
        .integration-card__link:hover {
            background: var(--app-color);
            color: #fff;
        }
        .integration-card__link i { font-size: 1.1rem; transition: transform .2s ease; }
        .integration-card__link:hover i { transform: translateX(4px); }
        .integration-card.is-compact { padding: 1.25rem; }
        .integration-card.is-compact .integration-card__logo { width: 54px; height: 54px; flex-basis: 54px; font-size: 1.6rem; }
        @media (max-width: 767.98px) {
            .integration-card { padding: 1.25rem; }
            .integration-card__head { margin-bottom: .9rem; }
        }    </style>
    <link rel="stylesheet" href="{{ asset('assets/css/integral-welcome.css') }}?v=20261118-green-actions">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-motion.css') }}?v=20261118-page-logo">
    <link rel="stylesheet" href="{{ asset('assets/css/integral-page-loader.css') }}?v=20261118-logo-spin-large">
    @guest
        @include('complaints.widget-assets')
    @endguest
</head>
<body>
    @guest
        @include('complaints.widget')
    @endguest
    @include('layouts.partials.page-loader')

    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-xl navbar-custom" id="mainNavbar">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="#top">
                <img src="{{ asset('assets/img/favicon/inte.png') }}" alt="Logo" width="38" class="me-2">
                <span class="fw-bold text-dark h4 mb-0" style="letter-spacing: 1px;">INTEGRAL</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Buka menu navigasi">
                <i class="bx bx-menu fs-3" aria-hidden="true"></i>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav mx-auto">
                    <li class="nav-item">
                        <a class="nav-link fw-semibold px-3" href="#top">Beranda</a>
                    </li>
                    <li class="nav-item"><a class="nav-link fw-semibold px-3" href="#integrasi-aplikasi">Aplikasi Utama</a></li>

                    <li class="nav-item">
                        <a class="nav-link fw-semibold px-3" href="#features">Fitur</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-semibold px-3" href="#stats">Statistik</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-semibold px-3" href="#jadwal-hari-ini">Jadwal Hari Ini</a>
                    </li>
                    <li class="nav-item"><a class="nav-link fw-semibold px-3" href="#kalender-kegiatan">Kalender</a></li>
                    <li class="nav-item"><a class="nav-link fw-semibold px-3" href="#aset-publik">Aset</a></li>
                    <li class="nav-item"><a class="nav-link fw-semibold px-3" href="{{ route('public.asset-rentals.index') }}">Reservasi Fasilitas</a></li>
                    @if(!auth()->check() || !in_array(auth()->user()->role, ['superadmin', 'admin_bidang'], true))
                        <li class="nav-item"><a class="nav-link fw-semibold px-3" href="javascript:void(0)" onclick="if(window.HotlineWidget)window.HotlineWidget.open()" title="Layanan Hotline"><i class="bx bx-support me-1"></i>Buat Aduan</a></li>
                    @endif
                </ul>
                
                <div class="ms-auto">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn btn-integral btn-primary-gradient shadow-sm">
                            <i class="bx bx-home-circle me-1"></i> Masuk Dashboard
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-integral btn-primary-gradient shadow-sm">
                            <i class="bx bx-log-in-circle me-1"></i> Masuk Sistem
                        </a>
                    @endauth
                </div>
            </div>
        </div>
    </nav>

    <header class="welcome-intro" id="top">
        <img class="welcome-gedung-sate" src="{{ asset('assets/img/illustrations/gedung-sate.png') }}" alt="" aria-hidden="true" fetchpriority="high" decoding="async">
        <div class="container">
            <nav class="welcome-breadcrumb" aria-label="Lokasi halaman"><a href="{{ route('landing') }}">Beranda</a><i class="bx bx-chevron-right" aria-hidden="true"></i><span aria-current="page">Integral</span></nav>
            <h2>Aplikasi Integral</h2>
            <p>Platform pengelolaan pelatihan terintegrasi BPSDM Provinsi Jawa Barat. Hubungkan persiapan, pelaksanaan, evaluasi, dan pelaporan dalam satu layanan.</p>
        </div>
    </header>

    <!-- Main panel overlaps the introduction, following the supplied reference. -->
    <section class="hero-section welcome-feature-panel" aria-label="Pengelolaan pelatihan terpadu">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-lg-6 hero-copy hero-copy-minimal animate__animated animate__fadeInLeft">
                    <h1 class="hero-title hero-integral-title">Satu Platform untuk<br><span>Beragam Kebutuhan</span><br>Pengelolaan Pelatihan</h1>
                    <div class="hero-system-name">Integrated Training Management System</div>
                    <p class="hero-description mb-0">Satu platform untuk mengelola pelatihan, peserta, presensi, evaluasi, dokumen, sertifikat, monitoring, dan pelaporan secara terpadu.</p>
                    <div class="d-flex gap-3 hero-btns hero-actions mt-4">
                        <a href="{{ route('login') }}" class="btn btn-integral btn-primary-gradient btn-lg shadow"><i class="bx bx-log-in-circle me-1"></i> Masuk Integral</a>
                        <a href="#features" class="btn btn-outline-secondary btn-lg btn-integral">Jelajahi Ekosistem <i class="bx bx-down-arrow-alt ms-1"></i></a>
                    </div>
                </div>
                <div class="col-lg-6 animate__animated animate__fadeInRight">
                    <div class="hero-illustration-wrap">
                        <img src="{{ asset('assets/img/illustrations/integrated.png') }}" alt="Integrated Training Management System" class="hero-img img-fluid">
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- INTEGRASI APLIKASI --}}
    <section id="integrasi-aplikasi" class="integration-section py-5">
        @php
            $mainApplications = [
                ['name' => 'Jabar Corpu Talent', 'description' => 'Platform pembelajaran digital dan ruang berbagi pengetahuan bagi ASN Jawa Barat.', 'url' => 'https://jabarcorputalent.jabarprov.go.id', 'color' => '#f4b740', 'icon' => 'bx-book-reader', 'logo' => 'https://integral-bpsdm.jabarprov.go.id/images/logo-jct.png'],
                ['name' => 'Jabar Talent Connect', 'description' => 'Platform penyusunan kebutuhan dan kurikulum pengembangan kompetensi ASN.', 'url' => 'https://integral-bpsdm.jabarprov.go.id/jtc', 'color' => '#16a75c', 'icon' => 'bx-network-chart', 'logo' => 'https://integral-bpsdm.jabarprov.go.id/images/logo-talent.png'],
                ['name' => 'Ajuan Rekomendasi', 'description' => 'Layanan pengajuan surat rekomendasi untuk kegiatan pendalaman tugas Anggota DPRD.', 'url' => 'https://integral-bpsdm.jabarprov.go.id/aksi', 'color' => '#ff5b5c', 'icon' => 'bx-file-find', 'logo' => 'https://integral-bpsdm.jabarprov.go.id/images/logo-aksi.png'],
            ];
        @endphp
        <div class="container py-5 position-relative" style="z-index:1">
            <div class="text-center mb-5">
                <span class="section-tag">Layanan Digital BPSDM Jawa Barat</span>
                <h2 class="fw-bold text-dark h1">Aplikasi Utama BPSDM Jabar</h2>
                <p class="text-muted mx-auto" style="max-width:680px">Akses aplikasi utama BPSDM Provinsi Jawa Barat untuk mendukung pengembangan kompetensi dan layanan kediklatan.</p>
            </div>

            <div class="integration-group-label"><i class="bx bx-category"></i>Daftar Aplikasi Utama</div>
            <div class="row g-4 justify-content-center">
                @foreach($mainApplications as $application)
                    <div class="col-md-6 col-lg-4">
                        <article class="integration-card" style="--app-color:{{ $application['color'] }}">
                            <div class="integration-card__head">
                                <div class="integration-card__logo">
                                    @if(isset($application['logo']))<img src="{{ $application['logo'] }}" alt="Logo {{ $application['name'] }}">@else<i class="bx {{ $application['icon'] }}"></i>@endif
                                </div>
                            </div>
                            <h3>{{ $application['name'] }}</h3>
                            <p>{{ $application['description'] }}</p>
                            <a href="{{ $application['url'] }}" target="_blank" rel="noopener noreferrer" class="integration-card__link"><span>Buka Aplikasi</span><i class="bx bx-right-arrow-alt"></i></a>
                        </article>
                    </div>
                @endforeach
            </div>

        </div>
    </section>

    <!-- FEATURES SECTION -->
    <section id="features" class="py-5 bg-white">
        <div class="container py-5">
            <div class="text-center mb-5">
                <span class="section-tag">Kecanggihan Sistem</span>
                <h2 class="fw-extrabold text-dark h1">Ekosistem Terintegrasi</h2>
                <p class="text-muted mx-auto" style="max-width: 720px;">Satu sistem untuk mengelola pelatihan, evaluasi, dokumen, layanan internal, dan pelaporan organisasi secara terpadu.</p>
            </div>
            @include('partials.public-features')
            <div class="row g-4 mt-2 d-none" aria-hidden="true">
                <!-- Kalender -->
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="icon-box"><i class="bx bx-calendar-event"></i></div>
                        <h4 class="fw-bold text-dark">Kalender Pintar</h4>
                        <p class="text-muted">Manajemen jadwal pelatihan Standar & Blended Learning secara sistematis per bidang kerja.</p>
                    </div>
                </div>
                <!-- Monitoring -->
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="icon-box"><i class="bx bx-shield-quarter"></i></div>
                        <h4 class="fw-bold text-dark">Real-time Monitoring</h4>
                        <p class="text-muted">Pemantauan tahapan penyelenggaraan dengan sistem notifikasi tindak lanjut otomatis antar bidang.</p>
                    </div>
                </div>
                <!-- Evaluasi -->
                <div class="col-md-4">
                    <div class="feature-card">
                        <div class="icon-box"><i class="bx bx-analyse"></i></div>
                        <h4 class="fw-bold text-dark">Analitik L3 & L4</h4>
                        <p class="text-muted">Evaluasi dampak pelatihan (Kirkpatrick 360°) untuk mengukur perubahan perilaku dan hasil kerja.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="stats" class="py-5" style="background: linear-gradient(135deg, #008444 0%, #006430 100%); position: relative; overflow: hidden;">
        <!-- Dekorasi Background -->
        <div style="position: absolute; top: -50px; right: -50px; width: 200px; height: 200px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
        
        <div class="container py-5 position-relative" style="z-index: 2;">
            @include('partials.public-stats', ['stats' => $stats])
            <div class="row text-center d-none" aria-hidden="true">
                <!-- Statistik 1: Total Pelatihan -->
                <div class="col-6 col-md-3 mb-4 mb-md-0 animate__animated animate__fadeInUp">
                    <div class="p-3">
                        <div class="icon-box-white mx-auto mb-3">
                            <i class="bx bx-collection"></i>
                        </div>
                        <h2 class="text-white fw-bold counter" data-target="{{ $stats['total_training'] }}">0</h2>
                        <p class="text-white opacity-75 text-uppercase small fw-bold">Total Pelatihan</p>
                    </div>
                </div>

                <!-- Statistik 2: Total Peserta -->
                <div class="col-6 col-md-3 mb-4 mb-md-0 animate__animated animate__fadeInUp" style="animation-delay: 0.1s;">
                    <div class="p-3">
                        <div class="icon-box-white mx-auto mb-3">
                            <i class="bx bx-group"></i>
                        </div>
                        <h2 class="text-white fw-bold counter" data-target="{{ $stats['total_participants'] }}">0</h2>
                        <p class="text-white opacity-75 text-uppercase small fw-bold">Alumni Terdaftar</p>
                    </div>
                </div>

                <!-- Statistik 3: Kepuasan L1 -->
                <div class="col-6 col-md-3 mb-4 mb-md-0 animate__animated animate__fadeInUp" style="animation-delay: 0.2s;">
                    <div class="p-3">
                        <div class="icon-box-white mx-auto mb-3">
                            <i class="bx bx-smile"></i>
                        </div>
                        <h2 class="text-white fw-bold"><span class="counter" data-target="{{ $stats['satisfaction_rate'] }}">0</span><small class="fs-4">%</small></h2>
                        <p class="text-white opacity-75 text-uppercase small fw-bold">Indeks Kepuasan</p>
                    </div>
                </div>

                <!-- Statistik 4: Dampak L3/L4 -->
                <div class="col-6 col-md-3 mb-4 mb-md-0 animate__animated animate__fadeInUp" style="animation-delay: 0.3s;">
                    <div class="p-3">
                        <div class="icon-box-white mx-auto mb-3">
                            <i class="bx bx-trending-up"></i>
                        </div>
                        <h2 class="text-white fw-bold counter" data-target="{{ $stats['impact_score'] }}">0</h2>
                        <p class="text-white opacity-75 text-uppercase small fw-bold">Skor Dampak (L3/L4)</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- SEKSI JADWAL PELATIHAN HARI INI --}}
    <section id="jadwal-hari-ini" class="py-5 bg-light">
        <div class="container py-5">
            <div class="text-center mb-5 animate__animated animate__fadeIn">
                <span class="section-tag">Live Report</span>
                <h2 class="fw-bold text-dark">Jadwal Pelatihan Hari Ini</h2>
                <p class="text-muted">Pantau kegiatan yang sedang berlangsung secara real-time</p>
                <div class="badge bg-label-primary px-3 py-2">
                    <i class="bx bx-calendar me-1"></i> {{ \Carbon\Carbon::now()->translatedFormat('l, d F Y') }}
                </div>
            </div>

            <div class="row justify-content-center">
                @forelse($trainingsToday as $t)
                    <div class="col-lg-10 mb-4">
                        <div class="card border-0 shadow-sm overflow-hidden animate__animated animate__fadeInUp">
                            <div class="row g-0">
                                <!-- Sisi Kiri: Info Pelatihan -->
                                <div class="col-md-4 bg-primary p-4 text-white d-flex flex-column justify-content-center">
                                    <small class="text-uppercase opacity-75 fw-bold" style="letter-spacing: 1px;">Pelatihan</small>
                                    <h4 class="text-white fw-bold mb-2">{{ $t->nama_pelatihan }}</h4>
                                    <div class="d-flex align-items-center mb-3">
                                        <span class="badge bg-white text-primary me-2">Angkatan {{ $t->angkatan }}</span>
                                        <span class="badge bg-label-white">{{ strtoupper($t->model) }}</span>
                                    </div>
                                    <hr class="opacity-25">
                                    <div class="small">
                                        <i class="bx bx-time-five me-1"></i> {{ \Carbon\Carbon::parse($t->tgl_mulai)->format('d M') }} - {{ \Carbon\Carbon::parse($t->tgl_selesai)->format('d M Y') }}
                                    </div>
                                </div>

                                <!-- Sisi Kanan: Kegiatan Saat Ini -->
                                <div class="col-md-8 p-4 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <h6 class="text-muted mb-1 text-uppercase small fw-bold">Kegiatan Jam Berjalan:</h6>
                                            @php $current = $t->current_activity; @endphp
                                            @if($current)
                                                <h3 class="fw-bold text-dark mb-0">
                                                    <span class="live-pulse-red me-2"></span>
                                                    {{ $current->activity }}
                                                </h3>
                                                <p class="text-primary fw-bold mt-1">
                                                    <i class="bx bx-time me-1"></i> {{ substr($current->start_time, 0, 5) }} - {{ substr($current->end_time, 0, 5) }} WIB
                                                </p>
                                            @else
                                                <h4 class="text-muted italic">Istirahat / Tidak ada jadwal jam ini</h4>
                                            @endif
                                        </div>
                                        <div class="text-end">
                                            <small class="text-muted d-block">Status:</small>
                                            @php $sisa = $t->sisa_hari; @endphp
                                            <span class="badge {{ $sisa <= 1 ? 'bg-label-danger' : 'bg-label-success' }} fw-bold">
                                                {{ $sisa == 0 ? 'HARI TERAKHIR' : $sisa . ' HARI TERSISA' }}
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <div class="mt-4 pt-2 border-top">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center text-muted small">
                                                <i class="bx bx-map-pin me-1 text-danger"></i> {{ $t->lokasi }}
                                            </div>
                                            <a href="{{ route('login') }}" class="btn btn-sm btn-outline-primary rounded-pill">
                                                Absen Sekarang <i class="bx bx-right-arrow-alt ms-1"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-md-6 text-center py-5 glass-effect">
                        <i class="bx bx-calendar-x display-1 text-muted opacity-25"></i>
                        <h5 class="mt-3 text-muted">Tidak ada jadwal pelatihan yang aktif hari ini.</h5>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    <section id="kalender-kegiatan" class="py-5 bg-white">
        <div class="container py-5">
            <div class="text-center mb-5"><span class="section-tag">Agenda BPSDM</span><h2 class="fw-bold">Kalender Kegiatan</h2><p class="text-muted">Jadwal pelatihan dan agenda publik BPSDM dalam satu kalender.</p></div>
            @include('partials.public-agenda-list', ['publicSchedules' => $publicSchedules])
            <div class="row g-4 d-none" aria-hidden="true">
                @forelse($publicAgendas as $agenda)
                    <div class="col-md-6 col-lg-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body">
                        <div class="d-flex justify-content-between"><span class="badge bg-label-primary">{{ ucfirst($agenda->agenda_type) }}</span><span class="badge bg-label-info">{{ ucfirst($agenda->scope) }}</span></div>
                        <h5 class="fw-bold mt-3">{{ $agenda->name }}</h5><p class="text-muted">{{ \Illuminate\Support\Str::limit($agenda->description, 130) }}</p>
                        @foreach($agenda->schedules as $schedule)<div class="border-top pt-2 mt-2 small"><strong>{{ $schedule->title ?: $agenda->name }}</strong><br><i class="bx bx-calendar"></i> {{ $schedule->starts_at->translatedFormat('d M Y, H:i') }} – {{ $schedule->ends_at->translatedFormat('d M Y, H:i') }}<br><i class="bx bx-map"></i> {{ $agenda->scope === 'internal' ? $schedule->bookings->pluck('asset.name')->filter()->join(', ') : $schedule->external_place }}</div>@endforeach
                    </div></div></div>
                @empty
                    <div class="col-12 text-center text-muted py-5">Belum ada agenda publik mendatang.</div>
                @endforelse
            </div>
        </div>
    </section>

    <section id="aset-publik" class="py-5 bg-light">
        <div class="container py-5"><div class="text-center mb-5"><span class="section-tag">Fasilitas</span><h2 class="fw-bold">Aset & Ruangan</h2><p class="text-muted">Fasilitas yang tersedia di lingkungan BPSDM Jawa Barat.</p></div>
            <div class="row g-4" id="publicAssetGrid">@forelse($publicAssets as $assetItem)<div class="col-md-6 col-lg-4 public-asset-item {{ $loop->iteration > 6 ? 'd-none asset-extra' : '' }}"><div class="card h-100 border-0 shadow-sm overflow-hidden">
                @if($assetItem->images->isNotEmpty())<div id="publicAsset{{ $assetItem->id }}" class="carousel slide"><div class="carousel-inner">@foreach($assetItem->images as $image)<div class="carousel-item {{ $loop->first ? 'active' : '' }}"><img src="{{ asset('storage/'.$image->path) }}" class="d-block w-100" style="height:220px;object-fit:cover" alt="{{ $assetItem->name }}"></div>@endforeach</div>@if($assetItem->images->count()>1)<button class="carousel-control-prev" data-bs-target="#publicAsset{{ $assetItem->id }}" data-bs-slide="prev"><span class="carousel-control-prev-icon"></span></button><button class="carousel-control-next" data-bs-target="#publicAsset{{ $assetItem->id }}" data-bs-slide="next"><span class="carousel-control-next-icon"></span></button>@endif</div>@endif
                <div class="card-body"><span class="badge bg-label-success">{{ ucfirst($assetItem->type) }}</span><h5 class="fw-bold mt-2">{{ $assetItem->name }}</h5><p class="small text-muted"><i class="bx bx-map"></i> {{ $assetItem->location }} · <i class="bx bx-group"></i> {{ $assetItem->capacity ?: '-' }} orang</p><p class="mb-0">{{ $assetItem->facilities }}</p></div>
            </div></div>@empty<div class="col-12 text-center text-muted py-5">Belum ada aset yang dipublikasikan.</div>@endforelse</div>
            @if($publicAssets->count() > 6)
                <div class="text-center mt-5">
                    <button type="button" id="togglePublicAssets" class="btn btn-outline-primary btn-lg rounded-pill px-4" data-more-count="{{ $publicAssets->count() - 6 }}">
                        <i class="bx bx-chevron-down me-1"></i>
                        <span>Lihat {{ $publicAssets->count() - 6 }} Aset Lainnya</span>
                    </button>
                </div>
            @endif
        </div>
    </section>


    <!-- FOOTER -->
    <footer class="footer">
        <div class="container">
            <div class="row mb-5 align-items-center">
                <div class="col-md-6 text-center text-md-start mb-4 mb-md-0">
                    <div class="d-flex align-items-center justify-content-center justify-content-md-start mb-3">
                        <img src="{{ asset('assets/img/favicon/inte.png') }}" width="50" style="filter: brightness(0) invert(1);">
                        <h3 class="text-white mb-0 ms-3 fw-bold">INTEGRAL</h3>
                    </div>
                    <p class="opacity-75">Badan Pengembangan Sumber Daya Manusia (BPSDM)<br>Pemerintah Provinsi Jawa Barat</p>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <h6 class="text-white fw-bold mb-3">TEMUKAN KAMI</h6>
                    <div class="d-flex justify-content-center justify-content-md-end gap-3">
                        <a href="#" class="btn btn-icon btn-outline-white rounded-circle"><i class="bx bxl-facebook text-white"></i></a>
                        <a href="#" class="btn btn-icon btn-outline-white rounded-circle"><i class="bx bxl-instagram text-white"></i></a>
                        <a href="#" class="btn btn-icon btn-outline-white rounded-circle"><i class="bx bxl-twitter text-white"></i></a>
                    </div>
                </div>
            </div>
            <hr class="bg-light opacity-25">
            <div class="text-center pt-3">
                <p class="small opacity-50 mb-0">&copy; {{ date('Y') }} INTEGRAL TECH. All Rights Reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Core JS -->
    <script src="{{ asset('assets/vendor/libs/jquery/jquery.js') }}"></script>
    <script src="{{ asset('assets/vendor/js/bootstrap.js') }}"></script>

    @if(!auth()->check() || !in_array(auth()->user()->role, ['superadmin', 'admin_bidang'], true))
        @include('hotline.widget')
    @endif

    <script>
        // Navbar Scroll Effect
        const updateNavbarAppearance = () => {
            document.getElementById('mainNavbar').classList.toggle('scrolled', window.scrollY > 50);
        };
        window.addEventListener('scroll', updateNavbarAppearance, { passive: true });
        window.addEventListener('pageshow', updateNavbarAppearance);
        updateNavbarAppearance();

        window.addEventListener('scroll', () => {
            let sections = document.querySelectorAll('section, header');
            let navLinks = document.querySelectorAll('.navbar-nav .nav-link');
            
            sections.forEach(section => {
                let top = window.scrollY;
                let offset = section.offsetTop - 150;
                let height = section.offsetHeight;
                let id = section.getAttribute('id');

                if (top >= offset && top < offset + height) {
                    navLinks.forEach(link => {
                        link.classList.remove('active-link');
                        if (link.getAttribute('href') == '#' + id) {
                            link.classList.add('active-link');
                        }
                    });
                }
            });
        });

        const counters = document.querySelectorAll('.counter');
        const speed = 200; // Semakin besar angka, semakin lambat

        const runCounter = () => {
            counters.forEach(counter => {
                const updateCount = () => {
                    const target = +counter.getAttribute('data-target');
                    const count = +counter.innerText;
                    const inc = target / speed;

                    if (count < target) {
                        counter.innerText = Math.ceil(count + inc);
                        setTimeout(updateCount, 15);
                    } else {
                        counter.innerText = target;
                    }
                };
                updateCount();
            });
        };

        // Trigger counter saat seksi terlihat (Intersection Observer)
        const statsSection = document.querySelector('#stats');
        const observer = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting) {
                runCounter();
                observer.unobserve(statsSection);
            }
        }, { threshold: 0.5 });

        observer.observe(statsSection);

        const assetToggle = document.getElementById('togglePublicAssets');
        if (assetToggle) {
            assetToggle.addEventListener('click', function () {
                const extras = document.querySelectorAll('.public-asset-item.asset-extra');
                const isExpanded = this.classList.toggle('is-expanded');

                extras.forEach((item, index) => {
                    item.classList.toggle('d-none', !isExpanded);
                    if (isExpanded) {
                        item.classList.add('animate__animated', 'animate__fadeInUp');
                        item.style.animationDelay = `${Math.min(index * 0.05, 0.3)}s`;
                    }
                });

                this.querySelector('span').textContent = isExpanded
                    ? 'Tampilkan Lebih Sedikit'
                    : `Lihat ${this.dataset.moreCount} Aset Lainnya`;
                this.querySelector('i').className = isExpanded
                    ? 'bx bx-chevron-up me-1'
                    : 'bx bx-chevron-down me-1';

                if (!isExpanded) {
                    document.getElementById('aset-publik').scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        }
    </script>
    <script src="{{ asset('assets/js/integral-public-motion.js') }}?v=20261118-page-logo"></script>
</body>
</html>
