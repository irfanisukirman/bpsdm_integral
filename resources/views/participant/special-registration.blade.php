@extends('layouts.master')
@section('title', 'Pendaftaran '.$training->nama_pelatihan)
@section('content')
<div class="container-xxl container-p-y">
    <section class="card mx-auto" style="max-width: 36rem">
        <div class="card-body p-4">
            <a class="small" href="{{ route('participant.dashboard') }}#pelatihan-aktif"><i class="bx bx-arrow-back me-1"></i>Kembali ke Pelatihan Saya</a>
            <div class="mt-3 mb-2"><span class="badge bg-label-success">Blended Learning</span> <span class="badge bg-label-secondary">Khusus</span></div>
            <h4 class="fw-bold">{{ $training->nama_pelatihan }}</h4>
            @if($training->special_audience)
                <p class="small text-muted">Sasaran peserta {{ \App\Models\Training::SPECIAL_AUDIENCES[$training->special_audience] }}</p>
            @endif
            @if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            @if($enrollment?->registration_status === 'pending')
                <div class="alert alert-warning mb-0">Pendaftaran Anda sedang menunggu persetujuan pengelola.</div>
            @elseif($training->registrationPeriodStatus() !== 'open')
                <div class="alert alert-warning mb-0" role="status">{{ $training->registrationPeriodMessage() }}</div>
            @else
                <form method="POST" enctype="multipart/form-data" action="{{ route('participant.special-registration.store', $training) }}">
                    @csrf
                    <label for="invitationCode" class="form-label fw-semibold">Token Undangan</label>
                    <input id="invitationCode" type="text" name="invitation_code" class="form-control form-control-lg text-center"
                           maxlength="6" required autocomplete="off" placeholder="Masukkan token dari pengelola" style="text-transform: uppercase">
                    @include('participant.special-registration-fields')
                    <button class="btn btn-primary w-100 mt-4"><i class="bx bx-key me-1"></i>Verifikasi &amp; Daftar</button>
                </form>
            @endif
        </div>
    </section>
</div>
@endsection
