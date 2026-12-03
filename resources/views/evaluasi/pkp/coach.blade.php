@extends('layouts.master')
@section('title', 'Penilaian Coach PKP')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('pengajar.index') }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Dashboard Narasumber</a>
    <h4 class="mt-2 mb-3">Penilaian Coach PKP</h4>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th scope="col">Pelatihan</th><th scope="col">Peserta</th><th scope="col">Pembelajaran Lapangan</th><th scope="col">Perencanaan Proyek Perubahan</th></tr></thead>
                <tbody>
                    @forelse($assignments as $assignment)
                        @php($participant = $assignment->participant)
                        <tr>
                            <td>{{ $participant->training->nama_pelatihan }}</td>
                            <th scope="row">{{ $participant->name }}<small class="d-block text-muted">NDH {{ $assignment->ndh ?? '-' }}</small></th>
                            @foreach(['field' => 'field_group', 'planning' => 'plan_accuracy'] as $section => $field)
                                @php($status = in_array($section, $assignment->submitted_sections ?? [], true) ? 'Sudah Dikirim' : (array_key_exists($field, $assignment->scores ?? []) ? 'Draf' : 'Belum Diisi'))
                                <td><a class="btn btn-sm btn-outline-primary" href="{{ route('pengajar.pkp.scores', [$participant->training, $participant, $section]) }}">{{ $status }}</a></td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada peserta bimbingan PKP.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($assignments->hasPages())<div class="card-footer">{{ $assignments->links() }}</div>@endif
    </section>
</div>
@endsection
