@extends('layouts.master')

@section('title', 'Daftar Pengajar / Narasumber')

@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('trainings.manage', $training) }}" class="btn btn-outline-secondary btn-sm mb-3">
        <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Kelola Pelatihan
    </a>
    <h4 class="fw-bold mb-1">Daftar Pengajar / Narasumber</h4>
    <p class="text-muted mb-4">{{ $training->nama_pelatihan }}</p>

    @foreach($speakers as $speaker)
        @php($available = collect($speaker['files'])->where('available', true)->count())
        <section class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h5 class="mb-1">{{ $speaker['teacher']->name }}</h5>
                        <p class="mb-0 text-muted">{{ $speaker['biodata']['Instansi'] }} · {{ $available }} dari {{ count($speaker['files']) }} berkas tersedia</p>
                    </div>
                    <a href="{{ route('trainings.speakers.download', [$training, $speaker['teacher']]) }}" class="btn btn-outline-primary">
                        <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Kelengkapan (ZIP)
                    </a>
                </div>
                <details class="mt-3">
                    <summary class="fw-semibold text-primary">Lihat Biodata dan Berkas</summary>
                    <dl class="row mt-3">
                        @foreach($speaker['biodata'] as $label => $value)
                            <dt class="col-sm-4 col-lg-3">{{ $label }}</dt>
                            <dd class="col-sm-8 col-lg-9 text-break" style="white-space: pre-line">{{ $value }}</dd>
                        @endforeach
                    </dl>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead><tr><th scope="col">Bagian</th><th scope="col">Berkas</th><th scope="col" class="text-center">Unduh</th></tr></thead>
                            <tbody>
                                @foreach($speaker['files'] as $key => $file)
                                    <tr>
                                        <td>{{ $file['section'] }}</td>
                                        <td>{{ $file['label'] }}</td>
                                        <td class="text-center">
                                            @if($file['available'])
                                                <a href="{{ route('trainings.speakers.file', [$training, $speaker['teacher'], $key]) }}"
                                                   class="btn btn-sm btn-icon btn-outline-primary" title="Unduh {{ $file['label'] }}" aria-label="Unduh {{ $file['label'] }}">
                                                    <i class="bx bx-download" aria-hidden="true"></i>
                                                </a>
                                            @else
                                                <span class="text-muted" title="Belum tersedia" aria-label="Belum tersedia">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </section>
    @endforeach

    @if($manualSpeakers->isNotEmpty())
        <section class="card">
            <div class="card-body">
                <h5>Pengajar tanpa akun terhubung</h5>
                <ul class="mb-0">
                    @foreach($manualSpeakers as $name => $sessions)
                        <li>{{ $name }} · {{ $sessions->count() }} sesi</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @elseif($speakers->isEmpty())
        <div class="alert alert-info">Belum ada pengajar atau narasumber di jadwal pelatihan ini.</div>
    @endif
</div>
@endsection
