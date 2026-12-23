@extends('layouts.master')
@section('title','Master Kepegawaian')
@section('content')
<div class="container-xxl container-p-y workforce-master">
 <div class="p-4 rounded-4 bg-primary text-white mb-4"><h3 class="text-white fw-bold mb-1">Master Kepegawaian</h3><p class="mb-0 text-white-50">Kelola instansi provinsi, kabupaten/kota, dan status kepegawaian.</p></div>
 @if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
 @if(session('error'))<div class="alert alert-danger">{{session('error')}}</div>@endif
 @if($errors->any())<div class="alert alert-danger">{{$errors->first()}}</div>@endif
 <nav class="nav gap-2 mb-4" aria-label="Kategori Master Kepegawaian">
  @foreach(['kabupaten-kota' => 'Kabupaten/Kota', 'instansi' => 'Instansi', 'status-kepegawaian' => 'Status Kepegawaian'] as $key => $label)
   <a class="btn {{ $tab === $key ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('workforce-masters.index', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
  @endforeach
 </nav>
 <div class="row g-4">
  @if($tab === 'kabupaten-kota')
  <section class="col-12">
   <div class="card border-0 shadow-sm">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
     <h5 class="mb-0">Kabupaten/Kota Jawa Barat <span class="badge bg-label-secondary">{{ $municipalities->count() }}</span></h5>
     <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#municipalityModal"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Kabupaten/Kota</button>
    </div>
    <div class="card-body">
     @foreach($municipalities as $municipality)
      <form method="POST" action="{{ route('workforce-masters.municipalities.update', $municipality) }}" class="row g-2 align-items-center py-2 border-top">
       @csrf
       @method('PUT')
       <div class="col-sm">
        <input name="name" value="{{ $municipality->name }}" class="form-control" aria-label="Nama {{ $municipality->name }}" maxlength="255" required>
       </div>
       <div class="col-auto">
        <select name="is_active" class="form-select" aria-label="Status {{ $municipality->name }}">
         <option value="1" @selected($municipality->is_active)>Aktif</option>
         <option value="0" @selected(!$municipality->is_active)>Nonaktif</option>
        </select>
       </div>
       <div class="col-auto"><button class="btn btn-outline-secondary">Simpan</button></div>
      </form>
     @endforeach
    </div>
   </div>
  </section>
  @elseif($tab === 'instansi')
  <div class="col-12">
   <nav class="nav gap-2" aria-label="Lingkup instansi">
    @foreach(['perangkat-daerah' => 'Perangkat Daerah Jawa Barat', 'kementerian' => 'Kementerian', 'luar-jabar' => 'Luar Jabar'] as $key => $label)
     <a class="btn btn-sm {{ $institutionTab === $key ? 'btn-success' : 'btn-outline-success' }}" href="{{ route('workforce-masters.index', ['tab'=>'instansi','scope'=>$key]) }}" @if($institutionTab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
   </nav>
  </div>
  @if($externalKind)
   @include('workforce-masters.external-options')
  @else
  <section class="col-12"><div class="card border-0 shadow-sm">
   <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3"><div><h5 class="mb-1">Daftar Perangkat Daerah/Instansi <span class="badge bg-label-secondary ms-1">{{ $institutions->count() }}</span></h5><small class="text-muted">Kode dibuat otomatis dari nama instansi.</small></div><div class="master-toolbar"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#importInstitutionModal"><i class="bx bx-upload me-1" aria-hidden="true"></i>Import</button><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#institutionModal"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Instansi</button></div></div>
   <div class="table-responsive"><table class="table table-hover align-middle mb-0 master-table"><thead class="table-light"><tr><th>Instansi</th><th class="master-code-column">Kode Otomatis</th><th class="master-state-column">Status</th><th class="text-end master-actions-cell">Aksi</th></tr></thead><tbody>
   @forelse($institutions as $item)
   <tr><td class="master-entity"><strong>{{ $item->name }}</strong><a class="small d-inline-block mt-1 text-success" href="{{ route('workforce-masters.units.index', $item) }}"><i class="bx bx-sitemap me-1"></i>Kelola Unit Kerja</a>@if($item->is_internal_bpsdm)<span class="badge bg-label-success d-inline-block mt-1">Internal BPSDM</span>@endif</td><td class="master-code"><code>{{ $item->code ?: '-' }}</code></td><td><span class="badge bg-label-{{ $item->is_active?'success':'secondary' }}">{{ $item->is_active?'Aktif':'Nonaktif' }}</span></td>
   <td class="master-actions-cell"><div class="master-row-actions"><button type="button" class="btn btn-sm btn-outline-secondary edit-institution" data-bs-toggle="modal" data-bs-target="#editInstitutionModal" data-action="{{ route('workforce-masters.institutions.update',$item) }}" data-name="{{ $item->name }}" data-active="{{ $item->is_active?1:0 }}" data-internal="{{ $item->is_internal_bpsdm?1:0 }}" data-sort="{{ $item->sort_order }}" aria-label="Edit instansi {{ $item->name }}"><i class="bx bx-edit me-1" aria-hidden="true"></i>Edit</button><button type="button" class="btn btn-sm btn-outline-danger delete-master" data-bs-toggle="modal" data-bs-target="#deleteModal" data-action="{{ route('workforce-masters.institutions.destroy',$item) }}" data-name="{{ $item->name }}" data-type="instansi" aria-label="Hapus instansi {{ $item->name }}"><i class="bx bx-trash me-1" aria-hidden="true"></i>Hapus</button></div></td></tr>
   @empty<tr><td colspan="4" class="text-center text-muted py-4">Belum ada instansi. Gunakan Tambah Instansi atau Import untuk memulai.</td></tr>@endforelse
   </tbody></table></div>
  </div></section>
  @endif
  @else
  <section class="col-12"><div class="card border-0 shadow-sm">
   <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3"><div><h5 class="mb-1">Status Kepegawaian <span class="badge bg-label-secondary ms-1">{{ $statuses->count() }}</span></h5><small class="text-muted">Pilihan aktif muncul di profil pengguna.</small></div><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#statusModal"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Status Kepegawaian</button></div>
   <div class="table-responsive"><table class="table table-hover align-middle mb-0 master-table master-status-table"><thead class="table-light"><tr><th>Status Kepegawaian</th><th class="master-state-column">Status Aktif</th><th class="text-end master-actions-cell">Aksi</th></tr></thead><tbody>
   @forelse($statuses as $item)
   <tr><td class="master-entity"><strong>{{ $item->name }}</strong><small class="d-block text-muted mt-1">{{ $item->code }}</small></td><td><span class="badge bg-label-{{ $item->is_active?'success':'secondary' }}">{{ $item->is_active?'Aktif':'Nonaktif' }}</span></td>
   <td class="master-actions-cell"><div class="master-row-actions"><button type="button" class="btn btn-sm btn-outline-secondary edit-status" data-bs-toggle="modal" data-bs-target="#editStatusModal" data-action="{{ route('workforce-masters.statuses.update',$item) }}" data-name="{{ $item->name }}" data-code="{{ $item->code }}" data-description="{{ $item->description }}" data-active="{{ $item->is_active?1:0 }}" data-sort="{{ $item->sort_order }}" aria-label="Edit status {{ $item->name }}"><i class="bx bx-edit me-1" aria-hidden="true"></i>Edit</button><button type="button" class="btn btn-sm btn-outline-danger delete-master" data-bs-toggle="modal" data-bs-target="#deleteModal" data-action="{{ route('workforce-masters.statuses.destroy',$item) }}" data-name="{{ $item->name }}" data-type="status" aria-label="Hapus status {{ $item->name }}"><i class="bx bx-trash me-1" aria-hidden="true"></i>Hapus</button></div></td></tr>
   @empty<tr><td colspan="3" class="text-center text-muted py-4">Belum ada status kepegawaian.</td></tr>@endforelse
   </tbody></table></div>
  </div></section>
  @endif
 </div>
</div>
<div class="modal fade" id="municipalityModal" aria-labelledby="municipalityModalTitle" tabindex="-1">
 <div class="modal-dialog modal-dialog-centered">
  <form class="modal-content" method="POST" action="{{ route('workforce-masters.municipalities.store') }}">
   @csrf
   <div class="modal-header">
    <h5 id="municipalityModalTitle" class="modal-title">Tambah Kabupaten/Kota</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
   </div>
   <div class="modal-body">
    <label for="municipalityName" class="form-label">Nama Kabupaten/Kota</label>
    <input id="municipalityName" name="name" class="form-control" maxlength="255" required>
   </div>
   <div class="modal-footer"><button class="btn btn-primary">Simpan</button></div>
  </form>
 </div>
</div>
<div class="modal fade" id="institutionModal"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{route('workforce-masters.institutions.store')}}">@csrf<div class="modal-header"><h5>Tambah Instansi</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body row g-3"><div class="col-12"><label>Nama resmi</label><input name="name" class="form-control" required><small class="text-muted">Kode dibuat otomatis oleh sistem.</small></div><div class="col-12 form-check ms-2"><input type="hidden" name="is_internal_bpsdm" value="0"><input class="form-check-input" type="checkbox" name="is_internal_bpsdm" value="1" id="internal"><label for="internal">Instansi internal BPSDM Jabar</label></div></div><div class="modal-footer"><button class="btn btn-primary">Simpan</button></div></form></div></div>
<div class="modal fade" id="importInstitutionModal"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" enctype="multipart/form-data" action="{{route('workforce-masters.institutions.import')}}">@csrf<div class="modal-header"><div><h5 class="mb-0">Import Perangkat Daerah</h5><small class="text-muted">Gunakan template resmi agar kolom dikenali.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body"><div class="alert alert-secondary"><strong>Kolom template:</strong><ul class="mb-0 mt-1"><li>Nama Perangkat Daerah</li><li>Unit Kerja (opsional)</li><li>Subunit Kerja (opsional)</li><li>Status Aktif: Ya/Tidak</li></ul></div><label class="form-label fw-bold">File Excel</label><input type="file" name="file" class="form-control" accept=".xlsx,.xls" required><small class="text-muted">Maksimal 10 MB. Isi satu baris untuk setiap unit atau subunit. Induk yang belum ada dibuat otomatis. Format Excel lama tetap dapat digunakan.</small></div><div class="modal-footer"><a href="{{route('workforce-masters.institutions.template')}}" class="btn btn-outline-success"><i class="bx bx-download"></i> Unduh Template</a><button class="btn btn-primary"><i class="bx bx-upload"></i> Import Data</button></div></form></div></div>
<div class="modal fade" id="statusModal"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{route('workforce-masters.statuses.store')}}">@csrf<div class="modal-header"><h5>Tambah Status</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body row g-3"><div class="col-7"><label>Nama status</label><input name="name" class="form-control" required></div><div class="col-5"><label>Kode</label><input name="code" class="form-control" required></div><div class="col-12"><label>Keterangan</label><textarea name="description" class="form-control"></textarea></div><input type="hidden" name="sort_order" value="0"></div><div class="modal-footer"><button class="btn btn-primary">Simpan</button></div></form></div></div>
<div class="modal fade" id="editInstitutionModal"><div class="modal-dialog modal-dialog-centered"><form id="editInstitutionForm" class="modal-content" method="POST">@csrf @method('PUT')<div class="modal-header"><h5>Edit Instansi</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body row g-3"><div class="col-12"><label class="form-label" for="eiName">Nama resmi instansi</label><input name="name" id="eiName" class="form-control" required><small class="text-muted">Kode diperbarui otomatis mengikuti nama.</small></div><div class="col-6"><label>Status</label><select name="is_active" id="eiActive" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div><div class="col-6"><label>Internal</label><select name="is_internal_bpsdm" id="eiInternal" class="form-select"><option value="0">Tidak</option><option value="1">Ya</option></select></div></div><div class="modal-footer"><button class="btn btn-primary">Perbarui</button></div></form></div></div>
<div class="modal fade" id="editStatusModal"><div class="modal-dialog modal-dialog-centered"><form id="editStatusForm" class="modal-content" method="POST">@csrf @method('PUT')<div class="modal-header"><h5>Edit Status</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body row g-3"><div class="col-7"><label class="form-label" for="esName">Nama status</label><input name="name" id="esName" class="form-control" required></div><div class="col-5"><label class="form-label" for="esCode">Kode</label><input name="code" id="esCode" class="form-control" required></div><div class="col-12"><label class="form-label" for="esDescription">Keterangan</label><textarea name="description" id="esDescription" class="form-control"></textarea></div><div class="col-6"><label class="form-label" for="esActive">Status aktif</label><select name="is_active" id="esActive" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div><div class="col-6"><label class="form-label" for="esSort">Urutan</label><input name="sort_order" id="esSort" type="number" class="form-control"></div></div><div class="modal-footer"><button class="btn btn-primary">Perbarui</button></div></form></div></div>
<div class="modal fade" id="deleteModal"><div class="modal-dialog modal-dialog-centered"><form id="deleteForm" method="POST" class="modal-content">@csrf @method('DELETE')<div class="modal-body text-center p-5"><span class="d-inline-block rounded-circle bg-label-danger p-3"><i class="bx bx-trash fs-2"></i></span><h5 class="fw-bold mt-3">Hapus <span id="deleteType"></span>?</h5><p class="text-muted"><strong id="deleteName"></strong> akan dihapus. Data yang sudah digunakan harus dinonaktifkan agar riwayat tetap aman.</p><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button> <button class="btn btn-danger">Ya, Hapus</button></div></form></div></div>
@endsection
@push('js')<script>document.querySelectorAll('.edit-institution').forEach(b=>b.onclick=()=>{editInstitutionForm.action=b.dataset.action;eiName.value=b.dataset.name;eiActive.value=b.dataset.active;eiInternal.value=b.dataset.internal});document.querySelectorAll('.edit-status').forEach(b=>b.onclick=()=>{editStatusForm.action=b.dataset.action;esName.value=b.dataset.name;esCode.value=b.dataset.code;esDescription.value=b.dataset.description;esActive.value=b.dataset.active;esSort.value=b.dataset.sort});document.querySelectorAll('.delete-master').forEach(b=>b.onclick=()=>{deleteForm.action=b.dataset.action;deleteName.textContent=b.dataset.name;deleteType.textContent=b.dataset.type});</script>@endpush

@push('css')
<style>
.workforce-master .form-control:focus, .workforce-master .form-select:focus, #municipalityModal .form-control:focus, #institutionModal .form-control:focus, #institutionModal .form-check-input:focus, #importInstitutionModal .form-control:focus, #statusModal .form-control:focus, #editInstitutionModal .form-control:focus, #editInstitutionModal .form-select:focus, #editStatusModal .form-control:focus, #editStatusModal .form-select:focus { border-color: #6c757d; box-shadow: none; }
#institutionModal .form-check-input:checked { background-color: var(--integral-brand, #008444); border-color: var(--integral-brand, #008444); }
.master-table{min-width:650px;table-layout:fixed}.master-status-table{min-width:520px}.master-table th,.master-table td{vertical-align:middle;padding:1rem}.master-code-column{width:180px}.master-state-column{width:130px}.master-actions-cell{width:180px;position:sticky;right:0;background:var(--bs-body-bg,#fff);box-shadow:-5px 0 10px -8px rgba(67,89,113,.45)}.master-table thead .master-actions-cell{background:#f5f5f5}.master-entity,.master-code{white-space:normal;overflow-wrap:anywhere}.master-entity strong{display:block;line-height:1.6}.master-code code{font-size:.8rem;white-space:normal}.master-row-actions{display:flex;align-items:center;justify-content:flex-end;gap:.5rem;white-space:nowrap}.master-row-actions .btn{min-height:36px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center}.master-toolbar{display:flex;align-items:center;flex-wrap:wrap;gap:.5rem}.master-toolbar .btn{min-height:36px}@media(max-width:575px){.master-table th,.master-table td{padding:.75rem}.master-actions-cell{width:170px}.master-toolbar{width:100%}}
</style>
@endpush
