@php
    $externalLabel = $externalKind === 'ministry' ? 'Kementerian' : 'Provinsi Luar Jawa Barat';
@endphp
<section class="col-12">
    <div class="card shadow-sm border-0">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0">Daftar {{ $externalLabel }} <span class="badge bg-label-secondary">{{ $externalOptions->count() }}</span></h5>
            <button class="btn btn-success btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#externalOptionModal"
                data-action="{{ route('workforce-masters.external.store', $externalKind) }}"><i class="bx bx-plus me-1"></i>Tambah {{ $externalKind === 'ministry' ? 'Kementerian' : 'Provinsi' }}</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Nama {{ $externalLabel }}</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                    @forelse($externalOptions as $option)
                        <tr>
                            <td class="fw-semibold text-break">{{ $option->name }}</td>
                            <td><span class="badge bg-label-{{ $option->is_active ? 'success' : 'secondary' }}">{{ $option->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td>
                                <div class="d-flex flex-wrap justify-content-end gap-1">
                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#externalOptionModal"
                                        data-action="{{ route('workforce-masters.external.update', $option) }}" data-name="{{ $option->name }}" data-active="{{ (int) $option->is_active }}"><i class="bx bx-edit me-1"></i>Edit</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-master" data-bs-toggle="modal" data-bs-target="#deleteModal"
                                        data-action="{{ route('workforce-masters.external.destroy', $option) }}" data-name="{{ $option->name }}" data-type="{{ $externalLabel }}"><i class="bx bx-trash me-1"></i>Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">Belum ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
<div class="modal fade" id="externalOptionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST">
            @csrf
            <input type="hidden" name="_method" value="PUT" disabled>
            <div class="modal-header">
                <h5 class="modal-title" data-title>{{ $externalLabel }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="externalName">Nama {{ $externalLabel }}</label>
                <input class="form-control" id="externalName" name="name" maxlength="255" required>
                <div class="mt-3" data-status>
                    <label class="form-label" for="externalActive">Status</label>
                    <select id="externalActive" name="is_active" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-success">Simpan</button></div>
        </form>
    </div>
</div>
@push('js')
<script>
    document.getElementById('externalOptionModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        const modal = event.currentTarget;
        const form = modal.querySelector('form');
        const editing = button.dataset.name !== undefined;
        form.action = button.dataset.action;
        form.elements._method.disabled = !editing;
        form.elements.name.value = button.dataset.name || '';
        form.elements.is_active.value = button.dataset.active || '1';
        form.elements.is_active.disabled = !editing;
        modal.querySelector('[data-status]').hidden = !editing;
        modal.querySelector('[data-title]').textContent = (editing ? 'Edit ' : 'Tambah ') + @js($externalLabel);
    });
</script>
@endpush
