@extends('layouts.master')
@php($editorTitle = $editing ? 'Edit Bagian atau Aktivitas' : ($targetSection ? 'Tambah Aktivitas' : 'Tambah Bagian atau Aktivitas'))
@section('title', $editorTitle)
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route($training->classroomRoute('manage'), $training) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kelola Ruang Belajar</a>
    <h4 class="mt-2 mb-1">{{ $editorTitle }}</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }}</p>
    <div class="card card-body" style="max-width: 48rem">
        @if($targetSection)
            <p class="mb-3"><i class="bx bx-folder-open me-1 text-primary" aria-hidden="true"></i>Header <strong>{{ $targetSection->title }}</strong></p>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif
        <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route($training->classroomRoute('update'), [$training, $editing]) : route($training->classroomRoute('store'), $training) }}">
            @csrf
            @if($editing) @method('PUT') @endif
            @php($selectedType = $editing?->type ?? old('type', $targetSection ? '' : 'section'))
            @if($targetSection)
                <input type="hidden" name="parent_id" value="{{ $targetSection->id }}">
            @endif
            <div class="mb-3">
                <label for="learningType" class="form-label">Jenis</label>
                @if($editing)
                    <input type="hidden" name="type" value="{{ $editing->type }}">
                @endif
                <select class="form-select" id="learningType" name="type" required @disabled($editing)>
                    @if($targetSection)
                        <option value="" disabled @selected($selectedType === '')>Pilih jenis aktivitas</option>
                    @endif
                    @foreach(['section' => 'Bagian / Header', ...\App\Models\LearningActivity::TYPES] as $type => $label)
                        @continue($type === 'section' && $targetSection)
                        @continue($type === 'certificate' && !$training->isPublicProgram())
                        <option value="{{ $type }}" @selected($selectedType === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3" data-learning-types="mini_project" hidden>
                <h5 class="mb-1">Kelompok dan Narasumber Penilai</h5>
                <p class="text-muted small">Tentukan anggota dan satu narasumber per kelompok. Mini Project bersifat opsional. Ceklis terisi setelah peserta mengunggah laporan.</p>
                @php($projectGroups = old('project_groups', $editing?->projectGroups->toArray() ?? []))
                <div id="learningProjectGroups">
                    @foreach(array_values((array) ($projectGroups ?: [[]])) as $index => $group)
                        @include('learning.project-group-fields', ['index' => $index, 'group' => $group])
                    @endforeach
                </div>
                <template id="learningProjectGroupTemplate">
                    @include('learning.project-group-fields', ['index' => '__INDEX__', 'group' => []])
                </template>
                <button type="button" id="addLearningProjectGroup" class="btn btn-sm btn-outline-primary">Tambah Kelompok</button>
            </div>
            @unless($targetSection)
            <div class="mb-3" data-learning-types="file video quiz assignment mini_project label announcement image certificate" @if($selectedType === 'link') hidden @endif>
                <label for="learningParent" class="form-label">Header</label>
                <select id="learningParent" class="form-select" name="parent_id" @disabled($selectedType === 'link')>
                    <option value="">Pilih Bagian</option>
                    @foreach($sections as $section)
                        <option value="{{ $section->id }}" @selected((string) old('parent_id', $editing?->parent_id) === (string) $section->id)>{{ $section->title }}</option>
                    @endforeach
                </select>
            </div>
            @endunless
            <div class="mb-3">
                <label id="learningTitleLabel" for="learningTitle" class="form-label">{{ $selectedType === 'link' ? 'Nama Link' : 'Judul' }}</label>
                <input id="learningTitle" class="form-control" name="title" maxlength="255" value="{{ old('title', $editing?->title) }}" required>
            </div>
            <div class="mb-3" data-learning-types="link" @if($selectedType !== 'link') hidden @endif>
                <label for="learningLinkUrl" class="form-label">Link</label>
                <input id="learningLinkUrl" class="form-control" name="link_url" type="url" maxlength="2048"
                       placeholder="https://contoh.id/materi" value="{{ old('link_url', $editing?->link_url) }}" required @disabled($selectedType !== 'link')>
            </div>
            <div class="mb-3">
                <label for="learningBody" class="form-label">Deskripsi atau Instruksi</label>
                <textarea id="learningBody" class="form-control" name="body" rows="4">{{ old('body', $editing?->body) }}</textarea>
            </div>
            <fieldset class="border rounded p-3 mb-3" aria-describedby="learningActiveHelp">
                <legend class="float-none w-auto px-2 mb-0 fs-6 fw-semibold">Masa aktif bagian <small class="text-muted fw-normal">(opsional)</small></legend>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label for="learningActiveFrom" class="form-label">Tanggal mulai</label>
                        <input id="learningActiveFrom" type="date" name="active_from" class="form-control"
                               value="{{ old('active_from', $editing?->active_from?->toDateString()) }}">
                    </div>
                    <div class="col-sm-6">
                        <label for="learningActiveUntil" class="form-label">Tanggal akhir</label>
                        <input id="learningActiveUntil" type="date" name="active_until" class="form-control"
                               value="{{ old('active_until', $editing?->active_until?->toDateString()) }}">
                    </div>
                </div>
                <p id="learningActiveHelp" class="form-text mb-0">Kosongkan kedua tanggal jika tidak perlu batas waktu. Jika hanya satu tanggal diisi, batas lainnya terbuka. Tanggal mengikuti WIB.</p>
            </fieldset>
            @if($training->program_evaluasi === 'Teknis')
                <div class="mb-3" data-learning-types="quiz">
                    <label for="learningQuizPhase" class="form-label">Jenis Kuis</label>
                    <select id="learningQuizPhase" name="quiz_phase" class="form-select">
                        <option value="">Kuis Biasa</option>
                        @foreach(\App\Models\LearningActivity::QUIZ_PHASES as $phase => $label)
                            <option value="{{ $phase }}" @selected(old('quiz_phase', $editing?->quiz_phase) === $phase)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Pretest dan Posttest mengisi kolomnya masing-masing di Rekap Nilai Level 2 Teknis.</div>
                </div>
            @endif
            <div class="mb-3" data-learning-types="video">
                <label for="learningVideoUrl" class="form-label">Tautan YouTube atau Vimeo</label>
                <input id="learningVideoUrl" class="form-control" name="video_url" type="text" inputmode="url" maxlength="2048"
                       placeholder="https://youtu.be/..." aria-describedby="learningVideoHelp"
                       value="{{ old('video_url', $editing?->video_url) }}">
                <div id="learningVideoHelp" class="form-text">Tempel tautan video YouTube biasa, Shorts, tautan pendek, atau Vimeo.</div>
            </div>
            @if(!$editing || in_array($editing->type, ['file', 'image'], true))
                @php($showAttachment = in_array(old('type', $editing?->type), ['file', 'image'], true))
                <div class="mb-3" data-learning-types="file image" @if(!$showAttachment) hidden @endif>
                    <label for="learningAttachment" class="form-label">Berkas (maks. 20 MB)</label>
                    <input id="learningAttachment" class="form-control" name="attachment" type="file" @disabled(!$showAttachment)>
                    @if($editing?->filename)<small class="text-muted">Berkas saat ini {{ $editing->filename }}</small>@endif
                </div>
            @endif
            <div class="mb-3" data-learning-types="assignment">
                <label for="learningGrader" class="form-label">Pengajar / Penilai</label>
                <select id="learningGrader" name="grader_user_id" class="form-select">
                    <option value="">Pilih pengajar</option>
                    @foreach($graders as $grader)
                        <option value="{{ $grader->id }}" @selected((string) old('grader_user_id', $editing?->grader_user_id) === (string) $grader->id)>{{ $grader->name }}</option>
                    @endforeach
                </select>
                <div class="form-text mb-3">Tugas ini akan muncul di menu Penilaian pengajar yang dipilih.</div>
                <label for="learningDue" class="form-label">Tenggat Pengumpulan (WIB)</label>
                <input id="learningDue" class="form-control" name="due_at" type="datetime-local" value="{{ old('due_at', $editing?->due_at?->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="mb-3" data-learning-types="file video quiz assignment label announcement image" @if($selectedType === 'link') hidden @endif>
                <label for="learningCompletion" class="form-label">Cara Menandai Aktivitas Selesai</label>
                @php($mode = old('completion_mode', $editing?->completionMode()))
                <select class="form-select" name="completion_mode" id="learningCompletion" @disabled($selectedType === 'link')>
                    <option value="">Bawaan Jenis Aktivitas</option>
                    <option value="auto" @selected($mode === 'auto')>Otomatis</option>
                    <option value="manual" @selected($mode === 'manual')>Manual oleh Peserta</option>
                </select>
                <div class="form-text">Ceklis otomatis tersedia untuk unduhan materi, video, kuis, dan penugasan.</div>
            </div>
            @if($training->isPublicProgram())
                <div class="alert alert-info" data-learning-types="certificate" hidden>
                    Sertifikat bisa diunduh setelah peserta menyelesaikan pembelajaran dan pengelola mengirim sertifikat final.
                    <a href="{{ route('training-certificates.index', $training) }}" class="alert-link">Atur Template dan Nomor Sertifikat</a>
                </div>
            @endif
            <button class="btn btn-primary">Simpan</button>
            <a class="btn btn-outline-secondary" href="{{ route($training->classroomRoute('manage'), $training) }}">Batal</a>
        </form>
    </div>
</div>
@endsection
@push('js')
<script>
(() => {
    const type = document.getElementById('learningType');
    const titleLabel = document.getElementById('learningTitleLabel');
    const fields = document.querySelectorAll('[data-learning-types]');
    const refresh = () => fields.forEach(field => {
        field.hidden = !field.dataset.learningTypes.split(' ').includes(type.value);
        field.querySelectorAll('input,select').forEach(input => { input.disabled = field.hidden; });
    });
    const refreshCompletion = () => {
        refresh();
        titleLabel.textContent = type.value === 'link' ? 'Nama Link' : 'Judul';
        const completion = document.getElementById('learningCompletion');
        const auto = completion.querySelector('[value="auto"]');
        auto.disabled = !['file', 'video', 'quiz', 'assignment'].includes(type.value);
        if (auto.disabled && auto.selected) completion.value = '';
    };
    const groups = document.getElementById('learningProjectGroups');
    const template = document.getElementById('learningProjectGroupTemplate');
    let nextGroupIndex = groups.children.length;
    document.getElementById('addLearningProjectGroup').addEventListener('click', () => {
        const group = template.content.cloneNode(true);
        const index = nextGroupIndex++;
        group.querySelectorAll('[name]').forEach(input => {
            input.name = input.name.replace('__INDEX__', index);
        });
        groups.append(group);
        groups.lastElementChild.querySelector('input').focus();
    });
    groups.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-project-group]');
        if (button) button.closest('fieldset').remove();
    });
    type.addEventListener('change', refreshCompletion);
    refreshCompletion();
})();
</script>
@endpush
