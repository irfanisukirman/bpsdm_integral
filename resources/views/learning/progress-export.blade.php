<section class="card card-body mb-4">
    <h5 class="mb-1">Ekspor Progres Peserta</h5>
    <p class="small text-muted mb-3">Pilih kelompok peserta untuk mengunduh waktu penyelesaian dan nilai setiap aktivitas di Excel.</p>
    <div class="row g-3">
        @foreach([
            'perangkat-daerah' => ['Perangkat Daerah / Instansi', $workplaces],
            'kabupaten-kota' => ['Kabupaten/Kota Instansi', $municipalities],
        ] as $group => [$label, $options])
            <form class="col-md-6" method="GET" action="{{ route($training->classroomRoute('progress.export'), [$training, $group]) }}">
                <label class="form-label" for="export-{{ $group }}">{{ $label }}</label>
                <div class="input-group">
                    <select id="export-{{ $group }}" name="selected_group" class="form-select">
                        <option value="">Semua {{ $label }}</option>
                        @foreach($options as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-outline-primary" aria-label="Unduh Excel berdasarkan {{ $label }}"><i class="bx bx-download me-1" aria-hidden="true"></i>Excel</button>
                </div>
            </form>
        @endforeach
    </div>
</section>
