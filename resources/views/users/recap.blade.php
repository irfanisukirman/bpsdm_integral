@extends('layouts.master')
@section('title', 'Rekap Peserta')

@section('content')
@php
    $recapScopes = [
        'instansi' => 'Instansi Provinsi',
        'kabupaten-kota' => 'Kabupaten/Kota',
        'kementerian' => 'Kementerian',
        'luar-jabar' => 'Luar Jawa Barat',
    ];
    $groupLabel = match ($scope) {
        'kabupaten-kota' => 'Kabupaten/Kota Tempat Kerja',
        'kementerian' => 'Kementerian',
        'luar-jabar' => 'Provinsi Instansi',
        default => 'Perangkat Daerah/Instansi',
    };
    $hasUnit = $scope === 'instansi';
    $hasProvince = $scope === 'luar-jabar';
    $isOrganizerRecap = isset($organizer);
    $usersIndexRoute = $isOrganizerRecap ? 'organizer.participants' : 'users.index';
    $recapExportRoute = $isOrganizerRecap ? 'organizer.participants.recap.export' : 'users.recap.export';
@endphp
<div class="container-xxl flex-grow-1 container-p-y">
    @if($isOrganizerRecap)
        <h1 class="h4 fw-bold mb-1">Kelola User</h1>
        <p class="text-muted mb-4">{{ $organizer->name }}</p>
    @else
    <h4 class="fw-bold py-3 mb-4"><span class="text-muted fw-light">Sistem /</span> Kelola Pengguna</h4>
    @endif
    @include('users.navigation', ['recapActive' => true])

    <section class="card shadow-sm border-0" aria-labelledby="participantRecapTitle">
        <div class="card-body border-bottom">
            <h5 class="fw-bold mb-1" id="participantRecapTitle">Rekap Peserta</h5>
            <p class="text-muted mb-4">Riwayat menampilkan pelatihan dengan presensi hadir, evaluasi peserta, atau kiriman di forum pelatihan.</p>

            <form method="GET" action="{{ route($usersIndexRoute) }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="rekap-peserta">
                @unless($isOrganizerRecap)
                <input type="hidden" name="group" value="{{ $scope }}">
                <div class="col-sm-6 col-xl-3">
                    <div class="form-label fw-semibold">Rekap berdasarkan</div>
                    <div class="d-flex flex-wrap gap-1" aria-label="Rekap berdasarkan wilayah kerja">
                        @foreach($recapScopes as $key => $label)
                            <a class="btn btn-sm {{ $scope === $key ? 'btn-primary' : 'btn-outline-primary' }}"
                               href="{{ route($usersIndexRoute, ['tab' => 'rekap-peserta', 'group' => $key, 'search' => $search ?: null]) }}"
                               @if($scope === $key) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="col-sm-6 col-xl-4">
                    <label class="form-label fw-semibold" for="recapGroup">{{ $groupLabel }}</label>
                    <select class="form-select" name="group_id" id="recapGroup">
                        <option value="">Semua {{ mb_strtolower($groupLabel) }}</option>
                        @foreach($groups as $group)
                            <option value="{{ $group->id }}" @selected($groupId === (int) $group->id)>{{ $group->name }}{{ $group->is_active ? '' : ' (nonaktif)' }}</option>
                        @endforeach
                    </select>
                </div>
                @else
                <div class="col-sm-6 col-xl-7">
                    <div class="form-label fw-semibold">Rekap berdasarkan {{ $groupLabel }}</div>
                    <div class="form-control-plaintext">{{ $organizer->directoryScopeName() ?? 'Lingkup peserta belum ditetapkan' }}</div>
                </div>
                @endunless
                @if($hasUnit)
                    <div class="col-sm-6 col-xl-4">
                        <label class="form-label fw-semibold" for="recapUnit">Unit Kerja / Subunit</label>
                        <select name="unit_id" id="recapUnit" class="form-select">
                            <option value="">Semua unit kerja</option>
                            @foreach($groups as $group)
                                @if($units->where('institution_id', $group->id)->isNotEmpty())
                                    <optgroup label="{{ $group->name }}">
                                        @foreach($units->where('institution_id', $group->id)->sortBy(fn($unit) => $unit->path($units)) as $unit)
                                            <option value="{{ $unit->id }}" data-institution="{{ $group->id }}" @selected($unitId === $unit->id)>{{ $unit->path($units) }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-sm-8 col-xl-3">
                    <label class="form-label fw-semibold" for="recapSearch">Cari Peserta</label>
                    <input type="search" class="form-control" name="search" id="recapSearch" value="{{ $search }}" placeholder="Nama, NIP, atau NIK" maxlength="100">
                </div>
                <div class="col-sm-4 col-xl-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bx bx-search me-1" aria-hidden="true"></i>Tampilkan</button>
                </div>
            </form>
        </div>

        @unless($isOrganizerRecap)
            <section class="px-4 py-3 border-bottom" aria-labelledby="recapTotalsTitle">
                <h6 class="fw-bold mb-1" id="recapTotalsTitle">Jumlah Peserta per Lingkup</h6>
                <p class="small text-muted mb-3">Total tiap lingkup mengikuti kata kunci. Rincian mengikuti semua filter tabel.</p>
                <div class="row g-2">
                    @foreach($recapScopes as $key => $label)
                        <div class="col-6 col-lg-3">
                            <div class="rounded border p-3 h-100 {{ $scope === $key ? 'border-primary' : '' }}">
                                <div class="small">{{ $label }}</div>
                                <div class="fs-4 fw-bold">{{ number_format($scopeTotals[$key], 0, ',', '.') }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <h6 class="fw-bold mt-3 mb-2">Rincian {{ $groupLabel }}</h6>
                @if($groupTotals->isEmpty())
                    <p class="small text-muted mb-0">Tidak ada peserta yang sesuai dengan filter ini.</p>
                @else
                    <ul class="list-group list-group-flush overflow-auto" style="max-height: 16rem">
                        @foreach($groupTotals as $total)
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3">
                                <span>{{ $total['name'] }}</span>
                                <span class="badge bg-label-success text-nowrap">{{ number_format($total['count'], 0, ',', '.') }} peserta</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endunless

        @if(session('recap_export_status'))
            <div class="alert alert-info mx-4 mt-3 mb-0" role="status">{{ session('recap_export_status') }}</div>
        @endif
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3">
            <span class="fw-semibold">{{ number_format($participants->total(), 0, ',', '.') }} peserta</span>
            <div class="d-flex flex-wrap align-items-center gap-3">
                @if((!$isOrganizerRecap && $groupId) || $unitId || $search !== '')
                    <a href="{{ route($usersIndexRoute, ['tab' => 'rekap-peserta', 'group' => $isOrganizerRecap || $hasUnit ? null : $scope]) }}">Hapus filter</a>
                @endif
                <form method="POST" action="{{ route($recapExportRoute, [
                    'group' => $isOrganizerRecap || $hasUnit ? null : $scope,
                    'group_id' => $isOrganizerRecap ? null : ($groupId ?: null),
                    'search' => $search !== '' ? $search : null,
                    'unit_id' => $hasUnit && $unitId ? $unitId : null,
                ]) }}">
                    @csrf
                    <button type="submit" @disabled($isOrganizerRecap && !$participants->total()) class="btn btn-sm btn-outline-primary" aria-describedby="recapExportHelp"><i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Batch Excel</button>
                </form>
            </div>
        </div>
        <p id="recapExportHelp" class="small text-muted px-4 mb-3">Maksimal {{ \App\Services\ParticipantUserRecap::EXPORT_BATCH_SIZE }} peserta per file. Untuk filter yang sama, unduhan berikutnya melanjutkan dari batch terakhir.</p>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 participant-recap-table">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col">NIP</th>
                        <th scope="col">NIK</th>
                        @if($byMunicipality)<th scope="col">Kabupaten/Kota</th>@endif
                        @if($hasProvince)<th scope="col">Provinsi Instansi</th>@endif
                        <th scope="col">{{ $scope === 'kementerian' ? 'Kementerian' : 'Nama Instansi' }}</th>
                        @if($hasUnit)<th scope="col">Unit Kerja / Subunit</th>@endif
                        <th scope="col">Pelatihan yang Diikuti</th>
                        @unless($isOrganizerRecap)
                            <th scope="col">Akses Terakhir</th>
                            <th scope="col">Unduh</th>
                        @endunless
                    </tr>
                </thead>
                <tbody>
                    @forelse($participants as $participant)
                        <tr>
                            <th scope="row" class="fw-semibold">{{ $participant['name'] }}</th>
                            <td class="text-nowrap">{{ $participant['nip'] ?: '—' }}</td>
                            <td class="text-nowrap">{{ $participant['nik'] ?: '—' }}</td>
                            @if($byMunicipality)<td>{{ $participant['municipality'] ?: '—' }}</td>@endif
                            @if($hasProvince)<td>{{ $participant['province'] ?: '-' }}</td>@endif
                            <td>{{ $participant['institution'] ?: '—' }}</td>
                            @if($hasUnit)<td>{{ $participant['unit'] ?: '–' }}</td>@endif
                            <td class="participant-recap-trainings">
                                @if($participant['trainings']->isNotEmpty())
                                    <ul class="mb-0 ps-3">
                                        @foreach($participant['trainings'] as $training)
                                            <li>{{ $training->nama_pelatihan }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-muted">Belum ada aktivitas tercatat</span>
                                @endif
                            </td>
                            @unless($isOrganizerRecap)
                                <td class="text-nowrap">
                                    @if($participant['last_accessed_at'])
                                        <time datetime="{{ $participant['last_accessed_at']->toIso8601String() }}">{{ $participant['last_accessed_at']->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</time>
                                    @else
                                        <span class="text-muted">Belum tercatat</span>
                                    @endif
                                </td>
                                <td><a class="btn btn-sm btn-outline-success text-nowrap" href="{{ route('users.recap.individual-export', $participant['id']) }}" aria-label="Unduh rekap {{ $participant['name'] }}"><i class="bx bx-download me-1" aria-hidden="true"></i>Excel</a></td>
                            @endunless
                        </tr>
                    @empty
                        <tr><td colspan="{{ ($isOrganizerRecap ? 6 : 8) - ($scope === 'kementerian' ? 1 : 0) }}" class="text-center text-muted py-5">Tidak ada peserta yang sesuai dengan filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($participants->hasPages())
            <div class="card-footer">{{ $participants->links() }}</div>
        @endif
    </section>
</div>
@endsection

@push('css')
<style>
    .participant-recap-table { min-width: 760px; }
    .participant-recap-table th, .participant-recap-table td { padding: .85rem 1rem; }
    .participant-recap-trainings { min-width: 230px; }
    .participant-recap-trainings li + li { margin-top: .35rem; }
</style>
@endpush

@push('js')
<script>
    (() => {
        const group = document.getElementById('recapGroup');
        const unit = document.getElementById('recapUnit');
        if (!group || !unit) return;
        const sync = () => {
            for (const option of unit.querySelectorAll('[data-institution]')) {
                option.hidden = option.disabled = !!group.value && option.dataset.institution !== group.value;
                if (option.disabled && option.selected) unit.value = '';
            }
        };
        group.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush