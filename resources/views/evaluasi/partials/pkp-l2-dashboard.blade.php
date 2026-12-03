@php($formatPkp = fn ($value) => $value === null ? '-' : number_format((float) $value, 2, ',', '.'))
<section class="card border-0 shadow-sm mb-4">
    <div class="card-header border-bottom d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h5 class="fw-bold mb-1">Komponen Nilai Level 2 PKP</h5>
            <p class="text-muted small mb-0">Rerata kontribusi berbobot dihitung dari peserta yang nilainya sudah lengkap pada setiap komponen.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge {{ $pkpLevel2['finalized'] ? 'bg-label-success' : 'bg-label-warning' }}">
                {{ $pkpLevel2['finalized'] ? 'Hasil Rapat Ditetapkan' : 'Penilaian Berjalan' }}
            </span>
            <a href="{{ route('evall2.pkp.index', $training) }}" class="btn btn-sm btn-outline-primary no-print">Buka Rekap PKP</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th scope="col">Komponen</th><th scope="col" class="text-end">Bobot</th><th scope="col" class="text-end">Peserta Lengkap</th><th scope="col" class="text-end">Rerata Kontribusi</th></tr></thead>
            <tbody>
                @foreach($pkpLevel2['components'] as $component)
                    <tr>
                        <th scope="row">{{ $component['label'] }}</th>
                        <td class="text-end">{{ $component['weight'] }}%</td>
                        <td class="text-end">{{ $component['count'] }} / {{ $pkpLevel2['total'] }}</td>
                        <td class="text-end fw-semibold">{{ $formatPkp($component['average']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <section class="card shadow-sm h-100">
            <div class="card-header border-bottom">
                <h5 class="mb-1">{{ $pkpLevel2['finalized'] ? 'Peringkat Final' : 'Peringkat Sementara' }}</h5>
                <p class="text-muted small mb-0">{{ $pkpLevel2['finalized'] ? 'Tiga peringkat teratas yang ditetapkan saat rapat.' : 'Tiga peringkat teratas berdasarkan nilai yang lengkap.' }}</p>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th scope="col">Rank</th><th scope="col">Peserta</th><th scope="col" class="text-end">Nilai Akhir</th></tr></thead>
                    <tbody>
                        @forelse($pkpLevel2['leaders'] as $row)
                            <tr><td>{{ $pkpLevel2['finalized'] ? $row['final_rank'] : $row['rank'] }}</td><th scope="row">{{ $row['name'] }}</th><td class="text-end">{{ $formatPkp($row['final']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted text-center py-4">Belum ada nilai akhir.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <div class="col-lg-5">
        <section class="card shadow-sm h-100">
            <div class="card-header border-bottom"><h5 class="mb-0">Kualifikasi Peserta</h5></div>
            <div class="card-body">
                @forelse($pkpLevel2['predicates'] as $predicate => $count)
                    <div class="d-flex justify-content-between border-bottom py-2"><span>{{ $predicate }}</span><strong>{{ $count }}</strong></div>
                @empty
                    <p class="text-muted mb-0">Kualifikasi tersedia setelah nilai akhir dihitung.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
