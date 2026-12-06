@extends('layouts.master')
@section('title', 'Pendaftaran '.$training->nama_pelatihan)
@section('content')
<div class="container-xxl container-p-y">
    <section class="card mx-auto" style="max-width: 36rem;">
        <div class="card-body p-4">
            <p class="small text-muted mb-1">{{ \App\Models\Training::PROGRAM_SPACES[$training->program_space] }}</p>
            <h4>{{ $training->nama_pelatihan }}</h4>
            @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
            @if($enrollment)
                @if($enrollment->registration_status === 'pending')
                    <div class="alert alert-warning mb-0" role="status">
                        <strong>Menunggu Persetujuan</strong>
                        <div>Pendaftaran Anda sedang menunggu persetujuan pengelola. Ruang belajar dapat dibuka setelah pendaftaran disetujui.</div>
                    </div>
                @else
                    <p class="mb-0">Pendaftaran tidak disetujui. Hubungi pengelola pelatihan.</p>
                @endif
            @elseif($enrollment)
                <p class="mb-0">{{ $enrollment->registration_status === 'pending' ? 'Pendaftaran Anda menunggu persetujuan pengelola.' : 'Pendaftaran tidak disetujui. Hubungi pengelola pelatihan.' }}</p>
            @else
                @if($training->registration_mode === 'approval')
                    <p class="text-muted">Pendaftaran akan diperiksa oleh pengelola.</p>
                @endif
                <form method="POST" action="{{ route('participant.program-registration.store', $token) }}">
                    @csrf
                    @if($training->registration_mode === 'public' && $training->registration_password_hash)
                        <label for="joinPassword" class="form-label">Kata sandi pendaftaran</label>
                        <input type="password" name="password" id="joinPassword" maxlength="72" class="form-control mb-3" required>
                    @endif
                    <button class="btn btn-success">Daftar Pelatihan</button>
                </form>
            @endif
        </div>
    </section>
</div>
@endsection
