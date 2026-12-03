@php($formatL2Score = fn ($value) => $value === null ? '-' : number_format($value, 1, ',', '.'))
<section class="card border-0 shadow-sm mb-4">
    <div class="card-header border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-1">Komponen Nilai Level 2 Teknis</h5>
            <p class="small text-muted mb-0">Nilai dari rekap Level 2 dan aktivitas Ruang Belajar. Rerata dihitung dari peserta yang sudah punya nilai pada tiap komponen.</p>
        </div>
        <a class="btn btn-sm btn-outline-primary no-print" href="{{ route('evall2.index', $training) }}">Buka Rekap Nilai</a>
    </div>
    <div class="card-body border-bottom">
        <div class="row g-3">
            <div class="col-6 col-lg-3">
                <small class="text-muted d-block">Rerata Nilai Akhir Berbobot</small>
                <strong class="fs-5 text-success">{{ $formatL2Score($technicalLevel2['final_average']) }}</strong>
            </div>
            <div class="col-6 col-lg-3">
                <small class="text-muted d-block">Peserta dengan Nilai Akhir</small>
                <strong class="fs-5">{{ $technicalLevel2['final_count'] }} / {{ $technicalLevel2['total'] }}</strong>
            </div>
            @if($technicalLevel2['passed'] !== null)
                <div class="col-6 col-lg-3"><small class="text-muted d-block">Lulus</small><strong class="fs-5">{{ $technicalLevel2['passed'] }}</strong></div>
                <div class="col-6 col-lg-3"><small class="text-muted d-block">Belum Lulus</small><strong class="fs-5">{{ $technicalLevel2['failed'] }}</strong></div>
            @endif
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th scope="col">Komponen</th><th scope="col" class="text-end">Bobot</th><th scope="col" class="text-end">Peserta Dinilai</th><th scope="col" class="text-end">Rerata</th></tr></thead>
            <tbody>
                @foreach($technicalLevel2['components'] as $component)
                    <tr>
                        <th scope="row">{{ $component['label'] }}</th>
                        <td class="text-end">{{ $component['weight'] === null ? '-' : $component['weight'].'%' }}</td>
                        <td class="text-end">{{ $component['count'] }} / {{ $technicalLevel2['total'] }}</td>
                        <td class="text-end fw-semibold">{{ $formatL2Score($component['average']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
