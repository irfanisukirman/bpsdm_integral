@extends('layouts.master')

@section('title', 'Kelola Penyelenggara')

@section('content')
<div class="container-xxl container-p-y">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <p class="text-muted small mb-1">Pembelajaran Mandiri dan Micro Teaching</p>
            <h4 class="fw-bold mb-0">Kelola Penyelenggara</h4>
        </div>
        @if($organizer)
            <a href="{{ route('learning-organizers.index', ['tambah' => 1]) }}" class="btn btn-success"><i class="bx bx-plus me-1"></i>Tambah Penyelenggara</a>
        @else
            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#organizerModal"><i class="bx bx-plus me-1"></i>Tambah Penyelenggara</button>
        @endif
    </div>
    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    <div class="modal fade" id="organizerModal" tabindex="-1" aria-labelledby="organizerModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" enctype="multipart/form-data" action="{{ $organizer ? route('learning-organizers.update', $organizer) : route('learning-organizers.store') }}">
                @csrf
                @if($organizer) @method('PUT') @endif
                <div class="modal-header">
                    <h5 class="modal-title" id="organizerModalTitle">{{ $organizer ? 'Edit Penyelenggara' : 'Tambah Penyelenggara' }}</h5>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if($errors->any())
                        <div class="alert alert-danger" role="alert">
                            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="organizerName" class="form-label">Nama Penyelenggara</label>
                        <input id="organizerName" class="form-control" name="name" value="{{ old('name', $organizer?->name) }}" maxlength="255" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="organizerType" class="form-label">Jenis</label>
                            <select id="organizerType" name="type" class="form-select" required>
                                <option value="" disabled @selected(!old('type', $organizer?->type))>Pilih jenis</option>
                                @foreach(\App\Models\LearningOrganizer::TYPES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('type', $organizer?->type) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label for="organizerPlatform" class="form-label">Platform</label>
                            <select id="organizerPlatform" name="platform" class="form-select" required>
                                <option value="" disabled @selected(!old('platform', $organizer?->platform))>Pilih platform</option>
                                @foreach(\App\Models\Training::PROGRAM_SPACES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('platform', $organizer?->platform) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="organizerLogo" class="form-label">Logo</label>
                        @if($organizer?->logo_path)
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($organizer->logo_path) }}" alt="Logo saat ini" width="48" height="48" class="d-block mb-2 rounded border" style="object-fit: contain;">
                        @endif
                        <input id="organizerLogo" type="file" name="logo" class="form-control" accept="image/jpeg,image/png,image/webp">
                        <div class="form-text">Opsional. JPG, PNG, atau WebP, maksimal 2 MB.</div>
                    </div>
                    <div class="mb-3">
                        <label for="organizerDescription" class="form-label">Deskripsi</label>
                        <textarea id="organizerDescription" name="description" class="form-control" rows="4" maxlength="5000">{{ old('description', $organizer?->description) }}</textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    @if($organizer)
                        <a href="{{ route('learning-organizers.index') }}" class="btn btn-outline-secondary">Batal</a>
                    @else
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    @endif
                    <button class="btn btn-success"><i class="bx bx-save me-1"></i>{{ $organizer ? 'Simpan Perubahan' : 'Simpan Penyelenggara' }}</button>
                </div>
            </form>
        </div>
    </div>
    <section class="card border-0 shadow-sm">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="fw-bold mb-0">Daftar Penyelenggara</h5>
            <span class="small text-muted">{{ $organizers->total() }} penyelenggara</span>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th scope="col">Penyelenggara</th><th scope="col">Jenis</th><th scope="col">Platform</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                    @forelse($organizers as $item)
                        <tr>
                            <th scope="row">
                                <div class="d-flex align-items-start gap-3">
                                    @if($item->logo_path)
                                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($item->logo_path) }}" alt="" width="40" height="40" class="rounded border flex-shrink-0" style="object-fit: contain;">
                                    @else
                                        <span class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-success"><i class="bx bx-buildings" aria-hidden="true"></i></span></span>
                                    @endif
                                    <div class="text-break">
                                        {{ $item->name }}
                                        @if($item->description)
                                            <small class="d-block text-muted fw-normal text-wrap">{{ $item->description }}</small>
                                        @endif
                                    </div>
                                </div>
                            </th>
                            <td>{{ \App\Models\LearningOrganizer::TYPES[$item->type] }}</td>
                            <td><span class="badge bg-label-success">{{ \App\Models\Training::PROGRAM_SPACES[$item->platform] }}</span></td>
                            <td>
                                <div class="d-flex gap-2">
                                    <a href="{{ route('learning-organizers.edit', $item) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                    <form method="POST" action="{{ route('learning-organizers.destroy', $item) }}" onsubmit="return confirm('Hapus penyelenggara dan logo ini?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada penyelenggara.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($organizers->hasPages())<div class="card-footer">{{ $organizers->links() }}</div>@endif
    </section>
</div>
@endsection

@push('js')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const dialog = document.getElementById('organizerModal');
        dialog.addEventListener('shown.bs.modal', () => document.getElementById('organizerName').focus());
        @if($organizer || $errors->any() || request()->boolean('tambah'))
            bootstrap.Modal.getOrCreateInstance(dialog).show();
        @endif
    });
</script>
@endpush
