@extends('layouts.master')
@section('title', $editing ? 'Edit Bagian atau Aktivitas' : 'Tambah Bagian atau Aktivitas')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('learning.manage', $training) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kelola Ruang Belajar</a>
    <h4 class="mt-2 mb-1">{{ $editing ? 'Edit Bagian atau Aktivitas' : 'Tambah Bagian atau Aktivitas' }}</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }}</p>
    <div class="card card-body" style="max-width: 48rem">
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif
        <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('learning.update', [$training, $editing]) : route('learning.store', $training) }}">
            @csrf
            @if($editing) @method('PUT') @endif
            <div class="mb-3">
                <label for="learningType" class="form-label">Jenis</label>
                @if($editing)
                    <input type="hidden" name="type" value="{{ $editing->type }}">
                @endif
                <select class="form-select" id="learningType" name="type" @disabled($editing)>
                    @foreach(['section' => 'Bagian / Header', ...\App\Models\LearningActivity::TYPES] as $type => $label)
                        <option value="{{ $type }}" @selected(old('type', $editing?->type ?? 'section') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3" data-learning-types="file video quiz assignment label announcement image">
                <label for="learningParent" class="form-label">Bagian</label>
                <select id="learningParent" class="form-select" name="parent_id">
                    <option value="">Pilih Bagian</option>
                    @foreach($sections as $section)
                        <option value="{{ $section->id }}" @selected((string) old('parent_id', $editing?->parent_id) === (string) $section->id)>{{ $section->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3">
                <label for="learningTitle" class="form-label">Judul</label>
                <input id="learningTitle" class="form-control" name="title" maxlength="255" value="{{ old('title', $editing?->title) }}" required>
            </div>
            <div class="mb-3">
                <label for="learningBody" class="form-label">Deskripsi atau Instruksi</label>
                <textarea id="learningBody" class="form-control" name="body" rows="4">{{ old('body', $editing?->body) }}</textarea>
            </div>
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
            <div class="mb-3" data-learning-types="file video quiz assignment label announcement image">
                <label for="learningCompletion" class="form-label">Cara Menandai Aktivitas Selesai</label>
                @php($mode = old('completion_mode', $editing?->completionMode()))
                <select class="form-select" name="completion_mode" id="learningCompletion">
                    <option value="">Bawaan Jenis Aktivitas</option>
                    <option value="auto" @selected($mode === 'auto')>Otomatis</option>
                    <option value="manual" @selected($mode === 'manual')>Manual oleh Peserta</option>
                    <option value="none" @selected($mode === 'none')>Tanpa Ceklis</option>
                </select>
                <div class="form-text">Ceklis otomatis tersedia untuk unduhan materi, video, kuis, dan penugasan.</div>
            </div>
            <div class="form-check mb-3" data-learning-types="file video quiz assignment label announcement image">
                <input id="learningRequired" class="form-check-input" name="required" value="1" type="checkbox" @checked(old('required', $editing?->required))>
                <label for="learningRequired" class="form-check-label">Wajib untuk penyelesaian kelas</label>
            </div>
            <button class="btn btn-primary">Simpan</button>
            <a class="btn btn-outline-secondary" href="{{ route('learning.manage', $training) }}">Batal</a>
        </form>
    </div>
</div>
@endsection
@push('js')
<script>
(() => {
    const type = document.getElementById('learningType');
    const fields = document.querySelectorAll('[data-learning-types]');
    const refresh = () => fields.forEach(field => {
        field.hidden = !field.dataset.learningTypes.split(' ').includes(type.value);
        field.querySelectorAll('input,select').forEach(input => { input.disabled = field.hidden; });
    });
    const refreshCompletion = () => {
        refresh();
        const completion = document.getElementById('learningCompletion');
        const auto = completion.querySelector('[value="auto"]');
        auto.disabled = !['file', 'video', 'quiz', 'assignment'].includes(type.value);
        if (auto.disabled && auto.selected) completion.value = '';
    };
    type.addEventListener('change', refreshCompletion);
    refreshCompletion();
})();
</script>
@endpush
