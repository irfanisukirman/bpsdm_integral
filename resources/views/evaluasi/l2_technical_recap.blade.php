@extends('layouts.master')
@section('title', 'Rekap Nilai Level 2 Teknis')

@section('content')
@php
    $formatScore = fn ($score) => $score === null ? '-' : number_format((float) $score, 2, ',', '.');
    $ready = array_sum($weights) === 100;
@endphp
<div class="container-xxl container-p-y">
    <a class="small" href="{{ route('trainings.manage', $training) }}"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Kelola Pelatihan</a>
    <h4 class="mt-2 mb-1">Rekap Nilai Level 2 Teknis</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }}</p>

    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="row g-2 g-md-3 mb-3">
        @foreach([
            'Nilai Lengkap' => $finalScores->count().' / '.$rows->count(),
            'Rata-rata' => $formatScore($finalScores->avg()),
            'Nilai Tertinggi' => $formatScore($finalScores->max()),
            'Nilai Terendah' => $formatScore($finalScores->min()),
        ] as $label => $value)
            <div class="col-6 col-lg-3">
                <div class="card card-body p-3 h-100">
                    <small class="text-muted">{{ $label }}</small>
                    <strong class="fs-4 text-success">{{ $value }}</strong>
                </div>
            </div>
        @endforeach
    </div>

    <section class="card">
        <div class="card-header border-bottom">
            <h5 class="mb-1">Rekapitulasi Nilai Peserta</h5>
            <p class="small text-muted mb-0">{{ $ready ? 'Nilai akhir tampil setelah seluruh komponen berbobot terisi.' : 'Nilai akhir tersedia setelah pengaturan bobot lengkap.' }}</p>
        </div>
        <div class="table-responsive" role="region" tabindex="0" aria-label="Rekap nilai peserta teknis">
            <table class="table table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">No.</th>
                        <th scope="col" style="min-width:12rem">Peserta <small class="d-block text-muted">NIP/NIK</small></th>
                        <th scope="col" class="text-center">Pretest
                            @if($phaseTitles->has('pretest'))<small class="d-block text-muted">{{ $phaseTitles->get('pretest') }}</small>@endif
                        </th>
                        @foreach($components as $key => $label)
                            <th scope="col" class="text-center text-break" style="min-width:8rem">
                                {{ $label }}
                                @if($phaseTitles->has($key))<small class="d-block text-muted">{{ $phaseTitles->get($key) }}</small>@endif
                                @if(isset($weights[$key]))<small class="d-block text-muted">{{ $weights[$key] }}%</small>@endif
                            </th>
                        @endforeach
                        <th scope="col" class="text-center text-nowrap">Nilai Akhir</th>
                        <th scope="col" class="text-nowrap">Predikat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <th scope="row">{{ $row['participant']->name }}<small class="d-block text-muted fw-normal">{{ $row['participant']->nip_nik ?? '-' }}</small></th>
                            <td class="text-center">{{ $formatScore($row['pretest']) }}</td>
                            @foreach($components as $key => $label)
                                <td class="text-center">{{ $formatScore($row['scores'][$key]) }}</td>
                            @endforeach
                            <td class="text-center fw-bold text-success">{{ $formatScore($row['final']) }}</td>
                            <td>
                                @if($row['predicate'] !== null)
                                    <span class="text-nowrap">{{ $row['predicate'] }}</span>
                                    @if($row['passed'] !== null)
                                        <span class="badge d-table mt-1 {{ $row['passed'] ? 'bg-label-success' : 'bg-label-warning' }}">{{ $row['passed'] ? 'Lulus' : 'Belum Lulus' }}</span>
                                    @endif
                                @else
                                    <span class="text-muted text-nowrap">{{ $ready ? 'Nilai belum lengkap' : '-' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($components) + 5 }}" class="text-center text-muted py-4">Belum ada peserta yang disetujui.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
