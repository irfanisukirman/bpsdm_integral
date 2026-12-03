@extends('layouts.master')
@section('title', 'Nilai Penugasan')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('pengajar.assessments.index') }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Daftar Penilaian</a>
    <h4 class="mt-2 mb-1">{{ $activity->title }}</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }} &middot; Angkatan {{ $training->angkatan }}</p>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-4">
            <div class="card card-body h-100 p-3">
                <span class="text-muted small">Sudah mengunggah</span>
                <strong class="fs-4 text-success">{{ $uploadedCount }}</strong>
            </div>
        </div>
        <div class="col-6 col-md-4">
            <div class="card card-body h-100 p-3">
                <span class="text-muted small">Belum mengunggah</span>
                <strong class="fs-4">{{ $notUploadedCount }}</strong>
            </div>
        </div>
    </div>
    @if($pendingCount > 0)
        <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
            <i class="bx bx-bell" aria-hidden="true"></i>
            <span><strong>{{ $pendingCount }} tugas perlu dinilai.</strong> Periksa berkas jawaban, lalu isi dan simpan nilai peserta.</span>
        </div>
    @elseif($uploadedCount > 0)
        <div class="alert alert-success" role="status">Semua tugas yang sudah diunggah telah dinilai.</div>
    @endif
    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th scope="col">Peserta</th><th scope="col">Berkas Jawaban</th><th scope="col">Nilai (0&ndash;100)</th></tr></thead>
                <tbody>
                    @forelse($participants as $participant)
                        @php($submission = $submissions->get($participant->id))
                        <tr>
                            <th scope="row">{{ $participant->name }}</th>
                            @if($submission)
                                <td>
                                    <span class="d-block text-break">{{ $submission->filename }}</span>
                                    <a class="btn btn-sm btn-outline-primary mt-1"
                                       href="{{ route('pengajar.assessments.preview', [$training, $activity, $submission]) }}"
                                       target="_blank" rel="noopener" aria-label="Lihat berkas {{ $participant->name }} di tab baru">
                                        <i class="bx bx-show me-1" aria-hidden="true"></i>Lihat Berkas
                                    </a>
                                </td>
                                <td>
                                    @include('learning.grade-form', [
                                        'gradeAction' => route('pengajar.assessments.grade', [$training, $activity, $submission]),
                                        'participantName' => $participant->name,
                                    ])
                                </td>
                            @else
                                <td class="text-muted">Belum mengirim tugas</td>
                                <td class="text-muted">&mdash;</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted">Belum ada peserta yang disetujui.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($participants->hasPages())<div class="card-footer">{{ $participants->links() }}</div>@endif
    </div>
</div>
@endsection
