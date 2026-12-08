@extends('layouts.master')

@section('title', 'Dashboard Kolaborasi')

@section('content')
<div class="container-xxl container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Dashboard Kolaborasi</h1>
            <p class="text-muted mb-0">{{ $organizer->name }}</p>
        </div>
        @if($organizer->directoryScope())
            <a href="{{ route('organizer.summary') }}" class="btn btn-success"><i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Ringkasan Excel</a>
        @endif
    </div>

    <div class="row g-3 mb-4">
        @foreach([
            ['trainings', 'Pelatihan', 'bx-book-open', 'primary'],
            ['registered', 'User Terdaftar di Pelatihan', 'bx-user-plus', 'info'],
            ['attended', 'User Sudah Mengikuti Pelatihan', 'bx-check-circle', 'success'],
        ] as [$key, $label, $icon, $color])
            <div class="col-12 col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="rounded p-2 bg-label-{{ $color }}"><i class="bx {{ $icon }} fs-4" aria-hidden="true"></i></span>
                        <div><strong class="h4 d-block mb-0">{{ number_format($stats[$key], 0, ',', '.') }}</strong><span class="text-muted small">{{ $label }}</span></div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="text-muted small">Setiap akun dihitung satu kali per indikator. User yang sudah mengikuti pelatihan memiliki pendaftaran disetujui dan tercatat beraktivitas di ruang belajar.</p>
    @if($organizer->directoryScope())
        <p class="text-muted small">Ringkasan Excel khusus peserta ASN dalam lingkup <strong>{{ $organizer->directoryScopeName() }}</strong>.</p>
    @else
        <div class="alert alert-info">Ringkasan Excel tersedia setelah Superadmin menetapkan perangkat daerah atau kabupaten/kota penyelenggara.</div>
    @endif
</div>
@endsection
