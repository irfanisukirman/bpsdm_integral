@extends('layouts.master')
@section('title', 'Akun Penyelenggara')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('learning-organizers.index') }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kelola Penyelenggara</a>
    <h1 class="h4 fw-bold mt-2 mb-1">Akun Penyelenggara</h1>
    <p class="text-muted">{{ $organizer->name }}</p>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="card mb-4">
        <div class="card-body">
            <h2 class="h6 fw-bold">Tambah dari Daftar User</h2>
            <form method="GET" class="input-group" style="max-width: 36rem">
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Cari nama atau username" aria-label="Cari nama atau username">
                <button class="btn btn-outline-primary">Cari</button>
            </form>
            @if($search !== '')
                <form method="POST" action="{{ route('learning-organizers.accounts.store', $organizer) }}" class="d-flex flex-wrap gap-2 mt-3">
                    @csrf
                    <select class="form-select w-auto" name="user_id" aria-label="Akun pengguna" required>
                        <option value="">Pilih akun</option>
                        @foreach($candidates as $candidate)
                            <option value="{{ $candidate->id }}">{{ $candidate->name }} &middot; {{ $candidate->username }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary" @disabled($candidates->isEmpty())>Berikan Peran</button>
                </form>
                @if($candidates->isEmpty())<p class="text-muted small mt-2 mb-0">Tidak ada akun yang cocok dan belum terhubung ke penyelenggara.</p>@endif
            @endif
        </div>
    </div>

    <section class="card">
        <div class="card-header"><h2 class="h6 fw-bold mb-0">Akun yang Terhubung</h2></div>
        <ul class="list-group list-group-flush">
            @forelse($members as $member)
                <li class="list-group-item d-flex align-items-center justify-content-between gap-2">
                    <div><strong>{{ $member->name }}</strong><small class="d-block text-muted">{{ $member->username }}</small></div>
                    <form method="POST" action="{{ route('learning-organizers.accounts.destroy', [$organizer, $member]) }}" onsubmit="return confirm('Lepas akses akun ini dari penyelenggara?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Lepas Akses</button>
                    </form>
                </li>
            @empty
                <li class="list-group-item text-muted">Belum ada akun penyelenggara.</li>
            @endforelse
        </ul>
        @if($members->hasPages())<div class="card-footer">{{ $members->links() }}</div>@endif
    </section>
</div>
@endsection
