@extends('layouts.master')

@section('title', 'Manajemen Peserta')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center mb-4 gap-3">
            <h4 class="fw-bold py-2 mb-0 text-break" style="min-width: 0;">
                <span class="text-muted fw-light">Pelatihan /</span> Peserta: {{ $training->nama_pelatihan }}
            </h4>
            <div class="d-flex flex-wrap flex-xl-nowrap flex-xl-shrink-0 align-items-center justify-content-end gap-2">
                <!-- FORM PENCARIAN PESERTA -->
                <form class="flex-shrink-0" action="{{ route('trainings.participants', $training->id) }}" method="GET" style="width: clamp(9rem, 12vw, 14rem);">
                    <div class="input-group input-group-merge shadow-sm">
                        <span class="input-group-text" id="basic-addon-search31"><i class="bx bx-search"></i></span>
                        <input type="text" name="search" class="form-control" placeholder="Cari Nama / NIP..."
                            aria-label="Search..." aria-describedby="basic-addon-search31" value="{{ $search ?? '' }}">
                        @if ($search)
                            <a href="{{ route('trainings.participants', $training->id) }}"
                                class="btn btn-outline-secondary px-2">
                                <i class="bx bx-x"></i>
                            </a>
                        @endif
                    </div>
                </form>
                <a href="{{ route('trainings.manage', $training->id) }}" class="btn btn-outline-secondary text-nowrap">
                    <i class="bx bx-arrow-back me-1"></i> Kembali
                </a>
                <a href="{{ route('participants.export_data', $training->id) }}" class="btn btn-outline-success text-nowrap">
                    <i class="bx bx-download me-1"></i> Data Peserta (Excel)
                </a>
                <button type="button" class="btn btn-success text-nowrap" data-bs-toggle="modal" data-bs-target="#modalImportParticipants">
                    <i class="bx bx-spreadsheet me-1"></i> Import Peserta
                </button>
                <button type="button" class="btn btn-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAdd">
                    <i class="bx bx-plus me-1"></i> Tambah
                </button>
            </div>
        </div>

        <!-- Alert Notifikasi -->
        @if(session('success'))
            <div class="alert alert-success alert-dismissible border-0 shadow-sm mb-4 animate__animated animate__fadeIn" role="alert">
                <div class="d-flex align-items-center">
                    <i class="bx bx-check-circle me-2"></i>
                    <div>{{ session('success') }}</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @php
            $importResult = session('participant_import_results.'.$training->id);
        @endphp
        @if($importResult)
            <div class="card border-0 shadow-sm mb-4" style="border-left:4px solid #71dd37!important">
                <div class="card-body d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                    <div><div class="d-flex align-items-center gap-2 mb-2"><span class="avatar-initial rounded bg-label-success p-2"><i class="bx bx-check-circle fs-4"></i></span><div><h6 class="fw-bold mb-0">Hasil Import Siap Diunduh</h6><small class="text-muted">Simpan file ini karena password awal hanya dicantumkan pada laporan hasil.</small></div></div><div class="d-flex flex-wrap gap-2"><span class="badge bg-label-success">{{ $importResult['participants_added'] }} peserta ditambahkan</span><span class="badge bg-label-primary">{{ $importResult['accounts_created'] }} akun baru</span><span class="badge bg-label-warning">{{ $importResult['skipped'] }} dilewati</span><span class="badge bg-label-danger">{{ $importResult['failed'] }} gagal</span></div></div>
                    <a href="{{route('participants.import-result',$training->id)}}" class="btn btn-success text-nowrap"><i class="bx bx-download me-1"></i>Download Hasil Import</a>
                </div>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible border-0 shadow-sm mb-4" role="alert">
                <i class="bx bx-error-circle me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible border-0 shadow-sm mb-4" role="alert">
                <div class="d-flex">
                    <i class="bx bx-error-circle me-2"></i>
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <form id="bulk-approve-form" action="{{ route('participants.approve-bulk', $training->id) }}" method="POST" class="d-none">
            @csrf
            @method('PUT')
        </form>
        <!-- Tabel Peserta Modern -->
        <div class="card shadow-sm border-0">
            <div class="card-header border-bottom d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 py-3">
                <div>
                    <h5 class="card-title mb-1 text-primary fw-bold">Daftar Peserta Pelatihan</h5>
                    <small class="text-muted">Centang beberapa peserta pending atau setujui semuanya sekaligus.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center justify-content-lg-end gap-2">
                    @if(isset($search) && $search)
                        <small class="text-muted text-uppercase">Hasil: <strong>"{{ $search }}"</strong></small>
                    @endif
                    <span class="badge bg-label-primary">{{ $participants->total() }} ORANG</span>
                    @if($pendingParticipantsCount > 0)
                        <span class="badge bg-label-warning">{{ $pendingParticipantsCount }} PENDING</span>
                        <button type="submit" form="bulk-approve-form" name="mode" value="selected"
                                id="approve-selected-button" class="btn btn-sm btn-success" disabled>
                            <i class="bx bx-check-square me-1"></i>Setujui Terpilih <span id="selected-participant-count"></span>
                        </button>
                        <button type="submit" form="bulk-approve-form" name="mode" value="all"
                                class="btn btn-sm btn-outline-success"
                                onclick="return confirm('Setujui seluruh {{ $pendingParticipantsCount }} peserta yang masih pending pada pelatihan ini?')">
                            <i class="bx bx-check-double me-1"></i>Setujui Semua
                        </button>
                    @endif
                </div>
            </div>

            <div class="table-responsive text-nowrap">
                <table class="table table-hover" style="table-layout: fixed; width: 100%; min-width: 1250px;">
                    <thead>
                        <tr class="text-nowrap bg-light">
                            <th style="width: 48px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="select-all-pending" title="Pilih semua peserta pending di halaman ini">
                            </th>
                            <th style="width: 170px;" class="fw-bold">NIP / NIK</th>
                            <th style="width: 220px;" class="fw-bold">NAMA LENGKAP</th>
                            <th style="width: 130px;" class="fw-bold">GENDER/STATUS</th>
                            <th style="width: 180px;" class="fw-bold">JABATAN</th>
                            <th style="width: 220px;" class="fw-bold">INSTANSI & WILAYAH</th>
                            <th style="width: 120px;" class="fw-bold text-center">KONTAK</th>
                            <th style="width: 155px;" class="fw-bold text-center">KELENGKAPAN</th>
                            <th style="width: 110px;" class="fw-bold text-center">STATUS</th>
                            <th style="width: 130px;" class="text-center fw-bold">AKSI</th>
                        </tr>
                    </thead>
                    <tbody class="table-border-bottom-0">
                        @forelse($participants as $p)
                            <tr class="participant-row">
                                <td class="align-top text-center">
                                    @if($p->registration_status === 'pending' && (isset(\App\Models\Training::PROGRAM_SPACES[$training->program_space]) || $p->has_completed_documents))
                                        <input type="checkbox" class="form-check-input participant-checkbox"
                                               name="participant_ids[]" value="{{ $p->id }}"
                                               form="bulk-approve-form" aria-label="Pilih {{ $p->name }}">
                                    @elseif($p->registration_status === 'pending')
                                        <i class="bx bx-error-circle text-danger" title="Dokumen belum lengkap"></i>
                                    @else
                                        <i class="bx bx-check-circle text-success" title="Sudah disetujui"></i>
                                    @endif
                                </td>
                                <!-- Kolom NIP -->
                                <td class="align-top">
                                    <div class="d-flex align-items-center mt-1">
                                        <code class="fw-bold text-danger me-2" style="font-size: 0.8rem;">{{ $p->nip_nik }}</code>
                                        <button class="btn btn-xs btn-icon btn-outline-secondary border-0" 
                                                onclick="copyToClipboard('{{ $p->nip_nik }}', this)" 
                                                title="Salin NIP">
                                            <i class="bx bx-copy"></i>
                                        </button>
                                    </div>
                                </td>

                                <!-- Kolom Nama & Avatar (Prioritas Foto Profile User) -->
                                <td class="align-top text-wrap">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar avatar-xs me-2">
                                            @if($p->user && $p->user->profile_photo)
                                                <img src="{{ asset('storage/' . $p->user->profile_photo) }}" class="rounded-circle" style="object-fit: cover">
                                            @elseif($p->user && $p->user->avatar)
                                                <img src="{{ $p->user->avatar }}" class="rounded-circle">
                                            @else
                                                <span class="avatar-initial rounded-circle bg-label-primary" style="font-size: 10px;">
                                                    {{ substr($p->name, 0, 1) }}
                                                </span>
                                            @endif
                                        </div>
                                        <span class="fw-bold text-dark" style="font-size: 0.85rem;">{{ strtoupper($p->user->name ?? $p->name) }}</span>
                                    </div>
                                </td>

                                <!-- Kolom Gender & Status -->
                                <td class="align-top">
                                    <small class="d-block mb-1 text-muted">
                                        <i class="bx {{ ($p->user->gender ?? $p->gender) == 'Laki-Laki' ? 'bx-male-sign text-info' : 'bx-female-sign text-danger' }} me-1"></i>
                                        {{ $p->user->gender ?? $p->gender }}
                                    </small>
                                    @php
                                        $currentStatus = strtoupper($p->user->status_kepegawaian ?? $p->status_kepegawaian ?? 'BELUM DIISI');
                                        $statusColor = 'bg-label-secondary';
                                        if(str_contains($currentStatus, 'PNS')) $statusColor = 'bg-label-success';
                                        elseif(str_contains($currentStatus, 'PPPK')) $statusColor = 'bg-label-warning';
                                        elseif(str_contains($currentStatus, 'ASN')) $statusColor = 'bg-label-primary';
                                    @endphp
                                    <span class="badge {{ $statusColor }} btn-xs fw-bold" style="font-size: 0.6rem;">
                                        {{ $currentStatus }}
                                    </span>
                                </td>
                                
                                <!-- Kolom Jabatan -->
                                <td class="align-top text-wrap">
                                    <div style="line-height: 1.3; font-size: 0.8rem; white-space: normal;" class="text-dark">
                                        {{ $p->user->jabatan ?? $p->jabatan }}
                                    </div>
                                </td>

                                @php $institutionDetails = \App\Support\TrainingParticipantInstitution::details($p, $participantUnits); @endphp
                                <td class="align-top text-wrap">
                                    <div class="fw-bold text-dark mb-1" style="font-size: 0.8rem; white-space: normal;">
                                        {{ $institutionDetails['name'] ?: '–' }}
                                    </div>
                                    @if($institutionDetails['scope'])
                                        <small class="text-muted d-block">{{ $institutionDetails['scope'] }}</small>
                                    @endif
                                    @if($institutionDetails['unit'])
                                        <small class="d-block">{{ $institutionDetails['unit'] }}@if($institutionDetails['subunit']) / {{ $institutionDetails['subunit'] }}@endif</small>
                                    @endif
                                    @if($institutionDetails['municipality'] || $institutionDetails['province'])
                                        <small class="d-block">{{ $institutionDetails['municipality'] ?? $institutionDetails['province'] }}</small>
                                    @endif
                                    <small class="text-muted" style="font-size: 0.7rem;">
                                        <i class="bx bx-map-pin me-1" style="font-size: 9px;"></i>Domisili 
                                        {{ $p->user->kota ?? $p->kabupaten_kota }}, {{ $p->user->provinsi ?? $p->provinsi }}
                                    </small>
                                </td>

                                <!-- Kolom Kontak (WA) -->
                                <td class="align-top text-center">
                                    @php $phone = $p->user->whatsapp ?? $p->phone; @endphp
                                    @if($phone)
                                        <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $phone) }}" 
                                        target="_blank" 
                                        class="btn btn-xs btn-outline-success rounded-pill px-3 shadow-xs">
                                            <i class="bx bxl-whatsapp me-1"></i> WhatsApp
                                        </a>
                                    @else
                                        <span class="text-light small italic">N/A</span>
                                    @endif
                                </td>

                                <!-- Dokumen kelengkapan untuk dasar approval -->
                                <td class="align-top text-center">
                                    @if($p->has_completed_documents)
                                        <div class="dropdown">
                                            <button type="button" class="btn btn-xs btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                                <i class="bx bx-folder-open me-1"></i>Lihat Dokumen
                                            </button>
                                            <ul class="dropdown-menu">
                                                <li><a class="dropdown-item" target="_blank" href="{{ route('documents.file.view', $p->biodataFile->id) }}"><i class="bx bx-file me-2"></i>Biodata</a></li>
                                                <li><a class="dropdown-item" target="_blank" href="{{ route('documents.file.view', $p->suratTugasFile->id) }}"><i class="bx bx-file me-2"></i>Surat Tugas</a></li>
                                                <li><a class="dropdown-item" target="_blank" href="{{ route('documents.file.view', $p->pasFotoFile->id) }}"><i class="bx bx-image me-2"></i>Pas Foto</a></li>
                                            </ul>
                                        </div>
                                    @else
                                        @if(isset(\App\Models\Training::PROGRAM_SPACES[$training->program_space]))
                                            <span class="text-muted">—</span>
                                        @else
                                            <span class="badge bg-label-danger">Belum Lengkap</span>
                                        @endif
                                    @endif
                                </td>

                                <!-- Kolom Status Approval -->
                                <td class="align-top text-center">
                                    @if($p->registration_status == 'pending')
                                        <span class="badge bg-label-warning animate__animated animate__flash animate__infinite">Pending</span>
                                    @elseif($p->registration_status == 'approved')
                                        <span class="badge bg-label-success shadow-none">Approved</span>
                                    @else
                                        <span class="badge bg-label-danger">Rejected</span>
                                    @endif
                                </td>

                                <!-- Kolom Aksi -->
                                <td class="align-top text-center">
                                    <div class="d-flex justify-content-center gap-1">
                                        @if($p->registration_status == 'pending')
                                            <form action="{{ route('participants.approve', $p->id) }}" method="POST">
                                                @csrf @method('PUT')
                                                <button type="submit" class="btn btn-xs btn-icon btn-success shadow-xs" title="Setujui">
                                                    <i class="bx bx-check"></i>
                                                </button>
                                            </form>
                                            <form action="{{ route('participants.reject', $p->id) }}" method="POST">
                                                @csrf @method('PUT')
                                                <button type="submit" class="btn btn-xs btn-icon btn-danger shadow-xs" title="Tolak">
                                                    <i class="bx bx-x"></i>
                                                </button>
                                            </form>
                                        @endif

                                        <form action="{{ route('participants.destroy', $p->id) }}" method="POST" onsubmit="return confirm('Hapus peserta dari pelatihan ini? Seluruh berkas, presensi, profil alumni, dan hasil evaluasinya pada pelatihan ini akan ikut dihapus. Akun user tidak akan dihapus.')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-icon btn-label-danger border-0" title="Hapus">
                                                <i class="bx bx-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @empty
                        <tr>
                            <td colspan="10" class="text-center py-5">
                                <img src="{{ asset('assets/img/illustrations/empty-box.png') }}" width="100" class="mb-3 opacity-50">
                                <p class="text-muted fw-light">Tidak ada data peserta yang ditemukan.</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination Modern -->
            <div class="card-footer border-top bg-light py-3">
                <div class="d-flex justify-content-center">
                    {{ $participants->appends(request()->query())->links() }}
                </div>
            </div>
        </div>
    </div>

    <!-- Modal tambah peserta dari database user -->
    <div class="modal fade" id="modalAdd" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('participants.store', $training->id) }}" method="POST" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Peserta</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-bold">Cari Nama atau NIP/NIK</label>
                    @if(auth()->user()->role === 'penyelenggara_pelatihan')
                        <input name="participant_identity" type="text" class="form-control" inputmode="numeric" pattern="[0-9]{16}|[0-9]{18}" required aria-label="NIP atau NIK peserta">
                        <p class="form-text mb-0">Masukkan NIP atau NIK akun yang sudah terdaftar di Integral.</p>
                    @else
                    <select name="user_id" id="participant-user-search" class="form-select" required>
                        <option value=""></option>
                        @foreach($availableUsers as $candidate)
                            <option value="{{ $candidate->id }}">
                                {{ $candidate->name }} — {{ $candidate->nip_nik }}{{ $candidate->instansi ? ' · '.$candidate->instansi : '' }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text mt-2">Data peserta diambil otomatis dari database user.</div>
                    @if($availableUsers->isEmpty())
                        <div class="alert alert-info mt-3 mb-0">Semua user participant yang memiliki NIP/NIK sudah terdaftar pada pelatihan ini.</div>
                    @endif
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" @disabled($availableUsers->isEmpty() && auth()->user()->role !== 'penyelenggara_pelatihan')>
                        <i class="bx bx-plus me-1"></i>Tambah Peserta
                    </button>
                </div>
            </form>
        </div>
    </div>
<div class="modal fade" id="modalImportParticipants" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg"><form action="{{route('participants.import',$training->id)}}" method="POST" enctype="multipart/form-data" class="modal-content border-0">@csrf
  <div class="modal-header border-bottom"><div><h5 class="modal-title fw-bold"><i class="bx bx-spreadsheet text-success me-2"></i>Import Peserta Pelatihan</h5><small class="text-muted">Tambahkan peserta sekaligus berdasarkan NIP/NIK.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body p-4"><div class="alert alert-info border-0"><strong>Kolom wajib:</strong> NIP/NIK, nama lengkap, dan instansi.<ul class="mb-0 mt-2 ps-3"><li>Gunakan kolom lingkup, provinsi atau kabupaten/kota instansi, dan unit kerja sesuai petunjuk template.</li><li>Akun yang sudah ada langsung dihubungkan ke pelatihan menggunakan profilnya.</li><li>Akun baru dibuat dengan username NIP/NIK.</li><li>Hasil import memuat password awal akun baru.</li><li>Akun baru wajib mengganti password dan melengkapi profil.</li></ul></div><div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 p-3 rounded bg-light mb-4"><div><strong>Belum memiliki format Excel?</strong><small class="d-block text-muted">Gunakan template resmi agar kolom terbaca.</small></div><a href="{{route('participants.template')}}" class="btn btn-outline-primary text-nowrap"><i class="bx bx-download me-1"></i>Unduh Template</a></div><label class="form-label fw-bold">File Excel peserta</label><input type="file" name="file" class="form-control" accept=".xlsx,.xls" required><div class="form-text">Maksimal 10 MB. Simpan file hasil import karena password awal hanya ditampilkan pada file tersebut.</div></div>
  <div class="modal-footer border-top"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-success"><i class="bx bx-upload me-1"></i>Import & Unduh Hasil</button></div>
 </form></div>
</div>
@endsection

@push('css')
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <style>
        .table-responsive {
            overflow-x: auto !important;
            scrollbar-width: thin;
        }
        .table-responsive::-webkit-scrollbar { height: 8px; }
        .table-responsive::-webkit-scrollbar-thumb { background: #d9dee3; border-radius: 10px; }
        
        .participant-row { transition: all 0.2s ease; }
        .participant-row:hover { background-color: #f8f9ff !important; }
        
        .text-wrap { white-space: normal !important; word-wrap: break-word; }
        .shadow-xs { box-shadow: 0 2px 4px rgba(0,0,0,0.08); }
        
        /* Sneat Label Danger Style */
        .btn-label-danger { background: #ffebee; color: #ff3e1d; }
        .btn-label-danger:hover { background: #ff3e1d; color: #fff; }
    </style>
@endpush

@push('js')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function () {
        $('#participant-user-search').select2({
            theme: 'bootstrap-5',
            dropdownParent: $('#modalAdd'),
            placeholder: 'Ketik nama atau NIP/NIK...',
            allowClear: true,
            width: '100%'
        });
    });

    const selectAllPending = document.getElementById('select-all-pending');
    const participantCheckboxes = Array.from(document.querySelectorAll('.participant-checkbox'));
    const approveSelectedButton = document.getElementById('approve-selected-button');
    const selectedParticipantCount = document.getElementById('selected-participant-count');

    function updateBulkApprovalState() {
        const selectedCount = participantCheckboxes.filter(checkbox => checkbox.checked).length;
        if (approveSelectedButton) approveSelectedButton.disabled = selectedCount === 0;
        if (selectedParticipantCount) selectedParticipantCount.textContent = selectedCount ? `(${selectedCount})` : '';
        if (selectAllPending) {
            selectAllPending.checked = participantCheckboxes.length > 0 && selectedCount === participantCheckboxes.length;
            selectAllPending.indeterminate = selectedCount > 0 && selectedCount < participantCheckboxes.length;
        }
    }

    selectAllPending?.addEventListener('change', function () {
        participantCheckboxes.forEach(checkbox => checkbox.checked = this.checked);
        updateBulkApprovalState();
    });
    participantCheckboxes.forEach(checkbox => checkbox.addEventListener('change', updateBulkApprovalState));
    approveSelectedButton?.addEventListener('click', async function (event) {
        event.preventDefault();
        const selectedCount = participantCheckboxes.filter(checkbox => checkbox.checked).length;
        if (selectedCount && await window.IntegralConfirm.ask(`Setujui ${selectedCount} peserta yang dipilih?`)) {
            document.getElementById('bulk-approve-form')?.requestSubmit(approveSelectedButton);
        }
    });
    updateBulkApprovalState();

    /**
     * Fungsi Copy NIP ke Clipboard
     */
    function copyToClipboard(text, btn) {
        navigator.clipboard.writeText(text).then(() => {
            const originalIcon = btn.innerHTML;
            btn.innerHTML = '<i class="bx bx-check text-success"></i>';
            setTimeout(() => {
                btn.innerHTML = originalIcon;
            }, 2000);
        });
    }
</script>
@endpush
