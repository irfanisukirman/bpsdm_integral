@extends('layouts.master')

@section('content')
<h4 class="fw-bold py-3 mb-4">
    <a class="text-muted fw-light" href="{{ route(\App\Models\Training::programListRoute($programSpace)) }}">{{ \App\Models\Training::PROGRAM_SPACES[$programSpace] ?? 'Pelatihan' }}</a> / Tambah Pelatihan @unless($programSpace){{ $model === 'blended' ? 'Blended Learning' : 'Standar' }}@endunless
</h4>

<form action="{{ route('trainings.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="model" value="{{ $model }}">
    @if($programSpace)<input type="hidden" name="program_space" value="{{ $programSpace }}">@endif
    
    <div class="row">
        <!-- Panel Kiri: Data Umum -->
        <div class="col-md-12 col-lg-7">
            <div class="card mb-4">
                <h5 class="card-header">Informasi Umum</h5>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Nama Pelatihan</label>
                        <input type="text" name="nama_pelatihan" class="form-control" placeholder="Masukkan nama pelatihan..." required>
                    </div>
                    <div class="mb-3">
                        <label for="trainingThumbnail" class="form-label">Thumbnail Pelatihan <span class="text-muted">(opsional)</span></label>
                        <input id="trainingThumbnail" type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp"
                               class="form-control @error('thumbnail') is-invalid @enderror">
                        <div class="form-text">Disarankan 1280 &times; 720 piksel (16:9). JPG, PNG, atau WebP, maksimal 2 MB.</div>
                        @error('thumbnail')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Penyelenggara Pelatihan</label>
                        @if(auth()->user()->role === 'penyelenggara_pelatihan')
                            <input type="text" class="form-control bg-light" value="{{ auth()->user()->learningOrganizer?->name }}" readonly>
                        @elseif(auth()->user()->role === 'admin_bidang')
                            <input type="hidden" name="bidang" value="{{ auth()->user()->bidang }}">
                            <input type="text" class="form-control bg-light" value="{{ auth()->user()->bidang }}" readonly>
                            <div class="form-text">Penyelenggara mengikuti bidang pada akun Anda.</div>
                        @else
                            <select name="bidang" class="form-select" required>
                                @foreach(\App\Models\Bidang::names() as $bidang)
                                <option value="{{ $bidang }}" @selected(old('bidang')===$bidang)>{{ $bidang }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>

                    @unless($programSpace)
                    <div class="mb-3">
                        <label class="form-label fw-bold text-primary">PROGRAM EVALUASI L3 & L4</label>
                        <select name="program_evaluasi" class="form-select border-primary" required>
                            @foreach(['Teknis', 'LATSAR', 'PKP', 'PKA', 'PKN'] as $program)
                                <option value="{{ $program }}" @selected(old('program_evaluasi', 'Teknis') === $program)>{{ $program }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Pilih kelompok pertanyaan Evaluasi L3 & L4 yang sesuai dengan program pelatihan.</div>
                    </div>
                    @endunless

                    @if($model === 'standar')
                    <!-- KHUSUS STANDAR: Pilih Metode Langsung -->
                    <div class="mb-3">
                        <label class="form-label fw-bold text-primary">{{ $programSpace ? 'Jenis Pembelajaran' : 'METODE PELATIHAN' }}</label>
                        <select name="metode" class="form-select border-primary" required>
                            @if($programSpace)
                                @foreach(\App\Models\Training::PROGRAM_SPACE_METHODS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('metode') === $value)>{{ $label }}</option>
                                @endforeach
                            @else
                                <option value="klasikal">Klasikal (Tatap Muka / Full Offline)</option>
                                <option value="full learning">Full Learning (Daring / Full Online)</option>
                            @endif
                        </select>
                        @unless($programSpace)<div class="form-text text-muted">Metode ini akan menentukan set pertanyaan monitoring & evaluasi yang muncul.</div>@endunless
                    </div>
                    @endif

                    @include('trainings.partials.cooperation-funding', ['training' => null])
                    @unless($programSpace) @include('trainings.partials.special-audience', ['training' => null]) @endunless
                    @if($programSpace) @include('trainings.partials.program-registration-settings', ['training' => null]) @endif
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Angkatan</label>
                            <input type="text" name="angkatan" class="form-control" placeholder="I / 2024">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Jumlah Peserta</label>
                            <input type="number" name="jumlah_peserta" class="form-control" placeholder="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Total JP</label>
                            <input type="number" name="jp" class="form-control" placeholder="0">
                        </div>
                    </div>
                </div>
            </div>

            @if($model === 'blended')
            <!-- KHUSUS BLENDED: PENGATURAN TAHAPAN DINAMIS -->
            <div class="card mb-4 border-start border-primary border-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 text-primary fw-bold"><i class="bx bx-layer me-2"></i>PENGATURAN TAHAPAN JADWAL</h5>
                    <button type="button" class="btn btn-primary btn-sm" id="add-stage">
                        <i class="bx bx-plus me-1"></i> Tambah Tahap
                    </button>
                </div>
                <div class="card-body">
                    <div id="stage-container">
                        <!-- Baris Tahapan Default untuk Blended -->
                        <div class="stage-row border rounded p-3 mb-3 bg-light">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">NAMA TAHAPAN</label>
                                    <input type="text" name="stages[0][nama]" class="form-control" value="Pembelajaran Mandiri" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">METODE</label>
                                    <select name="stages[0][metode]" class="form-select">
                                        <option value="full learning">Full Learning</option>
                                        <option value="blended">Blended</option>
                                        <option value="klasikal">Klasikal</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-bold">MULAI</label>
                                    <input type="date" name="stages[0][mulai]" class="form-control" required>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-bold">AKHIR</label>
                                    <input type="date" name="stages[0][selesai]" class="form-control" required>
                                </div>
                                <div class="col-md-1 text-center">
                                    <button type="button" class="btn btn-outline-danger btn-sm border-0 remove-stage">
                                        <i class="bx bx-trash bx-sm"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endif
        </div>

        <!-- Panel Kanan: Lokasi & Waktu Global -->
        <div class="col-md-12 col-lg-5">
            <div class="card mb-4 border-2 border-primary">
                <h5 class="card-header text-primary">Waktu & Lokasi Global</h5>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Lokasi Pelatihan</label>
                        <input type="text" name="lokasi" class="form-control" placeholder="Contoh: Kampus LAN / Zoom" required>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label text-primary fw-bold small">Tanggal Mulai</label>
                            <input type="date" name="tgl_mulai" class="form-control" required>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label text-danger fw-bold small">Tanggal Selesai</label>
                            <input type="date" name="tgl_selesai" class="form-control" required>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="d-grid mt-2">
                <button type="submit" class="btn btn-lg btn-primary shadow-lg">
                    <i class="bx bx-save me-2"></i>Simpan Data Pelatihan
                </button>
            </div>
        </div>
    </div>
</form>

@if($model === 'blended')
@push('js')
<script>
    $(document).ready(function() {
        let stageCount = 1;
        $('#add-stage').click(function() {
            let html = `
            <div class="stage-row border rounded p-3 mb-3 bg-light animate__animated animate__fadeIn">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">NAMA TAHAPAN</label>
                        <input type="text" name="stages[${stageCount}][nama]" class="form-control" placeholder="Nama Tahapan" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">METODE</label>
                        <select name="stages[${stageCount}][metode]" class="form-select">
                            <option value="full learning">Full Learning</option>
                            <option value="blended">Blended</option>
                            <option value="klasikal">Klasikal</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">MULAI</label>
                        <input type="date" name="stages[${stageCount}][mulai]" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">AKHIR</label>
                        <input type="date" name="stages[${stageCount}][selesai]" class="form-control" required>
                    </div>
                    <div class="col-md-1 text-center">
                        <button type="button" class="btn btn-outline-danger btn-sm border-0 remove-stage">
                            <i class="bx bx-trash bx-sm"></i>
                        </button>
                    </div>
                </div>
            </div>`;
            $('#stage-container').append(html);
            stageCount++;
        });

        $(document).on('click', '.remove-stage', function() {
            $(this).closest('.stage-row').remove();
        });
    });
</script>
@endpush
@endif
@endsection
