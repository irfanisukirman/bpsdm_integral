@extends('layouts.master')
@section('title', 'Penilaian')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('pengajar.index') }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Dashboard Narasumber</a>
    <h4 class="mt-2 mb-3">Penilaian Peserta</h4>
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th scope="col">Pelatihan</th><th scope="col">Aktivitas</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                    @forelse($assignments as $assignment)
                        <tr>
                            <td>{{ $assignment->training->nama_pelatihan }}<small class="d-block text-muted">Angkatan {{ $assignment->training->angkatan }}</small></td>
                            <th scope="row">{{ $assignment->title }}<small class="d-block text-muted">{{ $assignment->type === 'mini_project' ? 'Mini Project' : 'Penugasan' }}</small></th>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('pengajar.assessments.show', [$assignment->training, $assignment]) }}">Buka Penilaian</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted">Belum ada penugasan untuk dinilai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($assignments->hasPages())<div class="card-footer">{{ $assignments->links() }}</div>@endif
    </div>
</div>
@endsection
