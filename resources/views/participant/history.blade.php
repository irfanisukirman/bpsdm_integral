@extends('layouts.master')

@section('title', 'Riwayat Pelatihan')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 py-3 mb-3">
        <div><h4 class="fw-bold mb-1"><span class="text-muted fw-light">Akun /</span> Riwayat Pelatihan Saya</h4><p class="text-muted mb-0">Lihat status pelatihan, buka kembali ruang belajar, dan unduh sertifikat yang tersedia.</p></div>
        <span class="badge bg-label-primary px-3 py-2"><i class="bx bx-id-card me-1"></i>NIP/NIK: {{ auth()->user()->nip_nik ?: '-' }}</span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><span class="avatar-initial rounded bg-label-primary p-2 d-inline-flex mb-2"><i class="bx bx-book-reader fs-4"></i></span><small class="text-muted d-block">Pelatihan Selesai</small><h3 class="fw-bold mb-0">{{ $summary['trainings'] }} <small class="fs-6 text-muted">pelatihan</small></h3></div></div></div>
        <div class="col-6 col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><span class="avatar-initial rounded bg-label-success p-2 d-inline-flex mb-2"><i class="bx bx-medal fs-4"></i></span><small class="text-muted d-block">Sertifikat Tersedia</small><h3 class="fw-bold mb-0">{{ $summary['certificates'] }} <small class="fs-6 text-muted">file</small></h3></div></div></div>
        <div class="col-12 col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body"><span class="avatar-initial rounded bg-label-info p-2 d-inline-flex mb-2"><i class="bx bx-calendar fs-4"></i></span><small class="text-muted d-block">Tahun Terakhir</small><h3 class="fw-bold mb-0">{{ $summary['latest_year'] ?: '-' }}</h3></div></div></div>
    </div>

    <div class="card shadow-sm overflow-hidden">
        <div class="card-header border-bottom d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
            <div><h5 class="mb-1 fw-bold">Daftar Pelatihan yang Diikuti</h5><small class="text-muted">Periksa pelatihan yang sudah dan belum selesai.</small></div>
            <form method="GET" class="d-flex align-items-start gap-2 history-search">
                <div class="flex-grow-1">
                    <div class="input-group @if($searchError) input-group-invalid @endif"><span class="input-group-text bg-white"><i class="bx bx-search"></i></span><input type="search" name="search" value="{{ $search }}" class="form-control @if($searchError) is-invalid @endif" @if($searchError) aria-invalid="true" @endif placeholder="Cari pelatihan, bidang, atau tahun..."></div>
                    @if($searchError)<div class="invalid-feedback d-block">{{ $searchError }}</div>@endif
                </div>
                <button class="btn btn-primary">Cari</button>
            </form>
        </div>
        
        <div class="table-responsive">
            <table class="table table-hover history-table mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="history-number text-center">No</th>
                        <th class="text-start">Nama Pelatihan</th>
                        <th class="text-start">Penyelenggara</th>
                        <th class="text-center">Waktu<br>Pelaksanaan</th>
                        <th class="text-center text-nowrap">Jumlah JP</th>
                        <th class="text-nowrap">Status</th>
                        <th class="text-center text-nowrap">Sertifikat</th>
                        <th class="text-center history-action-column">Aksi</th>
                    </tr>
                </thead>
                <tbody class="table-border-bottom-0">
                    @forelse($history as $index => $h)
                    @php
                        $finished = $completion[$h->id];
                        $certificateEligible = $h->training->isPublicProgram()
                            ? ($programProgress->get($h->id)['learning_complete'] ?? false)
                            : $finished;
                    @endphp
                    <tr>
                        <td class="text-center">{{ ($history->firstItem() ?? 1) + $index }}</td>
                        <td class="text-start">
                            <span class="fw-bold text-dark">{{ $h->training->nama_pelatihan }}</span><br>
                            <small class="text-muted text-uppercase" style="font-size: 10px;">{{ \App\Models\Training::PROGRAM_SPACES[$h->training->program_space] ?? 'Integral' }}</small>
                        </td>
                        <td class="text-start"><small>{{ $h->training->bidang }}</small></td>
                        <td class="text-center">
                            <div class="d-flex flex-column align-items-center">
                                <small class="fw-semibold text-dark">{{ \Carbon\Carbon::parse($h->training->tgl_mulai)->format('d/m/Y') }}</small>
                                <small class="text-muted" style="font-size: 10px;">s.d {{ \Carbon\Carbon::parse($h->training->tgl_selesai)->format('d/m/Y') }}</small>
                            </div>
                        </td>
                        <td class="text-center text-nowrap">
                            <span class="fw-semibold">{{ $h->training->jp !== null ? $h->training->jp.' JP' : '-' }}</span>
                        </td>
                        <td>
                            <span class="badge bg-label-{{ $finished ? 'success' : 'warning' }}">{{ $finished ? 'Selesai' : 'Belum Selesai' }}</span>
                            @if($h->training->isPublicProgram())
                                <div class="mt-2" style="min-width: 8rem">
                                    @include('participant.learning-progress', ['percent' => $programProgress->get($h->id)['percent'] ?? 0])
                                </div>
                            @endif
                        </td>
                        <td class="text-center">
                            @if($certificateEligible && $h->certificate?->final_file_path && $h->certificate?->sent_at)
                                <a href="{{route('participant-certificates.download',$h->certificate)}}" class="btn btn-sm btn-icon btn-success" title="Download sertifikat PDF"><i class="bx bx-download"></i></a>
                            @elseif($certificateEligible && $h->training->isPublicProgram() && $h->certificate?->generated_file_path && !$h->certificate->final_file_path)
                                <span class="badge bg-label-warning">Menunggu Tanda Tangan</span>
                            @elseif($certificateEligible && $h->training->isPublicProgram() && $h->certificate?->generation_status === 'template_changed')
                                <a href="{{ route('participant.learning.room', $h->training) }}" class="btn btn-sm btn-outline-success">Buat Ulang Sertifikat</a>
                            @else
                                <button class="btn btn-sm btn-icon btn-outline-secondary" disabled title="Sertifikat belum tersedia"><i class="bx bx-lock-alt"></i></button>
                            @endif
                        </td>
                        <td class="text-center history-action-cell">
                            {{-- TOMBOL AKSI DETAIL --}}
                            <div class="d-flex justify-content-center">
                                @if($h->training->isPublicProgram() && $h->training->learning_published)
                                    <a href="{{ route('participant.learning.room', $h->training) }}" class="btn btn-sm btn-primary text-nowrap">
                                        <i class="bx bx-book-open me-1"></i>{{ $finished ? 'Belajar Lagi' : 'Lanjut Belajar' }}
                                    </a>
                                @else
                                    <a href="{{ route('participant.training.show', $h->training) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <div class="text-muted">
                                <i class="bx bx-history display-1 mb-3"></i>
                                <h5>{{ $search !== '' ? 'Riwayat Tidak Ditemukan' : 'Belum Ada Riwayat' }}</h5>
                                <p>{{ $search !== '' ? 'Tidak ada pelatihan yang cocok dengan pencarian.' : 'Anda belum memiliki pelatihan yang terdaftar.' }}</p>
                                <a href="{{ auth()->user()->publicTrainingSpace() ? route('participant.'.auth()->user()->publicTrainingSpace()) : route('participant.dashboard').'#pelatihan-aktif' }}" class="btn btn-outline-primary btn-sm">Cari Pelatihan</a>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($history->hasPages())<div class="card-footer border-top d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2"><small class="text-muted">Menampilkan {{ $history->firstItem() }}-{{ $history->lastItem() }} dari {{ $history->total() }} riwayat</small><div>{{ $history->onEachSide(1)->links() }}</div></div>@endif
    </div>
</div>

<style>
    .table td {
        vertical-align: top;
        padding: 1rem 0.75rem !important;
    }
    .history-table {
        width: 100%;
    }
    .history-table th,
    .history-table td {
        white-space: normal;
        overflow-wrap: break-word;
    }
    .history-table thead th {
        white-space: nowrap;
        overflow-wrap: normal;
        vertical-align: middle;
    }
    .history-number {
        width: 64px;
    }
    .history-action-column,
    .history-action-cell {
        width: 130px;
        min-width: 130px;
    }
    .history-search { width: min(100%, 520px); }
    .history-search .input-group-invalid .input-group-text,
    .history-search .input-group-invalid .form-control {
        border-color: var(--bs-form-invalid-border-color, #dc3545);
    }
    .history-action-cell {
        white-space: nowrap !important;
    }
    @media (max-width: 767.98px) {
        .history-table {
            min-width: 800px;
        }
        .history-action-column,
        .history-action-cell {
            position: sticky;
            right: 0;
            background: #fff;
            box-shadow: -6px 0 10px rgba(67, 89, 113, .06);
            z-index: 1;
        }
        .history-table thead .history-action-column {
            background: #f5f5f9;
            z-index: 2;
        }
    }
</style>
@endsection
