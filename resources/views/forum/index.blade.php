@extends('layouts.master')
@section('title', 'Forum Pelatihan')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div><h4 class="fw-bold mb-1">Forum Pelatihan</h4><p class="text-muted mb-0">{{ $training->nama_pelatihan }} &middot; Angkatan {{ $training->angkatan }}</p></div>
    <a class="btn btn-outline-secondary" href="{{ $backUrl }}"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
</div>
<div class="card shadow-sm border-0 overflow-hidden forum-full-page">
    <div class="forum-modal-heading d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
        <strong><i class="bx bx-conversation me-2" aria-hidden="true"></i>Ruang Diskusi</strong>
        <small>Diperbarui otomatis</small>
    </div>
    @include('forum.conversation')
</div>
@endsection
