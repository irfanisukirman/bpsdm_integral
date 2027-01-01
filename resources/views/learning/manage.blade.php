@extends('layouts.master')
@section('title', 'Kelola Ruang Belajar')
@push('styles')
<style>
    .learning-builder .builder-section { border-radius: .85rem; }
    .learning-builder .builder-section > .card-header { background: var(--integral-raised, #edf6f0); border-bottom: 1px solid var(--integral-border, #dfe9e3); }
    .learning-builder [data-drag-handle] { cursor: grab; color: var(--integral-brand-ink, #076741); }
    .learning-builder [data-drag-handle]:active { cursor: grabbing; }
    .learning-builder [data-dragging] { opacity: .45; }
    .learning-builder [data-drop-before] { box-shadow: 0 -3px var(--integral-brand-accent, #198754); }
    .learning-builder [data-drop-after] { box-shadow: 0 3px var(--integral-brand-accent, #198754); }
    .learning-builder [data-drop-list] { outline: 2px dashed var(--integral-brand-accent, #198754); outline-offset: -3px; }
    .learning-builder [data-items]:has([data-activity]) > .builder-empty { display: none; }
    .learning-builder .builder-toolbar { background: var(--integral-raised, #edf6f0); border-radius: .75rem; }
    .learning-builder .builder-actions { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; }
    .learning-builder .builder-section { border: 1px solid var(--integral-border, #dfe9e3); overflow: hidden; }
    .learning-builder .builder-section > .card-header { padding: 1rem 1.15rem; }
    .learning-builder .builder-section .list-group-item { padding: .9rem 1.15rem; }
    .learning-builder .builder-activity-icon {
        display: inline-grid; place-items: center; flex: 0 0 2.35rem; width: 2.35rem; height: 2.35rem;
        background: var(--integral-brand-soft, #e6f6ec); color: var(--integral-brand-ink, #076741);
        border-radius: .65rem; font-size: 1.2rem;
    }
    .learning-builder .builder-empty-start {
        border: 1px dashed var(--integral-border, #d1e0d6); border-radius: 1rem; padding: clamp(1.5rem, 5vw, 3rem);
        text-align: center;
    }
    .learning-builder .builder-title { overflow-wrap: anywhere; min-width: 0; }
    .learning-builder [data-items][hidden] { display: none !important; }
    @media (max-width: 575px) {
        .learning-builder .builder-actions { width: 100%; padding-top: .35rem; }
        .learning-builder .builder-toolbar .btn { flex: 1 1 auto; }
    }
</style>
@endpush
@section('content')
<div class="container-xxl container-p-y learning-builder">
    @if(isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]))
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <a href="{{ route('trainings.program-details', $training) }}" class="small me-auto">
                <i class="bx bx-arrow-back me-1"></i>Kembali ke Detail Program
            </a>
            <a href="{{ route('trainings.participants', $training) }}" class="btn btn-sm btn-outline-primary">Kelola Peserta</a>
        </div>
    @else
        <a href="{{ route('trainings.manage', $training) }}" class="small"><i class="bx bx-arrow-back me-1"></i>Kelola Pelatihan</a>
    @endif
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-2 mb-4">
        <div><div class="d-flex flex-wrap align-items-center gap-2"><h4 class="mb-1">Kelola Ruang Belajar</h4>@include('learning.program-status')</div><p class="text-muted mb-0">{{ $training->nama_pelatihan }}</p></div>
        <div class="d-flex flex-wrap align-items-center gap-2">
        @include('learning.forum-button')
        <a href="{{ route($training->classroomRoute('preview'), $training) }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary" title="Buka pratinjau di tab baru">
            <i class="bx bx-show me-1" aria-hidden="true"></i>Pratinjau Peserta
        </a>
        @unless(isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]))
            <form method="POST" action="{{ route($training->classroomRoute('publish'), $training) }}" class="d-flex align-items-center gap-2"
                  @unless($training->learning_published) onsubmit="return confirm('Pastikan susunan kelas, materi, kuis, dan penugasan sudah siap. Kelas akan langsung tampil di akun peserta. Terbitkan kelas?')" @endunless>
                @csrf @method('PUT')
                <input type="hidden" name="published" value="{{ $training->learning_published ? 0 : 1 }}">
                <span class="badge bg-label-{{ $training->learning_published ? 'success' : 'secondary' }}">{{ $training->learning_published ? 'Terbit' : 'Draf' }}</span>
                <button class="btn {{ $training->learning_published ? 'btn-outline-secondary' : 'btn-primary' }}">{{ $training->learning_published ? 'Sembunyikan Kelas' : 'Terbitkan Kelas' }}</button>
            </form>
        @endunless
        </div>
    </div>
    @if($training->isPublicProgram() && !$training->learning_published)
        <p class="alert alert-warning">Gunakan Pratinjau Peserta untuk memeriksa kelas sebelum mengaktifkan program.</p>
    @endif
    @if(!isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]) && !$training->learning_published)
        <div class="alert alert-warning">
            <i class="bx bx-info-circle me-1" aria-hidden="true"></i> Sebelum menerbitkan kelas, pastikan seluruh materi, aktivitas, dan pengaturannya sudah selesai dan siap diakses peserta.
        </div>
    @endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="card card-body mb-4" method="POST" action="{{ route($training->classroomRoute('sequence'), $training) }}">
        @csrf @method('PUT')
        <input type="hidden" name="sequential" value="0">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="sequential" id="learningSequence" value="1" @checked($training->learning_sequential)>
            <label class="form-check-label fw-semibold" for="learningSequence">Belajar berurutan</label>
        </div>
        <p class="form-text">Peserta harus menyelesaikan setiap aktivitas yang memiliki ceklis sebelum membuka aktivitas berikutnya.</p>
        <div><button class="btn btn-sm btn-outline-primary">Simpan Urutan Belajar</button></div>
    </form>

    <form class="card card-body mb-4" method="POST" action="{{ route($training->classroomRoute('forum.update'), $training) }}">
        @csrf @method('PUT')
        <input type="hidden" name="forum_enabled" value="0">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="forum_enabled" id="learningForum" value="1" @checked($training->forum_enabled)>
                    <label class="form-check-label fw-semibold" for="learningForum">Forum Pelatihan</label>
                </div>
                <p class="form-text mb-0">Peserta dan pengelola dapat berdiskusi melalui forum ruang belajar.</p>
            </div>
            <button class="btn btn-sm btn-outline-primary">Simpan Pengaturan Forum</button>
        </div>
    </form>

    @unless(isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]))
        @include('learning.progress-export')
    @endunless

    @if($training->program_evaluasi === 'Teknis' && !isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]))
        <a class="btn btn-sm btn-outline-secondary mb-3" href="{{ route('evall2.technical-recap.settings', $training) }}">
            <i class="bx bx-cog me-1" aria-hidden="true"></i>Pengaturan Rekap Level 2
        </a>
    @endif

    @php
        $headerUrl = route($training->classroomRoute('create'), ['training' => $training, 'header' => 1]);
        $activityCount = $sections->sum(fn ($section) => $section->children->count());
    @endphp
    <div class="row g-4">
        <div class="col-12">
            <div class="builder-toolbar p-3 mb-3 d-flex justify-content-between flex-wrap align-items-center gap-2">
                <div>
                    <h5 class="mb-1">Susunan Kelas</h5>
                    <small class="text-muted">{{ $sections->count() }} header &middot; {{ $activityCount }} aktivitas</small>
                    @if($sections->isNotEmpty())<div class="small text-muted">Seret pegangan untuk mengatur urutan.</div>@endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="saveLearningOrder" disabled hidden>Simpan Susunan</button>
                    <a class="btn btn-sm btn-primary" href="{{ $headerUrl }}"><i class="bx bx-folder-plus me-1" aria-hidden="true"></i>Tambah Header</a>
                </div>
            </div>
            <p id="learningOrderStatus" class="small mb-2" role="status" hidden></p>
            <div id="learningOrder" data-version="{{ $layoutVersion }}" data-url="{{ route($training->classroomRoute('reorder'), $training) }}" data-csrf="{{ csrf_token() }}">
            @forelse($sections as $section)
                <section class="card mb-3 builder-section" data-section="{{ $section->id }}">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div class="d-flex align-items-start gap-2">
                            <span draggable="true" data-drag-handle="section" class="d-inline-flex p-1" title="Seret bagian"><i class="bx bx-grid-vertical fs-4" aria-hidden="true"></i></span>
                            <div>
                                <h5 class="mb-1 builder-title">{{ $section->title }}</h5>
                                <small class="text-muted" data-builder-count>{{ $section->children->count() }} aktivitas</small>
                                @if($section->body)<p class="mb-0 text-muted">{{ $section->body }}</p>@endif
                                @if($section->active_from || $section->active_until)
                                    <p class="small text-muted mb-0">
                                        <i class="bx bx-calendar me-1" aria-hidden="true"></i>
                                        @if($section->active_from && $section->active_until)
                                            {{ $section->active_from->translatedFormat('d M Y') }} – {{ $section->active_until->translatedFormat('d M Y') }}
                                        @elseif($section->active_from)
                                            Mulai {{ $section->active_from->translatedFormat('d M Y') }}
                                        @else
                                            Sampai {{ $section->active_until->translatedFormat('d M Y') }}
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                        <div class="builder-actions">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-builder-toggle aria-expanded="true" aria-controls="builder-items-{{ $section->id }}" aria-label="Lipat aktivitas {{ $section->title }}"><i class="bx bx-chevron-up" aria-hidden="true"></i></button>
                            @include('learning.order-buttons', ['target' => $section->title])
                            <a class="btn btn-sm btn-primary" href="{{ route($training->classroomRoute('create'), ['training' => $training, 'parent_id' => $section->id]) }}"
                               aria-label="Tambah aktivitas ke {{ $section->title }}"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Aktivitas</a>
                            @include('learning.activity-actions', ['item' => $section])
                        </div>
                    </div>
                    <ul class="list-group list-group-flush" id="builder-items-{{ $section->id }}" data-items>
                        @foreach($section->children as $activity)
                            <li class="list-group-item d-flex flex-wrap justify-content-between align-items-start gap-2" data-activity="{{ $activity->id }}">
                                <div class="d-flex align-items-start gap-2">
                                    <span draggable="true" data-drag-handle="activity" class="d-inline-flex p-1" title="Seret aktivitas"><i class="bx bx-grid-vertical fs-5" aria-hidden="true"></i></span>
                                    @include('learning.activity-icon', ['iconActivity' => $activity, 'iconClass' => 'builder-activity-icon'])
                                    <div class="builder-title">
                                        <span class="d-block fw-semibold">{{ $activity->title }}</span>
                                        <small class="text-muted">{{ \App\Models\LearningActivity::QUIZ_PHASES[$activity->quiz_phase] ?? \App\Models\LearningActivity::TYPES[$activity->type] }}</small>
                                    </div>
                                </div>
                                <div class="builder-actions">
                                    @include('learning.order-buttons', ['target' => $activity->title])
                                    @include('learning.activity-actions', ['item' => $activity])
                                    @if($activity->type === 'certificate')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('training-certificates.index', $training) }}">Atur Sertifikat</a>
                                    @endif
                                    @if($activity->type === 'quiz')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($training->classroomRoute('quiz.settings'), [$training, $activity]) }}">Atur Soal</a>
                                    @endif
                                    @if($activity->type === 'interactive_video')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($training->classroomRoute('video.questions'), [$training, $activity]) }}">
                                            Kelola Pertanyaan <span class="badge bg-label-primary ms-1">{{ count($activity->quiz['questions'] ?? []) }}</span>
                                        </a>
                                    @endif
                                    @if($activity->type === 'coaching')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($training->classroomRoute('coaching.report'), [$training, $activity]) }}">Hasil Coaching</a>
                                    @endif
                                    @if($activity->type === 'attendance')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($training->classroomRoute('attendance.report'), [$training, $activity]) }}">Rekap Absensi</a>
                                    @endif
                                    @if(in_array($activity->type, ['quiz', 'assignment', 'mini_project'], true))
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($training->classroomRoute('submissions'), [$training, $activity]) }}">Hasil Peserta</a>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                        <li class="list-group-item text-muted builder-empty">Belum ada aktivitas di bagian ini.</li>
                    </ul>
                </section>
            @empty
                <div class="card builder-empty-start">
                    <div class="mb-3"><span class="builder-activity-icon"><i class="bx bx-folder-plus" aria-hidden="true"></i></span></div>
                    <h5>Mulai dengan header pertama</h5>
                    <p class="text-muted">Buat header untuk mengelompokkan materi, kuis, dan aktivitas pembelajaran.</p>
                    <div><a href="{{ $headerUrl }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i>Buat Header Pertama</a></div>
                </div>
            @endforelse
            </div>
        </div>
    </div>

</div>
@include('forum.modal')
@endsection
@push('js')
<script src="{{ asset('assets/js/learning-order.js') }}?v=3" defer></script>
<script>
document.querySelectorAll('[data-builder-toggle]').forEach(button => {
    button.addEventListener('click', () => {
        const list = document.getElementById(button.getAttribute('aria-controls'));
        list.hidden = !list.hidden;
        button.setAttribute('aria-expanded', String(!list.hidden));
        button.setAttribute('aria-label', list.hidden ? 'Buka aktivitas' : 'Lipat aktivitas');
        button.querySelector('i').className = list.hidden ? 'bx bx-chevron-down' : 'bx bx-chevron-up';
    });
});
</script>
@endpush
