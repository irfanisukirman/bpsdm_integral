@php
    $subunits = $children->get($unit->id, collect());
    $expanded = in_array($unit->id, $openIds, true);
@endphp
<div class="unit-tree-row">
    <div class="unit-tree-label">
        @if($subunits->isNotEmpty())
            <button type="button" class="btn btn-sm btn-outline-secondary unit-tree-toggle" data-bs-toggle="collapse" data-bs-target="#unit-children-{{ $unit->id }}" aria-controls="unit-children-{{ $unit->id }}" aria-expanded="{{ $expanded ? 'true' : 'false' }}" aria-label="Tampilkan atau sembunyikan subunit {{ $unit->name }}"><i class="bx bx-chevron-right fs-5" aria-hidden="true"></i></button>
        @else
            <span class="unit-tree-toggle text-muted"><i class="bx bx-folder" aria-hidden="true"></i></span>
        @endif
        <div class="text-break flex-grow-1">
            <span class="fw-semibold">{{ $unit->name }}</span>
            <span class="small text-muted d-block">{{ $subunits->count() }} subunit</span>
        </div>
        <span class="badge bg-label-{{ $unit->is_active ? 'success' : 'secondary' }}">{{ $unit->is_active ? 'Aktif' : 'Nonaktif' }}</span>
    </div>
    <div class="unit-tree-actions">
        <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#unitModal"
            data-unit-action="{{ route('workforce-masters.units.subunit.store', $unit) }}" data-subunit="1"
            data-unit-parent-name="{{ $unit->path($units) }}" title="Tambah subunit"><i class="bx bx-plus me-1"></i>Subunit</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#unitModal"
            data-unit-action="{{ route('workforce-masters.units.update', $unit) }}" data-unit-id="{{ $unit->id }}"
            data-unit-name="{{ $unit->name }}" data-unit-parent-name="{{ $units->get($unit->parent_id)?->path($units) ?? $institution->name }}"
            data-unit-active="{{ (int) $unit->is_active }}" title="Edit unit"><i class="bx bx-edit"></i></button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteUnitModal"
            data-action="{{ route('workforce-masters.units.destroy', $unit) }}" data-name="{{ $unit->name }}" title="Hapus unit"><i class="bx bx-trash"></i></button>
    </div>
</div>
@if($subunits->isNotEmpty())
    <div id="unit-children-{{ $unit->id }}" class="collapse {{ $expanded ? 'show' : '' }} unit-tree-children">
        @foreach($subunits as $child)
            @include('workforce-masters.unit-node', ['unit' => $child])
        @endforeach
    </div>
@endif
