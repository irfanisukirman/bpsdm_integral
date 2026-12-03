@extends('layouts.master')
@section('title', $activity->title)
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('participant.learning.room', $training) }}#aktivitas-{{ $activity->id }}" class="small"><i class="bx bx-arrow-back me-1"></i>Kembali ke Ruang Belajar</a>
    <h4 class="mt-2 mb-1">{{ $activity->title }}</h4>
    <p class="text-muted mb-4">{{ $training->nama_pelatihan }}</p>
    <div class="card card-body mb-3">
        <p class="mb-1">Percobaan digunakan <strong>{{ $attemptCount }} / {{ $attemptLimit ?? 'Tanpa batas' }}</strong></p>
        @if($grade !== null)
            <p class="mb-1">Nilai yang dicatat ({{ $gradeLabel }}) <strong>{{ number_format($grade, 2, ',', '.') }} / 100</strong></p>
            <p class="mb-1">{{ $grade >= $quiz->pass_score ? 'Lulus' : 'Belum Lulus' }}</p>
        @endif
        @if($attempt && $canRetry)
            <div><a class="btn btn-primary mt-2" href="{{ route('participant.learning.quiz', [$training, $activity, 'ulang' => 1]) }}">Coba Lagi</a></div>
        @endif
    </div>
    @include('evaluasi.l2_quiz_body')
</div>
@endsection
