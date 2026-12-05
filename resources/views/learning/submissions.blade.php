@extends('layouts.master')
@section('title', 'Hasil Peserta')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route($training->classroomRoute('manage'), $training) }}" class="small"><i class="bx bx-arrow-back me-1"></i>Kembali ke Ruang Belajar</a>
    <h4 class="mt-2 mb-1">Hasil Peserta</h4>
    <p class="text-muted">{{ $activity->title }}</p>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @php($assignment = $activity->type === 'assignment')
    <section class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th scope="col">Peserta</th><th scope="col">Waktu Kirim</th><th scope="col">{{ $assignment ? 'Berkas Jawaban' : 'Nilai' }}</th>@if($assignment)<th scope="col">Nilai (0?100)</th>@endif</tr></thead>
                <tbody>
                @forelse($submissions as $submission)
                    <tr>
                        <th scope="row">{{ $submission->participant->name }}</th>
                        <td>{{ $submission->updated_at->format('d-m-Y H:i') }} WIB</td>
                        <td>
                            @if($activity->type === 'quiz')
                                {{ number_format($submission->quizGrade($activity->quiz['grade_method'] ?? 'highest'), 2, ',', '.') }}
                                <small class="d-block text-muted">{{ count($submission->quizScores()) }} percobaan</small>
                            @else
                                <a href="{{ route($training->classroomRoute('submissions.download'), [$training, $activity, $submission]) }}"><i class="bx bx-download me-1"></i>{{ $submission->filename }}</a>
                                @include('learning.submission-reset-button', ['entry' => $submission])
                            @endif
                        </td>
                        @if($assignment)
                            <td>
                                @include('learning.grade-form', [
                                    'gradeAction' => route($training->classroomRoute('submissions.grade'), [$training, $activity, $submission]),
                                    'participantName' => $submission->participant->name,
                                ])
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $assignment ? 4 : 3 }}" class="text-center text-muted">Belum ada jawaban.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($submissions->hasPages())<div class="card-footer">{{ $submissions->links() }}</div>@endif
    </section>
</div>
@endsection
