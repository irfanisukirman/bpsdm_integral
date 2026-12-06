@extends('layouts.auth')

@section('title', 'Verifikasi Sertifikat Pelatihan')

@section('content')
<div class="container py-4">
    <section class="card border-0 shadow-sm mx-auto" style="max-width: 38rem">
        <div class="card-body p-4">
            <span class="badge bg-label-success mb-3">Sertifikat Terverifikasi</span>
            <h1 class="h4 fw-bold mb-2">{{ $certificate->training->nama_pelatihan }}</h1>
            <p class="text-muted">{{ \App\Models\Training::PROGRAM_SPACES[$certificate->training->program_space] }}</p>
            <dl class="mb-0">
                <dt>Nama peserta</dt>
                <dd>{{ $certificate->participant->name }}</dd>
                <dt>Nomor sertifikat</dt>
                <dd>{{ $certificate->certificate_number }}</dd>
                <dt>Tanggal penerbitan</dt>
                <dd>{{ $certificate->sent_at->translatedFormat('d F Y') }}</dd>
            </dl>
            <p class="mt-3 mb-0">Peserta tercatat telah menyelesaikan pembelajaran pada pelatihan ini.</p>
        </div>
    </section>
</div>
@endsection
