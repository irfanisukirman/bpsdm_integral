<div class="row g-2 mb-3">
    <label class="col-6 col-sm-3">Menit
        <input class="form-control" type="number" name="minute" min="0" max="719" value="{{ old('minute', intdiv($question['time'] ?? 0, 60)) }}" required>
    </label>
    <label class="col-6 col-sm-3">Detik
        <input class="form-control" type="number" name="second" min="0" max="59" value="{{ old('second', isset($question['time']) ? $question['time'] % 60 : '') }}" required>
    </label>
</div>
<label class="d-block mb-3">Pertanyaan
    <textarea class="form-control" name="prompt" rows="2" maxlength="1000" required>{{ old('prompt', $question['prompt'] ?? '') }}</textarea>
</label>
@php($options = array_values((array) old('options', $question['options'] ?? ['', ''])))
@php($options = count($options) < 2 ? array_pad($options, 2, '') : $options)
<div class="mb-3">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <span class="fw-semibold">Pilihan Jawaban <small class="text-muted fw-normal">(minimal 2)</small></span>
        <button type="button" class="btn btn-sm btn-outline-success" id="addVideoAnswer"
                data-max-options="{{ \App\Models\LearningActivity::MAX_VIDEO_ANSWER_OPTIONS }}">
            <i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Pilihan
        </button>
    </div>
    <div class="d-grid gap-2" id="videoAnswerOptions">
        @foreach($options as $index => $option)
            <div class="input-group" data-video-option>
                <label for="video-answer-{{ $index }}" class="input-group-text" data-video-option-label>{{ chr(65 + $index) }}</label>
                <input id="video-answer-{{ $index }}" class="form-control" name="options[]" maxlength="255" value="{{ $option }}" required>
                <button type="button" class="btn btn-outline-danger" data-remove-video-option @disabled(count($options) <= 2)
                        aria-label="Hapus pilihan {{ chr(65 + $index) }}"><i class="bx bx-trash" aria-hidden="true"></i></button>
            </div>
        @endforeach
    </div>
    <template id="videoAnswerTemplate">
        <div class="input-group" data-video-option>
            <label class="input-group-text" data-video-option-label></label>
            <input class="form-control" name="options[]" maxlength="255" required>
            <button type="button" class="btn btn-outline-danger" data-remove-video-option><i class="bx bx-trash" aria-hidden="true"></i></button>
        </div>
    </template>
</div>
<label class="d-block mb-3">Kunci jawaban
    <select class="form-select" name="correct" required>
        <option value="">Pilih jawaban benar</option>
        @foreach($options as $index => $option)
            <option value="{{ $index }}" @selected((string) old('correct', $question['correct'] ?? '') === (string) $index)>Pilihan {{ chr(65 + $index) }}</option>
        @endforeach
    </select>
</label>
