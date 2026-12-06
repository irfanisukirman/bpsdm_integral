@extends('layouts.master')
@section('title', 'Pengaturan Soal')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route($training->classroomRoute('manage'), $training) }}" class="small"><i class="bx bx-arrow-back me-1"></i>Kelola Ruang Belajar</a>
    <h4 class="mt-2 mb-1">Pengaturan Soal</h4>
    <p class="text-muted">{{ $activity->title }}</p>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @php($hasAttempts = !$editable)
    <div class="modal fade" id="quizImportModal" tabindex="-1" aria-labelledby="quizImportTitle" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="quizImportTitle">Impor Soal Excel</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <p class="text-muted mb-3">Isi lembar <strong>Soal</strong> pada template Excel. Contoh pengisian tersedia di lembar <strong>Contoh</strong>. Impor menambahkan soal ke daftar yang ada.</p>
            @error('question_file')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            <a class="btn btn-outline-primary" href="{{ route($training->classroomRoute('quiz.template'), [$training, $activity]) }}">
                <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Template Excel
            </a>
            <form method="POST" class="mt-3" enctype="multipart/form-data" action="{{ route($training->classroomRoute('quiz.import'), [$training, $activity]) }}">
                @csrf
                <fieldset @disabled(!$editable) aria-describedby="quizImportHelp">
                    <label class="form-label" for="quizQuestionFile">Unggah File Soal (.xlsx)</label>
                    <input class="form-control" id="quizQuestionFile" name="question_file" type="file" accept=".xlsx" required>
                    <button class="btn btn-primary mt-3" type="submit">Impor Soal</button>
                </fieldset>
            </form>
            @if(!$editable)
                <p class="alert alert-warning mb-0 mt-3" id="quizImportHelp">
                    {{ $hasAttempts ? 'Bank soal terkunci karena sudah ada jawaban peserta.' : 'Impor tidak tersedia.' }}
                </p>
            @else
                <p class="form-text mb-0 mt-2" id="quizImportHelp">Pilih file Excel yang sudah diisi, lalu klik Impor Soal.</p>
            @endif
          </div>
        </div>
      </div>
    </div>

        <section class="card mb-4" aria-labelledby="quizQuestionsTitle">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h5 class="mb-0" id="quizQuestionsTitle">Daftar Soal <span class="badge bg-label-primary">{{ count($questions) }}</span></h5>
                    <small class="text-muted">Soal untuk aktivitas kuis ini.</small>
                    @if($hasAttempts)
                        <small class="d-block text-muted">Soal terkunci karena sudah ada jawaban peserta.</small>
                    @elseif(!$editable)
                        <small class="d-block text-muted">Soal tidak dapat diedit.</small>
                    @endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#quizImportModal"><i class="bx bx-spreadsheet me-1" aria-hidden="true"></i>Impor Soal Excel</button>
                    <button type="button" class="btn btn-primary" @disabled(!$editable) data-bs-toggle="modal" data-bs-target="#quizQuestionModal" data-question-id="new"
                            data-question-action="{{ route($training->classroomRoute('quiz.questions.store'), [$training, $activity]) }}"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Soal</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th scope="col">No.</th><th scope="col">Pertanyaan</th><th scope="col">Rumpun</th><th scope="col">Jenis Soal</th><th scope="col">Kunci Jawaban</th><th scope="col">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($questions as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <th scope="row" class="text-break">{{ $item['prompt'] }}</th>
                                <td>{{ $item['group'] ?? '—' }}</td>
                                <td><span class="badge bg-label-secondary">{{ $item['type'] === 'multiple' ? 'Pilihan Ganda' : 'Benar / Salah' }}</span></td>
                                <td>{{ $item['options'][$item['correct']] }}</td>
                                <td>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#quizQuestionModal"
                                                data-question-id="{{ $item['id'] }}" data-question="{{ json_encode($item, JSON_THROW_ON_ERROR) }}"
                                                data-question-action="{{ route($training->classroomRoute('quiz.questions.update'), [$training, $activity, $item['id']]) }}">{{ $editable ? 'Edit' : 'Lihat' }}</button>
                                        @if($editable)
                                            <form method="POST" action="{{ route($training->classroomRoute('quiz.questions.destroy'), [$training, $activity, $item['id']]) }}" onsubmit="return confirm('Hapus soal ini?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada soal.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

    @include('evaluasi.partials.l2-quiz-question-modal')
    <section class="card card-body">
        <h5>Pengaturan Kuis</h5>
        <form method="POST" action="{{ route($training->classroomRoute('quiz.update'), [$training, $activity]) }}">
            @csrf @method('PUT')
            <fieldset @disabled(!$editable)>
                <div class="mb-3">
                    <label for="passScore" class="form-label">Standar Kelulusan</label>
                    <input id="passScore" class="form-control" type="number" min="0" max="100" name="pass_score" value="{{ old('pass_score', $activity->quiz['pass_score'] ?? 70) }}" required style="max-width:10rem">
                </div>
                <div class="d-flex flex-wrap gap-3 mb-3">
                    @foreach(['shuffle_questions' => 'Acak Soal', 'shuffle_answers' => 'Acak Jawaban', 'shuffle_groups' => 'Acak Rumpun'] as $key => $label)
                        <div class="form-check form-switch">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" class="form-check-input" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" @checked(old($key, $activity->quiz[$key] ?? false))>
                            <label class="form-check-label" for="{{ $key }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
            </fieldset>
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label for="attemptLimit" class="form-label">Jumlah Percobaan (minimal 1)</label>
                    <input id="attemptLimit" class="form-control" type="number" min="1" name="attempt_limit" value="{{ old('attempt_limit', $activity->quiz['attempt_limit'] ?? 1) }}">
                </div>
                <div class="col-md-4">
                    <label for="gradeMethod" class="form-label">Nilai yang Diambil</label>
                    <select id="gradeMethod" name="grade_method" class="form-select">
                        @foreach(\App\Models\LearningActivity::QUIZ_GRADES as $value => $label)
                            <option value="{{ $value }}" @selected(old('grade_method', $activity->quiz['grade_method'] ?? 'highest') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <input type="hidden" name="unlimited_attempts" value="0">
                    <div class="form-check form-switch">
                        <input type="checkbox" id="unlimitedAttempts" name="unlimited_attempts" value="1" class="form-check-input" role="switch" @checked(old('unlimited_attempts', $activity->quiz['unlimited_attempts'] ?? false))>
                        <label for="unlimitedAttempts" class="form-check-label">Percobaan Tanpa Batas</label>
                    </div>
                </div>
            </div>
            <button class="btn btn-primary">Simpan Pengaturan</button>
        </form>
    </section>
</div>
@endsection
@push('js')
<script>
(() => {
    const unlimited = document.getElementById('unlimitedAttempts');
    const limit = document.getElementById('attemptLimit');
    const sync = () => { limit.disabled = unlimited.checked; limit.required = !unlimited.checked; };
    unlimited.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
