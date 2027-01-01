@extends('layouts.master')
@php($editorTitle = $editing ? 'Edit Bagian atau Aktivitas' : ($headerOnly ? 'Tambah Header' : ($targetSection ? 'Tambah Aktivitas' : 'Tambah Bagian atau Aktivitas')))
@section('title', $editorTitle)
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush
@push('css')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css">
@endpush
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
            @php($selectedType = $headerOnly ? 'section' : ($editing?->type ?? old('type', $targetSection ? '' : 'section')))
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
                        @continue($headerOnly && $type !== 'section')
                        @continue($type === 'section' && $targetSection)
                        @continue($type === 'certificate' && !$training->isPublicProgram())
                        <option value="{{ $type }}" @selected($selectedType === $type)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="border rounded p-3 mb-3" data-learning-types="attendance" hidden>
                <h5 class="mb-3">Jadwal Absensi</h5>
                @php($selectedDate = old('attendance_date', $editing?->attendance_date?->toDateString()))
                <label for="attendanceDate" class="form-label">Tanggal Pelaksanaan</label>
                @if($training->isPublicProgram())
                    <input type="date" id="attendanceDate" name="attendance_date" value="{{ $selectedDate }}" class="form-control mb-3" required>
                @else
                    <select id="attendanceDate" name="attendance_date" class="form-select mb-2" required>
                        <option value="">Pilih tanggal jadwal pelatihan</option>
                        @foreach($attendanceSchedules as $schedule)
                            <option value="{{ $schedule->date }}" data-open="{{ substr($schedule->attendance_open ?? $schedule->start_time, 0, 5) }}" data-close="{{ substr($schedule->attendance_close ?? $schedule->end_time, 0, 5) }}" @selected($selectedDate === $schedule->date)>{{ \Carbon\Carbon::parse($schedule->date)->format('d/m/Y') }} — {{ $schedule->activity }}</option>
                        @endforeach
                    </select>
                    <p class="small text-muted">Waktu absensi terhubung ke presensi harian pelatihan.</p>
                @endif
                @php($selectedSchedule = $attendanceSchedules->firstWhere('date', $selectedDate))
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label for="attendanceOpen" class="form-label">Jam Buka (WIB)</label>
                        <input type="time" id="attendanceOpen" name="attendance_open" class="form-control" value="{{ old('attendance_open', substr($selectedSchedule?->attendance_open ?? $editing?->attendance_open ?? '', 0, 5)) }}" required>
                    </div>
                    <div class="col-sm-6">
                        <label for="attendanceClose" class="form-label">Jam Tutup (WIB)</label>
                        <input type="time" id="attendanceClose" name="attendance_close" class="form-control" value="{{ old('attendance_close', substr($selectedSchedule?->attendance_close ?? $editing?->attendance_close ?? '', 0, 5)) }}" required>
                    </div>
                </div>
            </div>
            <div class="border rounded p-3 mb-3" data-learning-types="coaching" hidden>
                <label for="coachingCount" class="form-label fw-semibold">Jumlah Pertemuan Coaching</label>
                @php($coachingDates = array_values((array) old('coaching_dates', $editing?->coaching_dates ?? ['', ''])) ?: ['', ''])
                <div class="input-group mb-3">
                    <button type="button" class="btn btn-outline-secondary" id="removeCoachingMeeting" aria-label="Kurangi pertemuan"><i class="bx bx-minus" aria-hidden="true"></i></button>
                    <input id="coachingCount" class="form-control text-center" type="number" min="1" max="50" step="1" value="{{ count($coachingDates) }}">
                    <button type="button" class="btn btn-outline-primary" id="addCoachingMeeting"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Pertemuan</button>
                </div>
                <div id="coachingDates" class="row g-2">
                    @foreach($coachingDates as $date)
                        <div class="col-md-6">
                            <label class="form-label d-block">Pertemuan {{ $loop->iteration }}
                                <input type="date" name="coaching_dates[]" class="form-control" value="{{ $date }}" required>
                            </label>
                        </div>
                    @endforeach
                </div>
                <div class="border-top mt-3 pt-3">
                    <input type="hidden" name="coaching_requires_approval" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="coachingApproval" name="coaching_requires_approval" value="1" @checked(old('coaching_requires_approval', $editing?->requiresCoachingApproval() ?? true))>
                        <label class="form-check-label fw-semibold" for="coachingApproval">Perlu persetujuan coach</label>
                    </div>
                    <small class="text-muted d-block mt-1">Jika dinonaktifkan, pertemuan langsung selesai setelah laporan dikirim dan peserta dapat melanjutkan pertemuan berikutnya.</small>
                </div>
            </div>
            <div class="mb-3" data-learning-types="mini_project coaching" hidden>
                <h5 class="mb-1" id="learningGroupTitle">Kelompok dan Narasumber Penilai</h5>
                <p class="text-muted small" id="learningGroupHelp">Tentukan anggota dan satu narasumber per kelompok. Mini Project bersifat opsional. Ceklis terisi setelah peserta mengunggah laporan.</p>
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
            <div class="mb-3" data-learning-types="file video interactive_video quiz assignment mini_project coaching attendance label certificate" @if($selectedType === 'link') hidden @endif>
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
            <div class="mb-3" data-learning-types="section file video interactive_video quiz assignment mini_project coaching attendance link certificate">
                <label for="learningBody" class="form-label">Deskripsi atau Instruksi</label>
                <textarea id="learningBody" class="form-control" name="body" rows="4">{{ old('body', $editing?->body) }}</textarea>
            </div>
            @if(!$editing || $editing->type === 'label')
                <div class="wiscoverse" data-learning-types="label" @if($selectedType !== 'label') hidden @endif>
                    @include('wiscoverse.rich-editor', [
                        'editorField' => 'label_body',
                        'editorLabel' => 'Isi Label',
                        'editorInitial' => $editing?->body,
                        'editorFormatted' => $editing?->body_is_html,
                        'editorOptional' => true,
                        'editorWithoutInlinePhotos' => true,
                        'editorPlaceholder' => 'Tulis isi label...',
                    ])
                    <div class="mb-3">
                        <label for="learningLabelPhoto" class="form-label">Foto (opsional, maks. 5 MB)</label>
                        <input id="learningLabelPhoto" class="form-control" type="file" name="attachment"
                               accept="image/jpeg,image/png,image/webp" @disabled($selectedType !== 'label')>
                        @if($editing?->filename)
                            <small class="text-muted">Foto saat ini {{ $editing->filename }}</small>
                        @endif
                    </div>
                </div>
            @endif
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
            <div class="mb-3" data-learning-types="video interactive_video">
                <label for="learningVideoUrl" id="learningVideoLabel" class="form-label">Tautan YouTube atau Vimeo</label>
                <input id="learningVideoUrl" class="form-control" name="video_url" type="text" inputmode="url" maxlength="2048"
                       placeholder="https://youtu.be/..." aria-describedby="learningVideoHelp"
                       value="{{ old('video_url', $editing?->video_url) }}">
                <div id="learningVideoHelp" class="form-text">Tempel tautan video YouTube biasa, Shorts, tautan pendek, atau Vimeo.</div>
            </div>
            @if(!$editing || $editing->type === 'file')
                @php($showAttachment = old('type', $editing?->type) === 'file')
                <div class="mb-3" data-learning-types="file" @if(!$showAttachment) hidden @endif>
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
            <div class="mb-3" data-learning-types="file video interactive_video quiz assignment mini_project coaching attendance label link">
                <label class="form-label" for="learningPrerequisite">Visibilitas Aktivitas</label>
                <select class="form-select" name="prerequisite_activity_id" id="learningPrerequisite" aria-describedby="learningPrerequisiteHelp">
                    <option value="">Ikuti aturan kelas</option>
                    @foreach($sections as $section)
                        @php($candidates = $section->children->filter(fn ($item) => $item->countsTowardProgress() && $item->type !== 'certificate' && $item->id !== $editing?->id))
                        @if($candidates->isNotEmpty())
                            <optgroup label="{{ $section->title }}">
                                @foreach($candidates as $candidate)
                                    <option value="{{ $candidate->id }}" @selected((string) old('prerequisite_activity_id', $editing?->prerequisite_activity_id) === (string) $candidate->id)>Setelah selesai: {{ $candidate->title }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </select>
                <div class="form-text" id="learningPrerequisiteHelp">Pilih aktivitas yang letaknya lebih awal. Prasyarat ini juga berlaku saat Belajar berurutan dimatikan.</div>
            </div>
            <p class="form-text" data-learning-types="file video interactive_video quiz assignment mini_project" hidden>
                Ceklis muncul otomatis setelah materi diunduh, video selesai ditonton, kuis dikirim, atau tugas diunggah.
            </p>
            <p class="form-text" data-learning-types="link" hidden>
                Peserta dapat menandai aktivitas ini selesai.
            </p>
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
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
(() => {
    const type = document.getElementById('learningType');
    const attendanceDate = document.getElementById('attendanceDate');
    attendanceDate.addEventListener('change', () => {
        const option = attendanceDate.selectedOptions?.[0];
        if (!option) return;
        document.getElementById('attendanceOpen').value = option.dataset.open || '';
        document.getElementById('attendanceClose').value = option.dataset.close || '';
    });
    const titleLabel = document.getElementById('learningTitleLabel');
    const fields = document.querySelectorAll('[data-learning-types]');
    const refresh = () => fields.forEach(field => {
        field.hidden = !field.dataset.learningTypes.split(' ').includes(type.value);
        field.querySelectorAll('input,select,textarea').forEach(input => { input.disabled = field.hidden; });
    });
    const refreshCompletion = () => {
        refresh();
        titleLabel.textContent = type.value === 'link' ? 'Nama Link' : 'Judul';
        const interactiveVideo = type.value === 'interactive_video';
        document.getElementById('learningVideoLabel').textContent = interactiveVideo ? 'Tautan YouTube' : 'Tautan YouTube atau Vimeo';
        document.getElementById('learningVideoHelp').textContent = interactiveVideo
            ? 'Setelah tautan disimpan, buka Kelola Pertanyaan pada aktivitas ini.'
            : 'Tempel tautan video YouTube biasa, Shorts, tautan pendek, atau Vimeo.';

        const coaching = type.value === 'coaching';
        document.getElementById('learningGroupTitle').textContent = coaching ? 'Pembagian Coach dan Peserta' : 'Kelompok dan Narasumber Penilai';
        document.getElementById('learningGroupHelp').textContent = coaching
            ? 'Pilih satu coach dan beberapa peserta. Peserta yang sudah dipilih di kelompok lain akan disembunyikan.'
            : 'Tentukan anggota dan satu narasumber per kelompok. Mini Project bersifat opsional.';
        refreshMappedParticipants();

    };
    const groups = document.getElementById('learningProjectGroups');
    const template = document.getElementById('learningProjectGroupTemplate');
    const count = document.getElementById('coachingCount');
    const dates = document.getElementById('coachingDates');
    const addMeeting = document.getElementById('addCoachingMeeting');
    const removeMeeting = document.getElementById('removeCoachingMeeting');
    function syncCoachingDates() {
        const total = Math.max(1, Math.min(50, Math.trunc(Number(count.value) || 1)));
        count.value = total;
        while (dates.children.length > total) dates.lastElementChild.remove();
        while (dates.children.length < total) {
            const row = dates.firstElementChild.cloneNode(true);
            row.querySelector('label').firstChild.textContent = 'Pertemuan ' + (dates.children.length + 1);
            row.querySelector('input').value = '';
            dates.append(row);
        }
        addMeeting.disabled = total >= 50;
        removeMeeting.disabled = total <= 1;
    }
    count.addEventListener('change', syncCoachingDates);
    addMeeting.addEventListener('click', () => {
        count.value = Number(count.value) + 1;
        syncCoachingDates();
        dates.lastElementChild.querySelector('input').focus();
    });
    removeMeeting.addEventListener('click', () => {
        count.value = Number(count.value) - 1;
        syncCoachingDates();
    });
    function refreshMappedParticipants() {
        const selects = [...groups.querySelectorAll('select[multiple]')];
        selects.forEach(select => {
            const taken = new Set(selects.filter(other => other !== select).flatMap(other => [...other.selectedOptions].map(option => option.value)));
            [...select.options].forEach(option => {
                option.hidden = option.disabled = type.value === 'coaching' && !option.selected && taken.has(option.value);
            });
        });
    }
    groups.addEventListener('change', refreshMappedParticipants);
    let nextGroupIndex = groups.children.length;
    document.getElementById('addLearningProjectGroup').addEventListener('click', () => {
        const group = template.content.cloneNode(true);
        const index = nextGroupIndex++;
        group.querySelectorAll('[name]').forEach(input => {
            input.name = input.name.replace('__INDEX__', index);
        });
        groups.append(group);
        refreshMappedParticipants();
        groups.lastElementChild.querySelector('input').focus();
    });
    groups.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-project-group]');
        if (button) {
            button.closest('fieldset').remove();
            refreshMappedParticipants();
        }
    });
    type.addEventListener('change', refreshCompletion);
    refreshCompletion();
    syncCoachingDates();
    if (!type.disabled && type.options.length > 1 && window.jQuery?.fn.select2) {
        const select = window.jQuery(type);
        select.select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Pilih jenis aktivitas',
            minimumResultsForSearch: 0,
            language: {
                noResults: () => 'Jenis aktivitas tidak ditemukan',
                searching: () => 'Mencari…'
            }
        });
        select.on('change.select2', refreshCompletion);
        select.on('select2:open', () => {
            const search = document.querySelector('.select2-container--open .select2-search__field');
            if (search) {
                search.placeholder = 'Cari jenis aktivitas…';
                search.setAttribute('aria-label', 'Cari jenis aktivitas');
                search.focus();
            }
        });
    }
})();
</script>
@endpush
