@extends('layouts.master')
@section('title','Kelola PPPK-PW')
@section('content')<div class="container-xxl container-p-y"><div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><h3 class="fw-bold mb-1">Kelola Pegawai PPPK-PW</h3><p class="text-muted mb-0">Pegawai PPPK-PW internal dapat membuat laporan secara otomatis. Tetapkan Kasubag untuk memantau laporan mereka.</p></div>@if(auth()->user()->role==='superadmin')<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#assignSupervisorModal"><i class="bx bx-plus me-1"></i>Tambah Penetapan</button><a href="{{route('daily-report-management.reports')}}" class="btn btn-outline-primary"><i class="bx bx-bar-chart-square"></i> Monitoring Laporan</a><a href="{{route('daily-report-management.template')}}" class="btn btn-outline-success"><i class="bx bx-download"></i> Unduh Template</a><button type="button" class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bx bx-import"></i> Import Excel</button></div>@endif</div>@if(session('success'))<div class="alert alert-success"><i class="bx bx-check-circle me-1"></i>{{session('success')}}</div>@endif @if(session('error'))<div class="alert alert-danger"><i class="bx bx-error-circle me-1"></i>{{session('error')}}</div>@endif @if($errors->any())<div class="alert alert-danger">{{$errors->first()}}</div>@endif
@if(!$institution)<div class="alert alert-warning">Tentukan dahulu instansi internal BPSDM pada Master Kepegawaian.</div>@endif<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Pegawai/Email Google</th><th>Kasubag</th><th>Periode</th><th>Laporan</th><th>Status Akun</th></tr></thead><tbody>@forelse($assignments as $a)<tr><td><strong>{{$a->user?->name?:'Menunggu login Google'}}</strong><small class="d-block text-muted">{{$a->employee_email}}</small></td><td>@if(auth()->user()->role === 'superadmin' && $supervisors->isNotEmpty())
    <details>
        <summary class="text-primary">{{ $a->supervisor?->name ?? 'Tetapkan Kasubag' }}</summary>
        <form method="POST" action="{{ route('daily-report-management.supervisor', $a) }}" class="d-flex flex-wrap gap-2 mt-2">
            @csrf
            @method('PATCH')
            <select name="supervisor_user_id" aria-label="Kasubag pemantau" class="form-select form-select-sm w-auto" required>
                <option value="">Pilih Kasubag</option>
                @foreach($supervisors as $supervisor)
                    <option value="{{ $supervisor->id }}" @selected($a->supervisor_user_id === $supervisor->id)>{{ $supervisor->name }}</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-outline-primary">Simpan</button>
        </form>
    </details>
@else
    {{ $a->supervisor?->name ?? 'Belum ditetapkan' }}
@endif</td><td>{{$a->start_date->format('d-m-Y')}} s.d. {{$a->end_date?->format('d-m-Y')?:'seterusnya'}}</td><td><span class="badge bg-label-primary">{{$a->reports_count}} laporan</span></td><td><span class="badge bg-label-{{$a->user_id?'success':'warning'}}">{{$a->user_id?'Terhubung':'Belum terhubung'}}</span></td></tr>@empty<tr><td colspan="5" class="text-center py-5">Belum ada penugasan.</td></tr>@endforelse</tbody></table></div>@if($assignments->hasPages())<div class="card-footer">{{$assignments->links()}}</div>@endif</div></div>
@if(auth()->user()->role==='superadmin')
<div class="modal fade" id="assignSupervisorModal" tabindex="-1" aria-labelledby="assignSupervisorTitle">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" action="{{ route('daily-report-management.assign-supervisor') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 id="assignSupervisorTitle" class="modal-title">Tetapkan Pihak Mengetahui</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <fieldset class="mb-3">
                    <legend class="form-label">Pegawai PPPK-PW internal</legend>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="pppk-all-employees" name="all_employees" value="1" @checked(old('all_employees'))>
                        <label class="form-check-label fw-semibold" for="pppk-all-employees">Semua PPPK-PW internal</label>
                    </div>
                    <div class="form-text mb-2">Centang semua pegawai atau pilih beberapa nama dari daftar.</div>
                    <div id="pppk-employee-options" class="border rounded p-2 overflow-auto" style="max-height: 14rem">
                        @forelse($employees as $employee)
                            <label class="d-flex align-items-start gap-2 py-1 px-2 rounded">
                                <input type="checkbox" class="form-check-input flex-shrink-0 mt-1" name="employee_ids[]" value="{{ $employee->id }}"
                                    @checked(in_array($employee->id, (array) old('employee_ids', [])))>
                                <span>{{ $employee->name }} @if($employee->jabatan)<small class="d-block text-muted">{{ $employee->jabatan }}</small>@endif</span>
                            </label>
                        @empty
                            <span class="text-muted small">Belum ada akun PPPK-PW internal.</span>
                        @endforelse
                    </div>
                </fieldset>
                <div>
                    <label for="pppk-supervisor" class="form-label">Kasubag/Atasan</label>
                    <select id="pppk-supervisor" name="supervisor_user_id" class="form-select" required>
                        <option value="">Pilih dari daftar pengguna</option>
                        @foreach($supervisors as $supervisor)
                            <option value="{{ $supervisor->id }}" @selected((string) old('supervisor_user_id') === (string) $supervisor->id)>{{ $supervisor->name }}</option>
                        @endforeach
                    </select>
                    <small class="form-text">Daftar menampilkan akun dengan peran Pengelola PPPK-PW. Menyimpan penetapan akan mengganti Kasubag sebelumnya pada pegawai yang dipilih.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" @disabled($employees->isEmpty() || $supervisors->isEmpty())>Simpan Penetapan</button>
            </div>
        </form>
    </div>
</div>
<script>
(() => {
    const all = document.getElementById('pppk-all-employees');
    const supervisor = document.getElementById('pppk-supervisor');
    const employees = document.querySelectorAll('#pppk-employee-options input');
    const sync = () => employees.forEach(employee => {
        const isSupervisor = employee.value === supervisor.value;
        if (isSupervisor) employee.checked = false;
        employee.disabled = all.checked || isSupervisor;
    });

    all.addEventListener('change', sync);
    supervisor.addEventListener('change', sync);
    sync();
})();
</script>
<div class="modal fade" id="importModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form method="POST" action="{{route('daily-report-management.import')}}" enctype="multipart/form-data" class="modal-content">@csrf<div class="modal-header"><div><h5 class="modal-title mb-1">Import Pegawai PPPK-PW</h5><small class="text-muted">Unggah daftar penugasan menggunakan template Excel.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="alert alert-info"><strong>Alur import</strong><div class="small mt-1">Akun yang sudah ada langsung ditautkan. Email yang belum terdaftar akan terhubung otomatis saat pegawai pertama kali login menggunakan Google.</div></div><label class="form-label fw-semibold">File Excel</label><input type="file" name="file" class="form-control" accept=".xlsx,.xls" required><div class="form-text">Format XLSX/XLS, maksimal 10 MB. Jangan mengubah nama kolom template.</div><a href="{{route('daily-report-management.template')}}" class="btn btn-sm btn-outline-success mt-3"><i class="bx bx-download me-1"></i> Unduh Template Import</a></div><div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-info"><i class="bx bx-import me-1"></i> Proses Import</button></div></form></div></div>
@endif
@endsection
