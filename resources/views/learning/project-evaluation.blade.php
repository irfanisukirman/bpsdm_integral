@extends('layouts.master')
@section('title', 'Form Penilaian Mini Project')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('pengajar.assessments.show', [$training, $activity]) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Kelompok</a>
    <h4 class="mt-2 mb-1">Form Penilaian Presentasi Individual Mini Project</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }} &middot; {{ $activity->title }}</p>
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if($report?->path)
        @php($reportUrl = route('pengajar.assessments.project.report', [$training, $activity, $participant]))
        <section class="card card-body mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div><h5 class="mb-1">Laporan Peserta</h5><p class="small mb-0 text-break">{{ $report->filename }}</p></div>
                <a class="btn btn-sm btn-outline-primary" href="{{ $reportUrl }}" target="_blank" rel="noopener">Buka di Tab Baru</a>
            </div>
            <iframe src="{{ $reportUrl }}" title="Laporan Mini Project peserta" class="w-100 border rounded" style="height: min(65vh, 42rem)"></iframe>
        </section>
    @else
        <p class="alert alert-warning">Peserta belum mengunggah laporan. Penilaian dapat disimpan setelah laporan tersedia.</p>
    @endif
    <form method="POST" action="{{ route('pengajar.assessments.project.update', [$training, $activity, $participant]) }}">
        @csrf @method('PUT')
        @if($report?->path)
            <input type="hidden" name="report_version" value="{{ hash('sha256', $report->path) }}">
        @endif
        <section class="card card-body mb-3">
            <h5>Identitas Peserta dan Penilaian</h5>
            <dl class="row">
                <dt class="col-sm-4">Nama Peserta</dt><dd class="col-sm-8">{{ $participant->name }}</dd>
                <dt class="col-sm-4">NIP/NIK</dt><dd class="col-sm-8">{{ $participant->nip_nik ?? '-' }}</dd>
                <dt class="col-sm-4">Jabatan</dt><dd class="col-sm-8">{{ $participant->jabatan ?? $participant->user?->jabatan ?? '-' }}</dd>
                <dt class="col-sm-4">Unit Kerja / Perangkat Daerah</dt><dd class="col-sm-8">{{ $participant->instansi ?? $participant->user?->instansi ?? '-' }}</dd>
                <dt class="col-sm-4">Kelompok</dt><dd class="col-sm-8">{{ $group->name }}</dd>
                <dt class="col-sm-4">Evaluator</dt><dd class="col-sm-8">{{ auth()->user()->name }}</dd>
            </dl>
            <div class="row g-3">
                <label class="col-md-7"><span class="form-label">Judul Mini Project</span><input class="form-control" name="project_title" maxlength="255" value="{{ old('project_title', $evaluation['project_title'] ?? '') }}" required></label>
                <label class="col-md-5"><span class="form-label">Lokasi / Paket Pekerjaan</span><input class="form-control" name="project_location" maxlength="255" value="{{ old('project_location', $evaluation['project_location'] ?? '') }}"></label>
                <label class="col-md-4"><span class="form-label">NDH</span><input class="form-control" name="ndh" maxlength="30" value="{{ old('ndh', $evaluation['ndh'] ?? '') }}"></label>
                <label class="col-md-5"><span class="form-label">Tanggal dan Waktu Penilaian (WIB)</span><input class="form-control" type="datetime-local" name="evaluated_at" value="{{ old('evaluated_at', $evaluation['evaluated_at'] ?? now('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required></label>
            </div>
        </section>
        <p class="small text-muted">Alokasi waktu presentasi 15&ndash;20 menit dan tanya jawab 10&ndash;15 menit. Beri skor 0&ndash;100 untuk setiap indikator.</p>
        <section class="card card-body mb-3" aria-labelledby="project-score-guide">
            <h6 class="fw-semibold mb-0" id="project-score-guide">Pedoman Interpretasi Nilai</h6>
            <p class="small text-muted mt-2 mb-0">90&ndash;100 Sangat Baik, 80&ndash;89 Baik, 70&ndash;79 Cukup, 60&ndash;69 Kurang, dan 0&ndash;59 Sangat Kurang.</p>
        </section>
        @php($index = 0)
        @foreach($rubric as $section => $indicators)
            <section class="card mb-3">
                <div class="card-header"><h5 class="mb-0">{{ $section }} ({{ array_sum(array_column($indicators, 2)) }}%)</h5></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th scope="col">Kriteria dan Indikator</th><th scope="col">Bobot</th><th scope="col">Skor (0 - 100)</th></tr></thead>
                        <tbody>
                            @foreach($indicators as [$criterion, $description, $weight])
                                <tr>
                                    <th scope="row">{{ $criterion }}<small class="d-block text-muted fw-normal">{{ $description }}</small></th>
                                    <td>{{ $weight }}%</td>
                                    <td><input class="form-control" style="min-width:6rem" type="number" name="scores[{{ $index }}]" min="0" max="100" step="0.01" required
                                               aria-label="Skor {{ $criterion }}" value="{{ old('scores.'.$index, $evaluation['scores'][$index] ?? '') }}"></td>
                                </tr>
                                @php($index++)
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
        <section class="card card-body mb-3">
            <h5>Umpan Balik dan Rekomendasi</h5>
            @foreach(['strengths' => 'Kekuatan utama Mini Project', 'improvements' => 'Aspek teknis yang perlu diperbaiki', 'application' => 'Rekomendasi penerapan di tempat kerja', 'follow_up' => 'Catatan tindak lanjut'] as $field => $label)
                <label class="d-block mb-3"><span class="form-label">{{ $label }}</span><textarea class="form-control" name="{{ $field }}" rows="2" maxlength="5000">{{ old($field, $evaluation[$field] ?? '') }}</textarea></label>
            @endforeach
            <label class="d-block mb-3"><span class="form-label">Rekomendasi Evaluator</span>
                <select class="form-select" name="recommendation" required>
                    <option value="">Pilih rekomendasi</option>
                    <option value="achieved" @selected(old('recommendation', $evaluation['recommendation'] ?? '') === 'achieved')>Memenuhi capaian presentasi Mini Project</option>
                    <option value="revise" @selected(old('recommendation', $evaluation['recommendation'] ?? '') === 'revise')>Memerlukan perbaikan atau penyempurnaan</option>
                </select>
            </label>
            @if(isset($evaluation['score']))
                <p class="fw-semibold">Nilai akhir tersimpan {{ number_format($evaluation['score'], 2, ',', '.') }} / 100</p>
            @endif
        </section>
        <section class="card card-body mb-3">
            <h5 class="mb-1">Komponen Nilai Pelatihan</h5>
            <p class="small text-muted mb-3">Kedua skor masuk ke rekap sebagai komponen terpisah dari nilai Mini Project.</p>
            <div class="row g-3">
                @foreach(['field_study' => 'Presentasi Studi Lapang (25%)', 'mastery' => 'Penguasaan Materi (10%)'] as $key => $label)
                    <label class="col-sm-6">
                        <span class="form-label">{{ $label }}</span>
                        <input class="form-control" type="number" name="{{ $key }}" min="0" max="100" step="0.01" required
                               placeholder="Skor (0 - 100)" value="{{ old($key, $report?->summary_scores[$key] ?? '') }}">
                    </label>
                @endforeach
            </div>
        </section>
        <div><button class="btn btn-primary" @disabled(!$report?->path)>Simpan Penilaian</button></div>
    </form>
</div>
@endsection
