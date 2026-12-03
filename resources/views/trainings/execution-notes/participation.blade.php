<section class="card shadow-sm">
    <div class="card-header border-bottom">
        <h5 class="mb-1">Penilaian Keaktifan Peserta</h5>
        <p class="text-muted small mb-0">Isi nilai 0&ndash;100 untuk setiap peserta yang disetujui.</p>
    </div>
    @error('participation_score')
        <div class="alert alert-danger m-3" role="alert">{{ $message }}</div>
    @enderror
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th scope="col">Peserta</th><th scope="col">NIP/NIK</th><th scope="col">Nilai Keaktifan</th></tr></thead>
            <tbody>
                @forelse($participants as $participant)
                    <tr>
                        <th scope="row">{{ $participant->name }}</th>
                        <td>{{ $participant->nip_nik ?? '-' }}</td>
                        <td>
                            <form method="POST" action="{{ route('trainings.execution-notes.participation', [$training, $participant]) }}" class="d-flex flex-wrap gap-2">
                                @csrf @method('PUT')
                                <input class="form-control form-control-sm" style="width: 8rem" name="participation_score" type="number"
                                       min="0" max="100" step="0.01" value="{{ $participant->participation_score }}"
                                       placeholder="Belum dinilai" aria-label="Nilai keaktifan {{ $participant->name }}" required>
                                <button class="btn btn-sm btn-outline-primary">Simpan Nilai</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-muted py-4">Belum ada peserta yang disetujui.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($participants->hasPages())<div class="card-footer">{{ $participants->links() }}</div>@endif
</section>
