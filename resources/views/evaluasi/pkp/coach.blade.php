@extends('layouts.master')
@section('title', 'Penilaian Coaching')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('pengajar.index') }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Dashboard Narasumber</a>
    <h4 class="mt-2 mb-3">Penilaian Coaching</h4>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <section class="card mb-4">
        <div class="card-header"><h5 class="mb-1">Konfirmasi Pertemuan Coaching</h5><p class="text-muted mb-0">Periksa laporan dan bukti foto peserta bimbingan.</p></div>
        <div class="list-group list-group-flush">
            @forelse($coachingActivities as $activity)
                <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div><strong>{{ $activity->title }}</strong><div class="text-muted small">{{ $activity->training->nama_pelatihan }} &middot; {{ count($activity->coaching_dates ?? []) }} pertemuan</div></div>
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('pengajar.coaching.report', [$activity->training, $activity]) }}">{{ $activity->requiresCoachingApproval() ? 'Periksa Laporan' : 'Lihat Laporan' }}</a>
                </div>
            @empty
                <div class="list-group-item text-muted">Belum ada aktivitas coaching yang ditugaskan.</div>
            @endforelse
        </div>
        @if($coachingActivities->hasPages())<div class="card-footer">{{ $coachingActivities->links() }}</div>@endif
    </section>
    <section class="card">
        <div class="card-header"><h5 class="mb-0">Penilaian Kompetensi PKP</h5></div>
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
