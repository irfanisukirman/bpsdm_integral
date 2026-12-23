<button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#learningProgressExport">
    <i class="bx bx-download me-1" aria-hidden="true"></i>Ekspor Progres Peserta
</button>

<div class="modal fade" id="learningProgressExport" tabindex="-1" aria-labelledby="learningProgressExportTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="learningProgressExportTitle">Ekspor Progres Peserta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Pilih instansi atau kabupaten/kota untuk mengunduh waktu penyelesaian, nilai aktivitas, serta rincian unit kerja dan subunit peserta di Excel.</p>
                <div class="d-grid gap-3">
                    @foreach([
                        'perangkat-daerah' => ['Perangkat Daerah / Instansi', $workplaces],
                        'kabupaten-kota' => ['Kabupaten/Kota Instansi', $municipalities],
                    ] as $group => [$label, $options])
                        <form method="GET" action="{{ route($training->classroomRoute('progress.export'), [$training, $group]) }}">
                            <label class="form-label" for="export-{{ $group }}">{{ $label }}</label>
                            <div class="input-group">
                                <select id="export-{{ $group }}" name="selected_group" class="form-select">
                                    <option value="">Semua {{ $label }}</option>
                                    @foreach($options as $option)
                                        <option value="{{ $option }}">{{ $option }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-outline-primary" aria-label="Unduh Excel berdasarkan {{ $label }}">
                                    <i class="bx bx-download me-1" aria-hidden="true"></i>Excel
                                </button>
                            </div>
                        </form>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
