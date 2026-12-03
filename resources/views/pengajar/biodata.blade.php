@extends('layouts.master')

@section('title', 'Biodata Narasumber')

@section('content')
<div class="container-xxl container-p-y">
    <h4 class="fw-bold mb-3">Biodata Narasumber</h4>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <form method="POST" enctype="multipart/form-data" action="{{ route('pengajar.biodata.save') }}">
        @csrf
        @method('PUT')
        <div class="row g-3">
            <div class="col-lg-6">
                <section class="card h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Data Administrasi</h5>
                        @foreach(['npwp' => 'Nomor NPWP', 'nomor_rekening' => 'Nomor Rekening', 'nama_bank' => 'Nama Bank', 'nama_rekening' => 'Rekening Atas Nama'] as $field => $label)
                            <div class="mb-3">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $profile?->{$field}) }}">
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>
            <div class="col-lg-6">
                <section class="card h-100">
                    <div class="card-body">
                        <h5 class="mb-3">Pengalaman dan Sertifikasi</h5>
                        @foreach(['pengalaman_mengajar' => 'Pengalaman Mengajar', 'riwayat_sertifikasi' => 'Riwayat Sertifikasi'] as $field => $label)
                            <div class="mb-3">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <textarea class="form-control" id="{{ $field }}" name="{{ $field }}" rows="4" maxlength="5000">{{ old($field, $profile?->{$field}) }}</textarea>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>
            <div class="col-12">
                <section class="card">
                    <div class="card-body">
                        <h5 class="mb-1">Kelengkapan Dokumen</h5>
                        <p class="text-muted small">Unggah sekali untuk semua pelatihan yang Anda ampu. Gunakan PDF maksimal 5 MB per berkas.</p>
                        <div class="row g-3">
                            @foreach(['file_cv' => ['CV Pengajar', 'cv_path'], 'file_sertifikat' => ['Sertifikat ToT Pengajar', 'sertifikat_path']] as $field => [$label, $column])
                                <div class="col-md-6">
                                    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                    <input type="file" class="form-control" id="{{ $field }}" name="{{ $field }}" accept=".pdf,application/pdf">
                                    @include('pengajar.partials.file_status', ['path' => $profile?->{$column}, 'label' => $label])
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Simpan Biodata</button>
    </form>
</div>
@endsection
