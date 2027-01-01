@extends('layouts.master')
@section('title', 'Kelola Pertanyaan Video')
@section('content')
@php
    $questionRoutes = [$training, $activity];
    $createQuestionUrl = route($training->classroomRoute('video.questions.store'), $questionRoutes);
    $editingQuestion = collect($questions)->firstWhere('time', old('editing_time'));
    $action = $editingQuestion
        ? route($training->classroomRoute('video.questions.update'), [...$questionRoutes, $editingQuestion['time']])
        : $createQuestionUrl;
@endphp
<div class="container-xxl container-p-y">
    <a href="{{ route($training->classroomRoute('manage'), $training) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kelola Ruang Belajar</a>
    <h1 class="h4 mt-2 mb-1">Kelola Pertanyaan Video</h1>
    <p class="text-muted">{{ $activity->title }}</p>
    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @unless($editable)
        <div class="alert alert-info">Pertanyaan terkunci karena sudah ada peserta yang menyelesaikan video.</div>
    @endunless
    <div class="row g-3">
        <div class="col-lg-6">
            <section class="card h-auto">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        @include('learning.activity-icon', ['iconActivity' => $activity, 'iconClass' => 'fs-4 rounded px-2'])
                        <h2 class="h6 mb-0">Pratinjau Video</h2>
                    </div>
                    <div class="ratio ratio-16x9 rounded overflow-hidden">
                        <iframe id="videoQuestionPlayer" title="{{ $activity->title }}"
                                src="{{ $activity->video_url.'?'.http_build_query(['enablejsapi' => 1, 'origin' => request()->getSchemeAndHttpHost(), 'playsinline' => 1]) }}"
                                allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen
                                referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                        <span class="text-muted">Posisi video <output id="videoQuestionPosition" class="fw-bold text-body">00:00</output></span>
                        @if($editable)
                            <button type="button" id="useVideoPosition" class="btn btn-sm btn-outline-success" disabled>
                                <i class="bx bx-time-five me-1" aria-hidden="true"></i>Pakai Posisi Video
                            </button>
                        @endif
                    </div>
                    <p id="videoQuestionPlayerStatus" class="small text-muted mt-2 mb-0" role="status"></p>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="card mb-3" aria-labelledby="videoQuestionList">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h2 class="h6 mb-0" id="videoQuestionList">Daftar Pertanyaan <span class="badge bg-label-success">{{ count($questions) }}</span></h2>
                        @if(count($questions) < \App\Models\LearningActivity::MIN_VIDEO_QUESTIONS)
                            <small class="text-muted">Tambahkan minimal satu pertanyaan sebelum mengaktifkan kelas.</small>
                        @endif
                    </div>
                    @if($editable)
                        <button type="button" class="btn btn-sm btn-primary" id="newVideoQuestion">
                            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Pertanyaan
                        </button>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th scope="col">Waktu</th><th scope="col">Pertanyaan</th><th scope="col">Kunci</th>@if($editable)<th scope="col">Aksi</th>@endif</tr></thead>
                        <tbody>
                        @forelse($questions as $question)
                            <tr>
                                <td><button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" data-video-seek="{{ $question['time'] }}" disabled>
                                    {{ sprintf('%02d:%02d', intdiv($question['time'], 60), $question['time'] % 60) }}
                                </button></td>
                                <td class="text-break">{{ $question['prompt'] }}</td>
                                <td>{{ chr(65 + $question['correct']) }}</td>
                                @if($editable)
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-edit-video-question
                                                    data-url="{{ route($training->classroomRoute('video.questions.update'), [...$questionRoutes, $question['time']]) }}"
                                                    data-question="{{ json_encode($question) }}">Edit</button>
                                            <form method="POST" action="{{ route($training->classroomRoute('video.questions.destroy'), [...$questionRoutes, $question['time']]) }}" onsubmit="return confirm('Hapus pertanyaan video ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="revision" value="{{ $activity->revision }}">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $editable ? 4 : 3 }}" class="text-muted text-center py-4">Belum ada pertanyaan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            @if($editable)
                <section class="card" aria-labelledby="videoQuestionFormTitle">
                    <div class="card-body">
                        <h2 class="h6 mb-3" id="videoQuestionFormTitle">{{ $editingQuestion ? 'Edit Pertanyaan' : 'Tambah Pertanyaan' }}</h2>
                        <form id="videoQuestionForm" method="POST" action="{{ $action }}" data-create-url="{{ $createQuestionUrl }}">
                            @csrf
                            <input type="hidden" name="_method" value="PUT" @disabled(!$editingQuestion)>
                            <input type="hidden" name="editing_time" value="{{ $editingQuestion['time'] ?? '' }}">
                            <input type="hidden" name="revision" value="{{ $activity->revision }}">
                            @include('learning.video-question-fields', ['question' => $editingQuestion ?? []])
                            <button type="submit" class="btn btn-success">Simpan Pertanyaan</button>
                        </form>
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
@push('js')
<script src="{{ asset('assets/js/interactive-video-settings.js') }}?v=2" defer></script>
@endpush
