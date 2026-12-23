@extends('layouts.master')
@section('title', 'Kelola Unit Kerja')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('workforce-masters.index', ['tab'=>'instansi']) }}" class="btn btn-sm btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali ke Instansi</a>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <div class="card border-0 shadow-sm">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <div class="small text-muted">Kelola Unit Kerja</div>
                <h4 class="mb-1">{{ $institution->name }}</h4>
                <span class="text-muted small">{{ $units->count() }} unit dan subunit</span>
            </div>
            <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#unitModal"
                data-unit-action="{{ route('workforce-masters.units.store', $institution) }}" data-unit-parent-name="{{ $institution->name }}">
                <i class="bx bx-plus me-1"></i>Tambah Unit Kerja
            </button>
        </div>
        <div class="card-body pt-0">
            <div class="unit-tree-root d-flex align-items-center gap-2 p-3 mb-3 rounded-3">
                <i class="bx bx-buildings fs-4" aria-hidden="true"></i><strong>{{ $institution->name }}</strong>
            </div>
            <div class="unit-tree">
                @forelse($children->get('', collect()) as $unit)
                    @include('workforce-masters.unit-node', ['unit' => $unit])
                @empty
                    <div class="text-center text-muted py-4">Belum ada unit kerja.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="unitModal" tabindex="-1" aria-labelledby="unitModalTitle">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST">
            @csrf
            <input type="hidden" name="_method" value="PUT" disabled>
            <div class="modal-header">
                <h5 class="modal-title" id="unitModalTitle">Tambah Unit Kerja</h5>
                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Induk</label>
                    <div class="unit-tree-root d-flex align-items-center gap-2 rounded p-3"><i class="bx bx-lock-alt"></i><span data-parent-label class="text-break"></span></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="unitName">Nama Unit</label>
                    <input id="unitName" class="form-control" name="name" maxlength="255" required>
                </div>
                <div data-unit-status>
                    <label class="form-label" for="unitActive">Status</label>
                    <select id="unitActive" name="is_active" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-success">Simpan</button></div>
        </form>
    </div>
</div>
<div class="modal fade" id="deleteUnitModal" tabindex="-1" aria-labelledby="deleteUnitTitle">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST">
            @csrf
            @method('DELETE')
            <div class="modal-header"><h5 class="modal-title" id="deleteUnitTitle">Hapus Unit Kerja?</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body">Unit <strong data-delete-name></strong> akan dihapus.</div>
            <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger">Hapus</button></div>
        </form>
    </div>
</div>
@endsection
@push('css')
<style>
    .unit-tree-root { background:rgba(0,132,68,.08); color:var(--integral-text, #215c40); }
    .unit-tree-row { display:flex; flex-wrap:wrap; align-items:center; gap:.6rem; padding:.75rem; border:1px solid var(--integral-border,#e1e9e4); border-radius:9px; margin-bottom:.55rem; }
    .unit-tree-label { display:flex; align-items:center; gap:.55rem; flex:1; min-width:0; }
    .unit-tree-children { border-left:2px solid rgba(0,132,68,.2); margin-left:1rem; padding-left:1rem; }
    .unit-tree-toggle { flex-shrink:0; width:30px; height:30px; display:grid; place-items:center; padding:0; }
    .unit-tree-toggle[aria-expanded="true"] .bx-chevron-right { transform:rotate(90deg); }
    .unit-tree-actions { display:flex; flex-wrap:wrap; align-items:center; gap:.35rem; margin-left:auto; }
    @media(max-width:575px) { .unit-tree-children { margin-left:.4rem; padding-left:.45rem; } .unit-tree-label { flex-basis:100%; } }
</style>
@endpush
@push('js')
<script>
    document.getElementById('unitModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        const modal = event.currentTarget;
        const form = modal.querySelector('form');
        const editing = !!button.dataset.unitId;
        modal.querySelector('.modal-title').textContent = editing ? 'Edit Unit Kerja' : (button.dataset.subunit ? 'Tambah Subunit Kerja' : 'Tambah Unit Kerja');
        form.action = button.dataset.unitAction;
        form.elements._method.disabled = !editing;
        form.elements.name.value = button.dataset.unitName || '';
        form.elements.is_active.value = button.dataset.unitActive || '1';
        form.elements.is_active.disabled = !editing;
        modal.querySelector('[data-unit-status]').hidden = !editing;
        modal.querySelector('[data-parent-label]').textContent = button.dataset.unitParentName;
    });
    document.getElementById('deleteUnitModal').addEventListener('show.bs.modal', event => {
        const modal = event.currentTarget;
        modal.querySelector('form').action = event.relatedTarget.dataset.action;
        modal.querySelector('[data-delete-name]').textContent = event.relatedTarget.dataset.name;
    });
</script>
@endpush
