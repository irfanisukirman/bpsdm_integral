@php($score = $submission->result['score'] ?? null)
<form method="POST" action="{{ $gradeAction }}" class="d-flex flex-wrap gap-2 align-items-center">
    @csrf @method('PUT')
    <input type="hidden" name="submission_version" value="{{ hash('sha256', $submission->path) }}">
    <input class="form-control form-control-sm" style="width: 8rem" type="number" name="score"
           min="0" max="100" step="0.01" value="{{ $score }}" placeholder="Belum dinilai" required
           aria-label="Nilai untuk {{ $participantName }}">
    <button class="btn btn-sm btn-outline-primary">{{ $score === null ? 'Simpan Nilai' : 'Perbarui Nilai' }}</button>
</form>
