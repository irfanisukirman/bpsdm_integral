<form method="POST" action="{{ route($training->classroomRoute('submissions.reset'), [$training, $activity, $entry]) }}" class="mt-2"
      onsubmit="return confirm('Reset pengumpulan peserta ini? Berkas, nilai, dan status penyelesaian akan dihapus. Peserta dapat mengunggah ulang satu kali.')">
    @csrf @method('PUT')
    <input type="hidden" name="submission_version" value="{{ hash('sha256', $entry->path) }}">
    <button class="btn btn-sm btn-outline-danger"><i class="bx bx-reset me-1" aria-hidden="true"></i>Reset Pengumpulan</button>
</form>
