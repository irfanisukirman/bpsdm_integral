@extends('layouts.master')
@section('title', 'Evaluasi Level 2 PKP')
@section('content')
@php
    $ranked = $rows->whereNotNull('rank')->sortBy('rank')->values();
    $format = fn ($value) => $value === null ? '-' : number_format($value, 2, ',', '.');
@endphp
<div class="container-xxl container-p-y">
    <a href="{{ route('trainings.manage', $training) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kelola Pelatihan</a>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mt-2 mb-4">
        <div><h4 class="mb-1">Evaluasi Level 2 PKP</h4><p class="mb-0 text-muted">{{ $training->nama_pelatihan }}</p></div>
        <div class="d-flex flex-wrap gap-2">
            @unless($meeting)<a class="btn btn-outline-primary" href="{{ route('evall2.pkp.academic', $training) }}">Pemetaan Akademik</a>@endunless
            <a class="btn btn-outline-primary" href="{{ route('trainings.execution-notes.index', [$training, 'tab' => 'penilaian-pkp']) }}">Catatan dan Penilaian</a>
            <a class="btn btn-primary" href="#hasil-rapat">Hasil Rapat</a>
        </div>
    </div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="card mb-4">
        <div class="card-header border-bottom d-flex flex-wrap justify-content-between gap-2">
            <div><h5 class="mb-1">0. ALL &middot; Rekapitulasi Nilai</h5><p class="small text-muted mb-0">Seluruh skor berbobot tampil setelah penilaiannya lengkap dan dikirim.</p></div>
            <span class="badge bg-label-success align-self-start">{{ $ranked->count() }} / {{ $rows->count() }} peserta lengkap</span>
        </div>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Rekapitulasi Nilai PKP">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr>
                    <th scope="col">Peserta</th><th scope="col">NDH</th><th scope="col">Coach</th>
                    @foreach($sections as $definition)
                        <th scope="col" class="text-center">{{ $definition['label'] }} <small class="d-block text-muted">{{ array_sum(array_column($definition['fields'], 1)) }}%</small></th>
                    @endforeach
                    <th scope="col" class="text-nowrap">Nilai Akhir</th><th scope="col">Kualifikasi</th>
                    <th scope="col" class="text-nowrap">Rank Awal</th><th scope="col" class="text-nowrap">Rank Sosiometri</th><th scope="col">Rank Final</th>
                </tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <th scope="row" style="min-width: 12rem">{{ $row['name'] }}</th>
                            <td>{{ $row['ndh'] ?? '-' }}</td><td>{{ $row['coach'] ?? '-' }}</td>
                            @foreach($sections as $section => $def)
                                <td class="text-center">{{ $format($row['totals'][$section]) }}</td>
                            @endforeach
                            <td class="fw-semibold text-success">{{ $format($row['final']) }}</td>
                            <td>{{ $row['predicate'] ?? 'Belum Lengkap' }}</td>
                            <td class="text-center">{{ $row['rank'] ?? '-' }}</td>
                            <td class="text-center">{{ $format($row['sociometry_rank']) }}</td>
                            <td class="text-center">{{ $row['final_rank'] ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="text-center text-muted">Belum ada peserta yang disetujui.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card mb-4" id="hasil-rapat" style="scroll-margin-top:5rem">
        <div class="card-header border-bottom">
            <h5 class="mb-1">Hasil Rapat</h5>
            <p class="text-muted small mb-0">{{ $meeting ? 'Ditetapkan oleh '.$meeting['by'].' pada '.$meeting['at'] : 'Urutan awal berdasarkan nilai akhir. Pada nilai seri, peringkat sosiometri yang lebih baik didahulukan.' }}</p>
        </div>
        @if($meeting)
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th scope="col">Peringkat Final</th><th scope="col">Nama Peserta</th><th scope="col">NDH</th><th scope="col">Nilai Akhir</th><th scope="col">Kualifikasi</th></tr></thead>
                    <tbody>
                        @foreach($rows->sortBy('final_rank') as $row)
                            <tr><td>{{ $row['final_rank'] }}</td><th scope="row">{{ $row['name'] }}</th><td>{{ $row['ndh'] ?? '-' }}</td><td>{{ $format($row['final']) }}</td><td>{{ $row['predicate'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form class="card-body" method="POST" action="{{ route('evall2.pkp.reopen', $training) }}">
                @csrf
                <label class="form-label" for="pkpReopenReason">Alasan membuka kembali hasil rapat</label>
                <textarea class="form-control mb-2" id="pkpReopenReason" name="reason" rows="2" maxlength="1000" required></textarea>
                <button class="btn btn-outline-warning">Buka untuk Koreksi</button>
            </form>
        @elseif($ranked->isNotEmpty() && $ranked->count() === $rows->count())
            <form class="card-body" method="POST" action="{{ route('evall2.pkp.finalize', $training) }}">
                @csrf
                <div class="row g-3 mb-3">
                    @foreach($ranked->take(3) as $index => $default)
                        <label class="col-md-4">
                            <span class="form-label">Peringkat {{ $index + 1 }}</span>
                            <select name="top[]" class="form-select" required>
                                @foreach($ranked as $candidate)
                                    <option value="{{ $candidate['id'] }}" @selected((string) old('top.'.$index, $default['id']) === (string) $candidate['id'])>
                                        {{ $candidate['name'] }} ({{ $format($candidate['final']) }})
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <label class="form-label" for="pkpMeetingReason">Catatan keputusan rapat</label>
                <textarea class="form-control mb-3" id="pkpMeetingReason" name="reason" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea>
                <button class="btn btn-primary" onclick="return confirm('Tetapkan nilai dan peringkat hasil rapat?')">Tetapkan Hasil Rapat</button>
            </form>
        @else
            <div class="card-body text-muted">Lengkapi penilaian semua peserta agar hasil rapat bisa ditetapkan.</div>
        @endif
    </section>

    <details class="card card-body">
        <summary class="fw-semibold">Riwayat Penilaian dan Keputusan</summary>
        <div class="list-group list-group-flush mt-2">
            @forelse($changes as $change)
                <div class="list-group-item px-0">
                    <strong>{{ $change->action }}</strong>
                    <span class="small text-muted d-block">{{ $change->actor_name }} &middot; {{ $change->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</span>
                    @if($change->reason)<span class="d-block">{{ $change->reason }}</span>@endif
                    @if($change->changes)
                        <details class="mt-2">
                            <summary class="small text-primary">Lihat perubahan</summary>
                            @foreach($change->changes as $label => $values)
                                <div class="small mt-1">
                                    <strong>{{ $label }}</strong>
                                    @if(is_array($values))
                                        <ul class="mb-1 ps-3">
                                            @forelse($values as $key => $value)
                                                <li>@if(!is_int($key)){{ $key }} &middot; @endif{{ is_array($value) ? implode(' / ', array_filter($value, fn ($item) => $item !== null)) : ($value ?? '-') }}</li>
                                            @empty<li>-</li>@endforelse
                                        </ul>
                                    @else
                                        <span class="ms-1">{{ $values }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </details>
                    @endif
                </div>
            @empty
                <p class="mb-0 mt-2 text-muted">Belum ada perubahan.</p>
            @endforelse
        </div>
        @if($changes->hasPages())<div class="mt-3">{{ $changes->links() }}</div>@endif
    </details>
</div>
@endsection
