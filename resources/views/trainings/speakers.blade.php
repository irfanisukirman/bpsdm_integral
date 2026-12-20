@extends('layouts.master')

@section('title', 'Daftar Pengajar / Narasumber')

@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('trainings.manage', $training) }}" class="btn btn-outline-secondary btn-sm mb-3">
        <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Kelola Pelatihan
    </a>
    <h4 class="fw-bold mb-1">Daftar Pengajar / Narasumber</h4>
    <p class="text-muted mb-4">{{ $training->nama_pelatihan }}</p>

    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    @foreach($speakers as $speaker)
        @php($available = collect($speaker['files'])->where('available', true)->count())
        <section class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h5 class="mb-1">{{ $speaker['teacher']->name }}</h5>
                        <p class="mb-0 text-muted">{{ $speaker['biodata']['Instansi'] }} · {{ $available }} dari {{ count($speaker['files']) }} berkas tersedia</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#speakerUpload-{{ $speaker['teacher']->id }}">
                            <i class="bx bx-upload me-1" aria-hidden="true"></i>Unggah Kelengkapan
                        </button>
                    <a href="{{ route('trainings.speakers.download', [$training, $speaker['teacher']]) }}" class="btn btn-outline-primary">
                        <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Kelengkapan (ZIP)
                    </a>
                    </div>
                </div>
                <details class="mt-3">
                    <summary class="fw-semibold text-primary">Lihat Biodata dan Berkas</summary>
                    <dl class="row mt-3">
                        @foreach($speaker['biodata'] as $label => $value)
                            <dt class="col-sm-4 col-lg-3">{{ $label }}</dt>
                            <dd class="col-sm-8 col-lg-9 text-break" style="white-space: pre-line">{{ $value }}</dd>
                        @endforeach
                    </dl>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th scope="col">Bagian</th><th scope="col">Berkas</th><th scope="col" class="text-center">Unduh</th></tr></thead>
                            <tbody>
                                @foreach($speaker['files'] as $key => $file)
                                    <tr>
                                        <td>{{ $file['section'] }}</td>
                                        <td>{{ $file['label'] }}</td>
                                        <td class="text-center">
                                            @if($file['available'])
                                                <a href="{{ route('trainings.speakers.file', [$training, $speaker['teacher'], $key]) }}"
                                                   class="btn btn-sm btn-icon btn-outline-primary" title="Unduh {{ $file['label'] }}" aria-label="Unduh {{ $file['label'] }}">
                                                    <i class="bx bx-download" aria-hidden="true"></i>
                                                </a>
                                            @else
                                                <span class="text-muted" title="Belum tersedia" aria-label="Belum tersedia">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </section>
        <div class="modal fade" id="speakerUpload-{{ $speaker['teacher']->id }}" tabindex="-1" aria-labelledby="speakerUploadTitle-{{ $speaker['teacher']->id }}" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="speakerUploadTitle-{{ $speaker['teacher']->id }}">Unggah Kelengkapan</h5>
                            <p class="text-muted mb-0">{{ $speaker['teacher']->name }}</p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST" enctype="multipart/form-data" action="{{ route('trainings.speakers.upload', [$training, $speaker['teacher']]) }}" class="border rounded p-3 mb-3">
                            @csrf
                            <h6>Dokumen Narasumber</h6>
                            <p class="small text-muted">Pilih berkas yang ingin ditambahkan atau diganti. Dokumen ini juga tersedia di pelatihan lain narasumber.</p>
                            @foreach(['file_cv' => 'CV', 'file_sertifikat' => 'Sertifikat ToT', 'file_surat_tugas' => 'Surat Tugas'] as $field => $label)
                                <label class="form-label d-block">{{ $label }} (PDF, maks. 5 MB)
                                    <input type="file" name="{{ $field }}" class="form-control mt-1" accept=".pdf,application/pdf">
                                </label>
                            @endforeach
                            <div><button class="btn btn-primary btn-sm">Simpan Dokumen Narasumber</button></div>
                        </form>
                        <h6 class="mb-2">Dokumen per Sesi</h6>
                        @foreach($speaker['sessions'] as $session)
                            <details class="border rounded p-3 mb-2">
                                <summary class="fw-semibold">{{ $session->activity }} &middot; {{ $session->date }}</summary>
                                <form method="POST" enctype="multipart/form-data" action="{{ route('trainings.speakers.session.upload', [$training, $speaker['teacher'], $session]) }}" class="mt-3">
                                    @csrf
                                    @foreach([
                                        'bahan_ajar' => ['Bahan Ajar (maks. 20 MB)', '.pdf,.ppt,.pptx,.doc,.docx,.xls,.xlsx'],
                                        'rbpmp_rp' => ['RBPMP/RP (maks. 10 MB)', '.pdf,.doc,.docx'],
                                        'bukti_mengajar' => ['Bukti Mengajar (maks. 10 MB)', '.pdf,.jpg,.jpeg,.png'],
                                    ] as $field => [$label, $accept])
                                        <label class="form-label d-block">{{ $label }}
                                            <input type="file" name="{{ $field }}" class="form-control mt-1" accept="{{ $accept }}">
                                        </label>
                                    @endforeach
                                    <button class="btn btn-primary btn-sm mt-2">Simpan Dokumen Sesi</button>
                                </form>
                            </details>
                        @endforeach
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button></div>
                </div>
            </div>
        </div>
    @endforeach

    @if($manualSpeakers->isNotEmpty())
        <section class="card">
            <div class="card-body">
                <h5>Pengajar tanpa akun terhubung</h5>
                <ul class="mb-0">
                    @foreach($manualSpeakers as $name => $sessions)
                        <li>{{ $name }} · {{ $sessions->count() }} sesi</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @elseif($speakers->isEmpty())
        <div class="alert alert-info">Belum ada pengajar atau narasumber di jadwal pelatihan ini.</div>
    @endif
</div>
@endsection
