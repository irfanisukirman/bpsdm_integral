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
                            <label for="organizerColor" class="form-label">Warna portal</label>
                            <input id="organizerColor" type="color" name="brand_color" class="form-control form-control-color"
                                value="{{ old('brand_color', $organizer?->brand_color ?? '#005A3A') }}">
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
                    @if(auth()->user()->role === 'superadmin')
                        <div class="border rounded p-3 mb-3">
                            <label for="organizerParticipantScope" class="form-label fw-semibold">Lingkup peserta ASN</label>
                            @php
                                $selectedScope = old('participant_scope', $organizer?->directoryScope());
                            @endphp
                            <select id="organizerParticipantScope" name="participant_scope" class="form-select">
                                <option value="">Belum ditetapkan</option>
                                <option value="province" @selected($selectedScope === 'province')>Perangkat Daerah Provinsi</option>
                                <option value="municipality" @selected($selectedScope === 'municipality')>Pemerintah Kabupaten/Kota</option>
                            </select>
                            <div data-organizer-scope="province" class="mt-3" @if($selectedScope !== 'province') hidden @endif>
                                <label class="form-label" for="organizerInstitution">Perangkat daerah</label>
                                <select id="organizerInstitution" name="institution_id" class="form-select">
                                    <option value="">Pilih perangkat daerah</option>
                                    @foreach($institutions as $institution)
                                        <option value="{{ $institution->id }}" @selected((string) old('institution_id', $organizer?->institution_id) === (string) $institution->id)>{{ $institution->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div data-organizer-scope="municipality" class="mt-3" @if($selectedScope !== 'municipality') hidden @endif>
                                <label class="form-label" for="organizerMunicipality">Kabupaten/kota</label>
                                <select id="organizerMunicipality" name="institution_municipality_id" class="form-select">
                                    <option value="">Pilih kabupaten/kota</option>
                                    @foreach($municipalities as $municipality)
                                        <option value="{{ $municipality->id }}" @selected((string) old('institution_municipality_id', $organizer?->institution_municipality_id) === (string) $municipality->id)>{{ $municipality->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <small class="form-text">Kelola User menampilkan peserta ASN sesuai instansi kerja yang mereka pilih di profil.</small>
                        </div>
                        <div class="form-check form-switch mb-2">
                            <input type="hidden" name="portal_active" value="0">
                            <input type="checkbox" class="form-check-input" id="portalActive" name="portal_active" value="1" @checked(old('portal_active', $organizer?->portal_active))>
                            <label class="form-check-label" for="portalActive">Aktifkan Portal Penyelenggara</label>
                        </div>
                        <div class="form-check form-switch">
                            <input type="hidden" name="show_collaboration_card" value="0">
                            <input type="checkbox" class="form-check-input" id="collaborationCard" name="show_collaboration_card" value="1" @checked(old('show_collaboration_card', $organizer?->show_collaboration_card))>
                            <label class="form-check-label" for="collaborationCard">Tampilkan di Kolaborasi</label>
                        </div>
                    @endif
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
                <thead><tr><th scope="col">Penyelenggara</th><th scope="col">Jenis</th><th scope="col">Portal</th><th scope="col">Lingkup Peserta</th><th scope="col">Aksi</th></tr></thead>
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
                            <td>
                                <span class="badge bg-label-{{ $item->portal_active ? 'success' : 'secondary' }}">{{ $item->portal_active ? 'Aktif' : 'Nonaktif' }}</span>
                                @if($item->portal_active && $item->show_collaboration_card)<div class="small text-muted mt-1">Tampil di Kolaborasi</div>@endif
                            </td>
                            <td>{{ $item->directoryScopeName() ?? 'Belum ditetapkan' }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if(auth()->user()->role === 'superadmin' || (!$item->portal_active && !$item->trainings_exists && !$item->users_exists))
                                        <a href="{{ route('learning-organizers.edit', $item) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                                    @endif
                                    @if($item->portal_active)<a class="btn btn-sm btn-outline-success" href="{{ route('organizer.portal', $item->portal_slug) }}">Buka Portal</a>@endif
                                    @if(auth()->user()->role === 'superadmin')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('learning-organizers.accounts', $item) }}">Kelola Akun</a>
                                    @endif
                                    @if(auth()->user()->role === 'superadmin' || (!$item->portal_active && !$item->trainings_exists && !$item->users_exists))
                                    <form method="POST"  action="{{ route('learning-organizers.destroy', $item) }}" onsubmit="return confirm('Hapus penyelenggara dan logo ini?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada penyelenggara.</td></tr>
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
        const scope = dialog.querySelector('#organizerParticipantScope');
        if (scope) {
            const syncScope = () => {
                dialog.querySelectorAll('[data-organizer-scope]').forEach(group => {
                    const selected = group.dataset.organizerScope === scope.value;
                    group.hidden = !selected;
                    const field = group.querySelector('select');
                    field.disabled = !selected;
                    field.required = selected;
                });
            };
            scope.addEventListener('change', syncScope);
            syncScope();
        }
        dialog.addEventListener('shown.bs.modal', () => document.getElementById('organizerName').focus());
        @if($organizer || $errors->any() || request()->boolean('tambah'))
            bootstrap.Modal.getOrCreateInstance(dialog).show();
        @endif
    });
</script>
@endpush
