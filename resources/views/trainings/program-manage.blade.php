@extends('layouts.master')

@section('title', 'Kelola Pelatihan '.$training->nama_pelatihan)

@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route(\App\Models\Training::programListRoute($programSpace)) }}" class="small"><i class="bx bx-arrow-back me-1"></i>Kembali ke {{ \App\Models\Training::PROGRAM_SPACES[$programSpace] }}</a>
    <div class="card mt-3">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <p class="small text-muted mb-1">{{ \App\Models\Training::PROGRAM_SPACES[$programSpace] }}</p>
                    <h4 class="fw-bold mb-0">{{ $training->nama_pelatihan }}</h4>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route($training->classroomRoute('manage'), $training) }}" class="btn btn-success">Kelola Ruang Belajar</a>
                    <a href="{{ route('trainings.edit', $training) }}" class="btn btn-outline-primary"><i class="bx bx-edit me-1"></i>Edit Pelatihan</a>
                </div>
            </div>
            <dl class="row mb-0">
                <dt class="col-sm-4">Bidang penyelenggara</dt><dd class="col-sm-8">{{ $training->bidang }}</dd>
                <dt class="col-sm-4">Angkatan</dt><dd class="col-sm-8">{{ $training->angkatan }}</dd>
                <dt class="col-sm-4">Periode</dt><dd class="col-sm-8">{{ \Carbon\Carbon::parse($training->tgl_mulai)->locale('id')->translatedFormat('d F Y') }} – {{ \Carbon\Carbon::parse($training->tgl_selesai)->locale('id')->translatedFormat('d F Y') }}</dd>
                <dt class="col-sm-4">Jenis pembelajaran dan lokasi</dt><dd class="col-sm-8">{{ \App\Models\Training::PROGRAM_SPACE_METHODS[$training->metode] ?? ucfirst($training->metode) }} · {{ $training->lokasi }}</dd>
                <dt class="col-sm-4">Target peserta dan JP</dt><dd class="col-sm-8">{{ $training->jumlah_peserta }} peserta · {{ $training->jp }} JP</dd>
                <dt class="col-sm-4">Kerjasama</dt><dd class="col-sm-8">{{ $training->kerjasama ?: '—' }}</dd>
                <dt class="col-sm-4">Sumber anggaran</dt><dd class="col-sm-8">{{ $training->sumber_anggaran ?: '—' }}</dd>
            </dl>
            <section class="border rounded p-3 mt-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h6 class="mb-1">Pendaftaran Peserta</h6>
                        <span class="badge bg-label-primary">{{ \App\Models\Training::REGISTRATION_MODES[$training->registration_mode] }}</span>
                        @if($training->registration_password_hash)<span class="small text-muted ms-1">Dilindungi kata sandi</span>@endif
                    </div>
                    <a href="{{ route('trainings.participants', $training) }}" class="btn btn-outline-primary">Kelola Peserta</a>
                </div>
                @if($training->registration_mode !== 'private')
                    <label for="program-registration-link" class="form-label mt-3">Tautan pendaftaran</label>
                    <div class="input-group">
                        <input id="program-registration-link" class="form-control" readonly value="{{ route('participant.program-registration', $training->proper_uid) }}">
                        <button type="button" class="btn btn-outline-success" onclick="const link = document.getElementById('program-registration-link'); link.select(); navigator.clipboard?.writeText(link.value).then(() => this.textContent = 'Tersalin');">Salin Tautan</button>
                    </div>
                @endif
            </section>
            @if($training->stages->isNotEmpty())
                <h6 class="fw-bold mt-3">Tahapan Pelatihan</h6>
                <ul class="mb-0">
                    @foreach($training->stages as $stage)
                        <li>{{ $stage->nama_tahapan }} · {{ ucfirst($stage->metode) }} · {{ $stage->tgl_mulai }} – {{ $stage->tgl_selesai }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
@endsection
