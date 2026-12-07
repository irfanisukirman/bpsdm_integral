@php
    $menuNoticeCount = fn (string $key) => (int) ($menuNotificationCounts[$key] ?? 0);
    $sidebarOrganizer = auth()->user()->role === 'penyelenggara_pelatihan' ? auth()->user()->learningOrganizer : null;
@endphp
<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme shadow-sm">
    <!-- Logo & Brand -->
    <div class="app-brand demo" style="height: 75px;">
        <a href="{{ route('dashboard') }}" class="app-brand-link">
            <span class="app-brand-logo demo">
                {{-- LOGO INTEGRAL --}}
                <img src="{{ $sidebarOrganizer?->logo_url ?? asset('assets/img/favicon/inte.png') }}"
                     alt=""
                     style="width: 32px; height: 32px; object-fit: contain; filter: drop-shadow(0px 2px 4px rgba(0, 77, 41, 0.2));">
            </span>
            <span class="app-brand-text demo menu-text fw-bolder ms-2 text-uppercase" style="letter-spacing: 1px; font-size: {{ $sidebarOrganizer ? '0.9rem' : '1.25rem' }};" title="{{ $sidebarOrganizer?->name ?? 'Integral' }}">{{ \Illuminate\Support\Str::limit($sidebarOrganizer?->name ?? 'Integral', 28) }}</span>
        </a>

        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none">
            <i class="bx bx-chevron-left bx-sm align-middle"></i>
        </a>
        <button type="button" id="desktop-sidebar-toggle" class="btn btn-icon rounded-circle d-none d-xl-inline-flex"
            aria-controls="layout-menu" aria-expanded="true" aria-label="Ringkas sidebar" title="Ringkas sidebar">
            <i class="bx bx-chevron-left" aria-hidden="true"></i>
        </button>
    </div>

    <div class="menu-inner-shadow"></div>

    <ul class="menu-inner py-3">
        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang'], true))
            <li class="menu-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"><a href="{{ route('dashboard') }}" class="menu-link"><i class="menu-icon bx bx-home-circle"></i><div class="fw-bold">Dashboard Admin</div></a></li>
        @endif
        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang', 'admin_aset'], true))
            <li class="menu-item {{ request()->routeIs('ai-assistant.*') ? 'active' : '' }}">
                <a href="{{ route('ai-assistant.index') }}" class="menu-link"><i class="menu-icon bx bx-bot"></i><div class="fw-bold">Asisten AI</div></a>
            </li>
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang'], true))
            <li class="menu-item {{ request()->routeIs('complaints.inbox') ? 'active' : '' }}">
                <a href="{{ route('complaints.inbox') }}" class="menu-link" data-complaint-heartbeat="{{ route('complaints.heartbeat') }}">
                    <i class="menu-icon bx bx-message-rounded-dots"></i><div>Kotak Masuk Pengaduan</div>
                    @php $waitingComplaints = $navbarNotifications->firstWhere('id', 'complaint-waiting')['waiting'] ?? 0; @endphp
                    <span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" data-complaint-menu-count
                        title="Tiket menunggu ditangani" @unless($waitingComplaints) hidden @endunless>{{ $waitingComplaints > 99 ? '99+' : $waitingComplaints }}</span>
                </a>
            </li>
        @endif

        <li class="menu-header small text-uppercase"><span class="menu-header-text">Menu Utama</span></li>

        @if(Auth::user()->role === 'resepsionis')
            <li class="menu-item {{ request()->routeIs('guest-book.*') ? 'active' : '' }}"><a href="{{route('guest-book.index')}}" class="menu-link"><i class="menu-icon bx bx-book-reader"></i><div>Buku Tamu</div></a></li>
        @endif        @if(Auth::user()->role === 'pengelola_magang')
            <li class="menu-item {{ request()->routeIs('internships.*') ? 'active' : '' }}">
                <a href="{{ route('internships.index') }}" class="menu-link"><i class="menu-icon bx bx-briefcase-alt-2"></i><div>Presensi Magang/PKL</div></a>
            </li>
        @endif        @if(Auth::user()->role === 'penandatangan')
            <li class="menu-item {{ request()->routeIs('electronic-signatures.*') ? 'active' : '' }}">
                <a href="{{ route('electronic-signatures.index') }}" class="menu-link"><i class="menu-icon bx bx-pen"></i><div>Tanda Tangan Elektronik</div>@if($menuNoticeCount('electronic_signatures'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge">{{$menuNoticeCount('electronic_signatures')}}</span>@endif</a>
            </li>
        @endif

        @if(Auth::user()->canAccessDailyReports())
            <li class="menu-item {{ request()->routeIs('daily-reports.*') ? 'active' : '' }}"><a href="{{route('daily-reports.index')}}" class="menu-link"><i class="menu-icon bx bx-notepad"></i><div class="fw-bold">Laporan Harian</div></a></li>
        @endif
        @if(Auth::user()->role === 'kasubag_pppk_pw')
            <li class="menu-item {{ request()->routeIs('daily-report-management.reports') ? 'active' : '' }}"><a href="{{route('daily-report-management.reports')}}" class="menu-link"><i class="menu-icon bx bx-bar-chart-square"></i><div class="fw-bold">Monitoring Laporan</div></a></li>
        @endif

        @if(Auth::user()->role === 'admin_aset')
            <li class="menu-item {{ request()->routeIs('assets.dashboard') ? 'active' : '' }}"><a href="{{ route('assets.dashboard') }}" class="menu-link"><i class="menu-icon bx bx-grid-alt"></i><div>Dashboard Aset</div></a></li>
        @elseif(in_array(Auth::user()->role, ['superadmin', 'admin_bidang']))
            {{-- Dashboard Admin sudah ditampilkan paling atas. --}}
        @elseif(Auth::user()->role === 'resepsionis')
            {{-- Menu Buku Tamu sudah ditampilkan di atas. --}}
        @elseif(Auth::user()->role === 'pengelola_magang')
            {{-- Menu pengelola magang sudah ditampilkan di atas. --}}
        @elseif(Auth::user()->role === 'pengelola_keuangan')
            {{-- Menu keuangan ditampilkan pada kategori tersendiri. --}}
        @elseif(Auth::user()->role === 'manajemen_mutu')
            {{-- Menu Manajemen Mutu ditampilkan pada kategori tersendiri. --}}
        @elseif(Auth::user()->role === 'tim_monitoring')
            {{-- Dashboard Tim Monitoring ada di bagian Monitoring. --}}
        @elseif(Auth::user()->role === 'kasubag_pppk_pw')
            {{-- Menu monitoring laporan sudah ditampilkan di atas. --}}
        @elseif(Auth::user()->role === 'intern')
            <li class="menu-item {{ request()->routeIs('internships.dashboard') ? 'active' : '' }}"><a href="{{ route('internships.dashboard') }}" class="menu-link"><i class="menu-icon bx bx-briefcase-alt-2"></i><div>Dashboard Magang</div></a></li>
        @elseif(Auth::user()->role === 'participant')
            <li class="menu-item {{ request()->routeIs('participant.dashboard') ? 'active' : '' }}"><a href="{{ route('participant.dashboard') }}" class="menu-link"><i class="menu-icon bx bx-home-alt"></i><div>Dashboard Saya</div></a></li>
        @elseif(Auth::user()->role === 'pengajar')
            <li class="menu-item {{ request()->routeIs('pengajar.index') || request()->routeIs('pengajar.manage') ? 'active' : '' }}">
                <a href="{{ route('pengajar.index') }}" class="menu-link"><i class="menu-icon bx bx-home-alt"></i><div>Dashboard Narasumber</div></a>
            </li>
            <li class="menu-item {{ request()->routeIs('pengajar.assessments.*') ? 'active' : '' }}">
                <a href="{{ route('pengajar.assessments.index') }}" class="menu-link"><i class="menu-icon bx bx-edit"></i><div>Penilaian</div></a>
            </li>
            <li class="menu-item {{ request()->routeIs('pengajar.pkp.*') ? 'active' : '' }}">
                <a href="{{ route('pengajar.pkp.index') }}" class="menu-link"><i class="menu-icon bx bx-clipboard"></i><div>Penilaian Coach PKP</div></a>
            </li>
            <li class="menu-item {{ request()->routeIs('pengajar.biodata') ? 'active' : '' }}">
                <a href="{{ route('pengajar.biodata') }}" class="menu-link"><i class="menu-icon bx bx-id-card"></i><div>Biodata Narasumber</div></a>
            </li>
        @elseif(Auth::user()->role === 'mitra')
            <li class="menu-item {{ request()->routeIs('mitra.dashboard') ? 'active' : '' }}"><a href="{{ route('mitra.dashboard') }}" class="menu-link"><i class="menu-icon bx bx-user-plus"></i><div class="fw-bold">Pengajuan Mitra</div></a></li>
        @elseif(Auth::user()->role === 'penyelenggara_pelatihan')
            <li class="menu-header small text-uppercase"><span class="menu-header-text text-wrap">{{ Auth::user()->learningOrganizer?->name ?? 'Penyelenggara Pelatihan' }}</span></li>
            <li class="menu-item {{ request()->routeIs('organizer.dashboard') ? 'active' : '' }}">
                <a href="{{ route('organizer.dashboard') }}" class="menu-link"><i class="menu-icon bx bx-bar-chart-alt-2" aria-hidden="true"></i><div>Dashboard Kolaborasi</div></a>
            </li>
            @foreach(\App\Models\Training::PROGRAM_SPACES as $space => $label)
                <li class="menu-item {{ request()->routeIs($space.'.index', $space.'.kelas.*') || ($programSpace ?? null) === $space ? 'active' : '' }}">
                    <a href="{{ route($space.'.index') }}" class="menu-link">
                        <img class="menu-icon flex-shrink-0" src="{{ asset('assets/img/icons/'.$space.'.png') }}" alt="" width="22" height="22" style="object-fit: contain;">
                        <div>{{ $label }}</div>
                    </a>
                </li>
            @endforeach
            <li class="menu-item {{ request()->routeIs('organizer.participants') ? 'active' : '' }}">
                <a href="{{ route('organizer.participants') }}" class="menu-link"><i class="menu-icon bx bx-group" aria-hidden="true"></i><div>Kelola User</div></a>
            </li>
            @if(Auth::user()->learningOrganizer?->portal_active)
                <li class="menu-item"><a href="{{ route('organizer.portal', Auth::user()->learningOrganizer->portal_slug) }}" class="menu-link">
                    <i class="menu-icon bx bx-globe" aria-hidden="true"></i><div>Portal Penyelenggara</div>
                </a></li>
            @endif
        @elseif(Auth::user()->role === 'penandatangan')
            {{-- Dashboard akun penandatangan adalah Pusat Tanda Tangan Elektronik di atas. --}}
        @else
            <li class="menu-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"><a href="{{ route('dashboard') }}" class="menu-link"><i class="menu-icon bx bx-home-circle"></i><div>Dashboard</div></a></li>
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang']))
            <li class="menu-item {{ !isset(\App\Models\Training::PROGRAM_SPACES[$programSpace ?? 'pelatihan']) && request()->is('trainings*') && !request()->is('*attendance*') && !request()->is('*monitoring*') && !request()->is('*evaluasi*') ? 'active' : '' }}">
                <a href="{{ route('trainings.index') }}" class="menu-link"><i class="menu-icon bx bx-collection"></i><div>Daftar Pelatihan</div>@if($menuNoticeCount('trainings'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('trainings')>99?'99+':$menuNoticeCount('trainings')}}</span>@endif</a>
            </li>

            <li class="menu-item {{ request()->routeIs('teacher-monitoring.*') ? 'active' : '' }}">
                <a href="{{ route('teacher-monitoring.index') }}" class="menu-link"><i class="menu-icon bx bx-chalkboard"></i><div>Monitoring Pengajar</div></a>
            </li>
            <li class="menu-item {{ request()->routeIs('teacher-schedules.*') ? 'active' : '' }}">
                <a href="{{ route('teacher-schedules.index') }}" class="menu-link"><i class="menu-icon bx bx-calendar-week"></i><div>Jadwal Pengajar</div></a>
            </li>
        @elseif(Auth::user()->role === 'participant')
            @if($participantTrainingSpace = Auth::user()->publicTrainingSpace())
                <li class="menu-header small text-uppercase"><span class="menu-header-text">Pelatihan Umum</span></li>
                <li class="menu-item {{ request()->routeIs('participant.'.$participantTrainingSpace) ? 'active' : '' }}">
                    <a href="{{ route('participant.'.$participantTrainingSpace) }}" class="menu-link">
                        <img class="menu-icon flex-shrink-0" src="{{ asset('assets/img/icons/'.$participantTrainingSpace.'.png') }}" alt="" width="22" height="22" style="object-fit: contain;">
                        <div>{{ $participantTrainingSpace === 'sistapraja' ? 'Sistapraja' : 'MyTalenta Jabar' }}</div>
                    </a>
                </li>
                <li class="menu-item {{ request()->routeIs('participant.'.$participantTrainingSpace.'.collaboration*') ? 'active' : '' }}">
                    <a href="{{ route('participant.'.$participantTrainingSpace.'.collaboration') }}" class="menu-link">
                        <i class="menu-icon bx bx-buildings" aria-hidden="true"></i>
                        <div>{{ $participantTrainingSpace === 'sistapraja' ? 'Sistapraja Kolaborasi' : 'MyTalenta Kolaborasi' }}</div>
                    </a>
                </li>
            @endif
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Pelatihan Khusus</span></li>
            <li class="menu-item {{ request()->routeIs('participant.trainings') ? 'active' : '' }}">
                <a href="{{ route('participant.trainings') }}" class="menu-link"><i class="menu-icon bx bx-list-ul"></i><div>Daftar Pelatihan</div>@if($menuNoticeCount('participant_trainings'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('participant_trainings')>99?'99+':$menuNoticeCount('participant_trainings')}}</span>@endif</a>
            </li>
        @endif

        @if(!in_array(Auth::user()->role, ['superadmin', 'admin_bidang'], true))
            <li class="menu-item {{ request()->routeIs('complaints.mine', 'complaints.index', 'hotline.my') ? 'active' : '' }}">
                <a href="{{ route('complaints.mine') }}" class="menu-link"><i class="menu-icon bx bx-support"></i><div>Aduan Saya</div></a>
            </li>
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang', 'admin_aset'], true))
            <li class="menu-item {{ request()->routeIs('daily-schedule.*') ? 'active' : '' }}">
                <a href="{{ route('daily-schedule.index') }}" class="menu-link"><i class="menu-icon bx bx-calendar-check"></i><div>Monitoring Jadwal Harian</div></a>
            </li>
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'evaluator'], true) || (Auth::user()->role !== 'admin_bidang' && \Illuminate\Support\Facades\DB::table('post_evaluation_team_user')->where('user_id', Auth::id())->exists()))
            <li class="menu-item {{ request()->routeIs('post-evaluation.*') ? 'active' : '' }}"><a href="{{ route('post-evaluation.index') }}" class="menu-link"><i class="menu-icon bx bx-bar-chart-alt-2"></i><div>Hasil Evaluasi Pasca Level 3 &amp; 4</div></a></li>
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang'], true))
            <li class="menu-item {{ request()->routeIs('alumni.index') ? 'active' : '' }}">
                <a href="{{ route('alumni.index') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-user-pin"></i>
                    <div>Kelola Alumni</div>
                </a>
            </li>
            <li class="menu-header small text-uppercase">
                <span class="menu-header-text text-wrap">Pembelajaran Mandiri dan Micro Teaching</span>
            </li>
            <li class="menu-item {{ request()->routeIs('learning-organizers.*') ? 'active' : '' }}">
                <a href="{{ route('learning-organizers.index') }}" class="menu-link">
                    <i class="menu-icon bx bx-buildings"></i><div>Kelola Penyelenggara</div>
                </a>
            </li>
            @foreach(\App\Models\Training::PROGRAM_SPACES as $space => $label)
                <li class="menu-item {{ request()->routeIs($space.'.index') || ($programSpace ?? null) === $space ? 'active' : '' }}">
                    <a href="{{ route($space.'.index') }}" class="menu-link">
                        <img class="menu-icon flex-shrink-0" src="{{ asset('assets/img/icons/'.$space.'.png') }}"
                             alt="" width="22" height="22" style="object-fit: contain;">
                        <div>{{ $label }}</div>
                    </a>
                </li>
            @endforeach
        @endif

        @if(in_array(Auth::user()->role, \App\Support\UserRoles::MONITORING, true))
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Monitoring & Tindak Lanjut</span></li>
            <li class="menu-item {{ request()->routeIs('monitoring.dashboard') ? 'active' : '' }}">
                <a href="{{ route('monitoring.dashboard') }}" class="menu-link">
                    <i class="menu-icon bx bx-bar-chart-alt-2"></i><div>Dashboard Monitoring</div>
                </a>
            </li>
            <li class="menu-item {{ request()->routeIs('monitoring.index', 'monitoring.fill') ? 'active' : '' }}">
                <a href="{{ route('monitoring.index') }}" class="menu-link">
                    <i class="menu-icon bx bx-search-alt"></i><div>Instrumen Monitoring</div>
                </a>
            </li>
            <li class="menu-item {{ request()->routeIs('followup.*') ? 'active' : '' }}">
                <a href="{{ route('followup.index') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-task"></i>
                    <div>Tindak Lanjut Monitoring</div>@if($menuNoticeCount('followup'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('followup')>99?'99+':$menuNoticeCount('followup')}}</span>@endif
                </a>
            </li>
            <li class="menu-item {{ request()->routeIs('monitoring.downloads', 'monitoring.download-options', 'monitoring.report-settings') ? 'active' : '' }}">
                <a href="{{ route('monitoring.downloads') }}" class="menu-link">
                    <i class="menu-icon bx bx-download"></i><div>Download Laporan Monitoring</div>
                </a>
            </li>
        @endif







        @if(in_array(Auth::user()->role, ['superadmin', 'pengelola_keuangan'], true))
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Keuangan</span></li>
            <li class="menu-item {{ request()->routeIs('finance.*') ? 'active' : '' }}"><a href="{{route('finance.index')}}" class="menu-link"><i class="menu-icon bx bx-wallet"></i><div class="fw-bold">Pengelolaan Keuangan</div></a></li>
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang'], true))
            <li class="menu-header small text-uppercase">
                <span class="menu-header-text">Persetujuan Elektronik</span>
            </li>
            <li class="menu-item {{ request()->routeIs('electronic-signatures.*') ? 'active' : '' }}">
                <a href="{{ route('electronic-signatures.index') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-pen"></i>
                    <div>Tanda Tangan Elektronik</div>@if($menuNoticeCount('electronic_signatures'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Dokumen menunggu tanda tangan">{{$menuNoticeCount('electronic_signatures')>99?'99+':$menuNoticeCount('electronic_signatures')}}</span>@endif
                </a>
            </li>
        @endif

        @if(Auth::user()->role === 'superadmin' || (Auth::user()->role === 'admin_bidang' && Auth::user()->bidang === \App\Models\Bidang::resolve('Bidang Sertifikasi Kompetensi & Pengelolaan Kelembagaan')))
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Sertifikasi &amp; Kerjasama</span></li>
            <li class="menu-item {{ request()->routeIs('certifications.*') ? 'active' : '' }}">
                <a href="{{ route('certifications.index') }}" class="menu-link"><i class="menu-icon bx bx-certification"></i><div>Kelola Sertifikasi</div></a>
            </li>
            <li class="menu-item {{ request()->routeIs('cooperations.*') ? 'active' : '' }}">
                <a href="{{ route('cooperations.index') }}" class="menu-link"><i class="menu-icon bx bx-group"></i><div>Kelola Kerja Sama</div></a>
            </li>
        @endif

        @if(in_array(Auth::user()->role, ['admin_aset', 'superadmin']))
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Manajemen Aset & Agenda</span></li>
            @if(Auth::user()->role === 'superadmin')
                <li class="menu-item {{ request()->routeIs('assets.dashboard') ? 'active' : '' }}"><a href="{{ route('assets.dashboard') }}" class="menu-link"><i class="menu-icon bx bx-grid-alt"></i><div>Dashboard Aset</div></a></li>
            @endif
            <li class="menu-item {{ request()->routeIs('assets.index') ? 'active' : '' }}"><a href="{{ route('assets.index') }}" class="menu-link"><i class="menu-icon bx bx-cube"></i><div>Kelola Aset</div></a></li>
            <li class="menu-item {{ request()->routeIs('asset-rentals.admin.*') ? 'active' : '' }}"><a href="{{ route('asset-rentals.admin.index') }}" class="menu-link"><i class="menu-icon bx bx-calendar-star"></i><div>Kelola Reservasi</div>@if($menuNoticeCount('asset_rentals'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge">{{$menuNoticeCount('asset_rentals')}}</span>@endif</a></li>
            <li class="menu-item {{ request()->routeIs('assets.monitoring') ? 'active' : '' }}"><a href="{{ route('assets.monitoring') }}" class="menu-link"><i class="menu-icon bx bx-bar-chart-alt-2"></i><div>Monitoring Aset</div>@if($menuNoticeCount('asset_monitoring'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('asset_monitoring')>99?'99+':$menuNoticeCount('asset_monitoring')}}</span>@endif</a></li>
            <li class="menu-item {{ request()->routeIs('asset-loans.*') ? 'active' : '' }}"><a href="{{ route('asset-loans.index') }}" class="menu-link"><i class="menu-icon bx bx-check-shield"></i><div>Persetujuan Peminjaman</div>@if($menuNoticeCount('asset_loans'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('asset_loans')>99?'99+':$menuNoticeCount('asset_loans')}}</span>@endif</a></li>
            <li class="menu-item {{ request()->routeIs('agendas.*') ? 'active' : '' }}"><a href="{{ route('agendas.index') }}" class="menu-link"><i class="menu-icon bx bx-calendar-event"></i><div>Kelola Agenda</div>@if($menuNoticeCount('agendas'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('agendas')>99?'99+':$menuNoticeCount('agendas')}}</span>@endif</a></li>
        @endif
        @if(Auth::user()->role === 'admin_bidang')
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Agenda Kegiatan</span></li>
            <li class="menu-item {{ request()->routeIs('agendas.*') ? 'active' : '' }}"><a href="{{ route('agendas.index') }}" class="menu-link"><i class="menu-icon bx bx-calendar-event"></i><div>Kelola Agenda</div>@if($menuNoticeCount('agendas'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('agendas')>99?'99+':$menuNoticeCount('agendas')}}</span>@endif</a></li>
        @endif
        
        @if(Auth::user()->role === 'superadmin' || Auth::user()->role === 'admin_bidang')
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Presensi & Form Publik</span></li>

            @if(Auth::user()->role === 'superadmin')
            <li class="menu-item {{ request()->routeIs('internships.*') ? 'active' : '' }}"><a href="{{ route('internships.index') }}" class="menu-link"><i class="menu-icon bx bx-briefcase-alt-2"></i><div>Presensi Magang/PKL</div></a></li>
            @endif
            @if(Auth::user()->role === 'superadmin')
            <li class="menu-item {{ request()->routeIs('guest-book.*') ? 'active' : '' }}"><a href="{{route('guest-book.index')}}" class="menu-link"><i class="menu-icon bx bx-book-reader"></i><div>Buku Tamu</div></a></li>
            @endif            <li class="menu-item {{ request()->routeIs('activity-attendance.*') ? 'active' : '' }}">
                <a href="{{ route('activity-attendance.index') }}" class="menu-link">
                    <i class="menu-icon bx bx-clipboard"></i>
                    <div>Presensi Kegiatan</div>
                </a>
            </li>
            @if(Auth::user()->role === 'superadmin' || in_array(Auth::user()->bidang, [
                \App\Models\Bidang::resolve('Bidang Pengembangan Kompetensi Teknis Inti'),
                \App\Models\Bidang::resolve('Bidang Pengembangan Kompetensi Teknis Umum'),
                \App\Models\Bidang::resolve('Bidang Pengembangan Kompetensi Manajerial'),
                \App\Models\Bidang::resolve('Bidang Sertifikasi Kompetensi & Pengelolaan Kelembagaan')
            ], true))
                <li class="menu-header small text-uppercase"><span class="menu-header-text">Kemitraan</span></li>
                <li class="menu-item {{ request()->routeIs('mitra.admin.*') || (request()->routeIs('mitra.submissions.show') && Auth::user()->role !== 'mitra') ? 'active' : '' }}">
                    <a href="{{ route('mitra.admin.index') }}" class="menu-link"><i class="menu-icon bx bx-user-plus"></i><div>Pengajuan Mitra</div>@if($menuNoticeCount('partners'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('partners')>99?'99+':$menuNoticeCount('partners')}}</span>@endif</a>
                </li>
            @endif
        @endif

        @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang', 'manajemen_mutu'], true))
            <li class="menu-header small text-uppercase"><span class="menu-header-text">Manajemen Mutu &amp; Dokumen</span></li>
            <li class="menu-item {{ request()->routeIs('quality-management.*') ? 'active' : '' }}">
                <a href="{{ route('quality-management.index') }}" class="menu-link"><i class="menu-icon bx bx-check-shield"></i><div class="fw-bold">Manajemen Mutu</div></a>
            </li>
            @if(in_array(Auth::user()->role, ['superadmin', 'admin_bidang'], true))
            <li class="menu-item {{ request()->is('documents*') ? 'active' : '' }}">
                <a href="{{ route('documents.index') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-folder"></i>
                    <div>Manajemen Dokumen</div>@if($menuNoticeCount('documents'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('documents')>99?'99+':$menuNoticeCount('documents')}}</span>@endif
                </a>
            </li>
            @endif
        @endif

        @if(Auth::user()->role === 'superadmin' || Auth::user()->role === 'admin_bidang')















            @if(Auth::user()->role === 'superadmin')
            <li class="menu-header small text-uppercase">
                <span class="menu-header-text">Pengaturan Sistem</span>
            </li>
            <li class="menu-item {{ request()->is('monitoring-indicators*') || request()->is('questions*') ? 'active open' : '' }}">
                <a href="javascript:void(0);" class="menu-link menu-toggle">
                    <i class="menu-icon tf-icons bx bx-book-content"></i>
                    <div>Bank Instrumen</div>
                </a>
                <ul class="menu-sub">
                    <li class="menu-item {{ request()->is('monitoring-indicators*') ? 'active' : '' }}">
                        <a href="{{ route('indicators.index') }}" class="menu-link">
                            <div>Indikator Monitoring</div>
                        </a>
                    </li>
                    <li class="menu-item {{ request()->is('questions*') ? 'active' : '' }}">
                        <a href="{{ route('questions.index') }}" class="menu-link">
                            <div>Soal Evaluasi L1-L4</div>
                        </a>
                    </li>
                </ul>
            </li>

            <li class="menu-item {{ request()->routeIs('settings.bidang.*') ? 'active' : '' }}"><a href="{{ route('settings.bidang.index') }}" class="menu-link"><i class="menu-icon tf-icons bx bx-buildings"></i><div>Kelola Bidang</div></a></li>
            <li class="menu-item {{ request()->routeIs('settings.login-help.*') ? 'active' : '' }}">
                <a href="{{ route('settings.login-help.edit') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-help-circle"></i>
                    <div>Bantuan Login</div>
                </a>
            </li>
            <li class="menu-item {{ request()->is('users*') ? 'active' : '' }}">
                <a href="{{ route('users.index') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-shield-quarter"></i>
                    <div>Kelola User</div>
                </a>
            </li>
            <li class="menu-item {{ request()->routeIs('workforce-masters.*') ? 'active' : '' }}"><a href="{{route('workforce-masters.index')}}" class="menu-link"><i class="menu-icon bx bx-list-ul"></i><div>Master Kepegawaian</div></a></li>
            <li class="menu-item {{ request()->routeIs('daily-report-management.*') ? 'active' : '' }}"><a href="{{route('daily-report-management.index')}}" class="menu-link"><i class="menu-icon bx bx-group"></i><div>Kelola PPPK-PW</div></a></li>
            @endif
        @endif

        @if(Auth::user()->role === 'participant')
            <li class="menu-header small text-uppercase">
                <span class="menu-header-text">Portal Peserta</span>
            </li>
            <li class="menu-item {{ request()->routeIs('participant.history') ? 'active' : '' }}">
                <a href="{{ route('participant.history') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-history"></i>
                    <div>Riwayat Pelatihan</div>
                </a>
            </li>
        @endif

        @if(Auth::user()->canAccessNarasumberPortal())
            <li class="menu-header small text-uppercase">
                <span class="menu-header-text">Portal Narasumber</span>
            </li>
            <li class="menu-item {{ request()->routeIs('pengajar.schedule') ? 'active' : '' }}">
                <a href="{{ route('pengajar.schedule') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-calendar"></i>
                    <div>Jadwal Mengajar</div>@if($menuNoticeCount('teacher_portal'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" title="Notifikasi baru">{{$menuNoticeCount('teacher_portal')>99?'99+':$menuNoticeCount('teacher_portal')}}</span>@endif
                </a>
            </li>

            <li class="menu-item {{ request()->routeIs('pengajar.history') ? 'active' : '' }}">
                <a href="{{ route('pengajar.history') }}" class="menu-link">
                    <i class="menu-icon tf-icons bx bx-history"></i>
                    <div>Riwayat Mengajar</div>
                </a>
            </li>
        @endif

        <li class="menu-spacer" aria-hidden="true"></li>

    </ul>
</aside>

{{-- CSS CUSTOM UNTUK INTERAKTIVITAS --}}
<style>

    .menu-notification-badge {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 1.35rem; height: 1.35rem; margin-left: auto; padding: 0 .36rem;
        border: 2px solid #fff; border-radius: 50rem; background: #ff3e1d; color: #fff;
        font-size: .62rem; font-weight: 700; line-height: 1;
        box-shadow: 0 .15rem .45rem rgba(255, 62, 29, .3);
    }
    .menu-item.active > .menu-link .menu-notification-badge { border-color: rgba(255,255,255,.65); }
    /* Transisi menu (hanya menu level-1, biarkan sub-menu memakai indent bawaan template) */
    .menu-vertical > .menu-inner > .menu-item > .menu-link {
        transition: all 0.2s ease-in-out;
        border-radius: 0.375rem;
        margin: 0.15rem 1rem;
        padding-left: 1rem;
    }

    /* Efek Hover */
    .menu-vertical > .menu-inner > .menu-item:not(.active):not(.open) > .menu-link:hover {
        background-color: rgba(105, 108, 255, 0.08) !important;
        transform: translateX(5px);
        color: #696cff !important;
    }

    .menu-vertical > .menu-inner > .menu-item:not(.active):not(.open) > .menu-link:hover i {
        color: #696cff !important;
        transform: scale(1.1);
    }

    /* Badge Active Glow */
    .menu-vertical .menu-item.active > .menu-link {
        box-shadow: 0px 4px 8px rgba(105, 108, 255, 0.25);
        background: linear-gradient(72.47deg, #696cff 22.16%, rgba(105, 108, 255, 0.7) 76.47%) !important;
        color: #fff !important;
    }

    .menu-vertical .menu-item.active > .menu-link i {
        color: #fff !important;
    }

    .menu-vertical .menu-item.active > .menu-link {
        font-weight: 700 !important;
    }

    /* Active sub-menu: ringan — bold ungu + aksen garis, tanpa gradien berat */
    .menu-vertical .menu-sub .menu-item.active > .menu-link {
        background: transparent !important;
        color: #696cff !important;
        font-weight: 700 !important;
        box-shadow: none !important;
        border-left: 3px solid #696cff;
    }

    /* Animasi Dropdown */
    .menu-sub {
        transition: all 0.3s ease-in-out;
    }

    /* Ruang aman agar menu terakhir tidak menempel ke bawah layar. */
    .menu-inner {
        padding-bottom: 3.5rem !important;
    }

    .menu-spacer {
        display: block;
        min-height: 2rem;
        flex: 0 0 2rem;
    }
</style>

