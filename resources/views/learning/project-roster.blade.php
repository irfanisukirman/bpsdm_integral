@extends('layouts.master')
@section('title', 'Penilaian Mini Project')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ $isEvaluator ? route('pengajar.assessments.index') : route($training->classroomRoute('manage'), $training) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>{{ $isEvaluator ? 'Daftar Penilaian' : 'Kelola Ruang Belajar' }}</a>
    <h4 class="mt-2 mb-1">{{ $activity->title }}</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }}</p>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <h5 class="mb-3" id="hasil-kelompok">Hasil per Kelompok</h5>
    @forelse($groups as $group)
        <details class="card mb-3" @if($isEvaluator) open @endif>
            <summary class="card-header border-bottom">
                <strong class="ms-1">{{ $group->name }}</strong>
                <small class="text-muted d-block ms-3">Narasumber penilai {{ $group->grader?->name ?? 'Belum ditetapkan' }}</small>
            </summary>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th scope="col">Peserta</th><th scope="col">NIP/NIK</th><th scope="col">Laporan</th><th scope="col">Presentasi Studi Lapang</th><th scope="col">Penguasaan Materi</th><th scope="col">Nilai Mini Project</th>@if($isEvaluator)<th scope="col">Aksi</th>@endif</tr></thead>
                    <tbody>
                        @foreach($members->only($group->participant_ids) as $participant)
                            @php($result = $results->get($participant->id))
                            @php($score = $result?->result['score'] ?? null)
                            <tr>
                                <th scope="row">{{ $participant->name }}</th>
                                <td>{{ $participant->nip_nik ?? '-' }}</td>
                                <td>
                                    @if($result?->path)
                                        <small class="d-block text-muted text-break mb-1">{{ $result->filename }}</small>
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="{{ route($isEvaluator ? 'pengajar.assessments.project.report' : $training->classroomRoute('submissions.project.report'), [$training, $activity, $participant]) }}"
                                           target="_blank" rel="noopener"><i class="bx bx-show me-1" aria-hidden="true"></i>Lihat PDF</a>
                                        @unless($isEvaluator)
                                            @include('learning.submission-reset-button', ['entry' => $result])
                                        @endunless
                                    @else
                                        <span class="text-muted">Belum mengunggah</span>
                                    @endif
                                </td>
                                @php($fieldStudy = $result?->summary_scores['field_study'] ?? null)
                                <td>{{ $fieldStudy === null ? '-' : number_format($fieldStudy, 2, ',', '.') }}</td>
                                @php($mastery = $result?->summary_scores['mastery'] ?? null)
                                <td>{{ $mastery === null ? '-' : number_format($mastery, 2, ',', '.') }}</td>
                                <td>{{ $score === null ? 'Belum dinilai' : number_format($score, 2, ',', '.') }}</td>
                                @if($isEvaluator)
                                    <td><a class="btn btn-sm btn-outline-primary" href="{{ route('pengajar.assessments.project.edit', [$training, $activity, $participant]) }}">{{ !$result?->path ? 'Buka Form' : ($score === null ? 'Beri Nilai' : 'Edit Nilai') }}</a></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @empty
        <div class="card card-body text-muted">Pembagian kelompok belum ditetapkan.</div>
    @endforelse
</div>
@endsection
