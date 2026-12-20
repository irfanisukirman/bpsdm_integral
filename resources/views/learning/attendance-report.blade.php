@extends('layouts.master')
@section('title', 'Rekap Absensi')
@push('css')
<style>
    .attendance-report, .attendance-report .card { min-width: 0; max-width: 100%; }
    .attendance-report .report-heading { min-width: 0; overflow-wrap: anywhere; }
    .attendance-report .attendance-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; }
    .attendance-report .attendance-stats .card-body { padding: 1rem; overflow-wrap: anywhere; }
    .attendance-report .attendance-table-wrap { overflow-x: auto !important; width: 100%; max-width: 100%; }
    .attendance-report .attendance-table { width: 100%; table-layout: fixed; margin-bottom: 0; }
    .attendance-report .attendance-table th, .attendance-report .attendance-table td { padding: .8rem .65rem; white-space: normal; overflow-wrap: anywhere; }
    .attendance-report .attendance-table th:first-child, .attendance-report .attendance-table td:first-child { padding-left: 1rem; }
    .attendance-report .attendance-table th:last-child, .attendance-report .attendance-table td:last-child { padding-right: 1rem; }
    .attendance-report .participant-nip { display: block; font-size: .78rem; margin-top: .2rem; overflow-wrap: anywhere; }
    .attendance-report .badge { white-space: normal; max-width: 100%; line-height: 1.35; text-align: left; }
    .attendance-report .attendance-action { max-width: 100%; white-space: normal; padding: .4rem .55rem; }
    .attendance-report .attendance-metrics { display: flex; flex-wrap: wrap; gap: .2rem .65rem; margin-bottom: .35rem; font-size: .82rem; }
    .attendance-report .card-footer .pagination { flex-wrap: wrap; margin-bottom: 0; }
    @media (max-width: 991.98px) {
        .attendance-report .attendance-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 767.98px) {
        .attendance-report .attendance-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .attendance-report .attendance-table colgroup { display: none; }
        .attendance-report .attendance-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        .attendance-report .attendance-table, .attendance-report .attendance-table tbody { display: block; }
        .attendance-report .attendance-table tbody { padding: .75rem; }
        .attendance-report .attendance-table tr { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); border: 1px solid var(--integral-border, #dce4df); border-radius: .6rem; margin-bottom: .7rem; padding: .75rem; gap: .75rem; }
        .attendance-report .attendance-table td { display: block; min-width: 0; border: 0; padding: 0 !important; }
        .attendance-report .attendance-table td::before { content: attr(data-label); display: block; font-size: .72rem; font-weight: 600; color: var(--bs-secondary-color, #687a86); margin-bottom: .2rem; }
        .attendance-report .attendance-table .participant-cell, .attendance-report .attendance-table .reason-cell, .attendance-report .attendance-table .empty-cell { grid-column: 1 / -1; }
        .attendance-report .attendance-table .number-cell { display: none; }
        .attendance-report .attendance-table .empty-cell::before { display: none; }
        .attendance-report .attendance-action { min-height: 40px; }
    }
</style>
@endpush
@section('content')
<div class="container-xxl container-p-y attendance-report">
    <a href="{{ route($training->classroomRoute('manage'), $training) }}" class="small"><i class="bx bx-arrow-back me-1"></i>Kelola Ruang Belajar</a>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="report-heading"><h4 class="mt-2 mb-1">{{ $activity->title }}</h4>
            <p class="text-muted mb-0">{{ $training->nama_pelatihan }} &middot; {{ $window['date'] ? \Carbon\Carbon::parse($window['date'])->format('d/m/Y') : 'Jadwal belum tersedia' }}</p></div>
        <a href="{{ route($training->classroomRoute('attendance.export'), [$training, $activity]) }}" class="btn btn-primary"><i class="bx bx-download me-1"></i>Unduh Rekap Excel</a>
    </div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    <div class="attendance-stats mb-3">
        @foreach(['Peserta' => [$participants->total(), 'primary'], 'Hadir' => [$counts->get('hadir', 0), 'success'], 'Izin' => [$counts->get('izin', 0), 'warning'], 'Sakit' => [$counts->get('sakit', 0), 'danger'], 'Belum mengisi' => [$participants->total() - $counts->sum(), 'secondary']] as $label => [$total, $color])
            <div class="card card-body"><span class="text-muted small">{{ $label }}</span><h3 class="mb-0 text-{{ $color }}">{{ $total }}</h3></div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-header"><h5 class="mb-1">Rekap Kehadiran Peserta</h5><small class="text-muted">Nilai dan predikat dihitung dari {{ $columns->count() }} {{ $training->isPublicProgram() ? 'aktivitas absensi' : 'hari jadwal pelatihan' }}. Hadir dihitung sebagai kehadiran.</small></div>
        <div class="table-responsive attendance-table-wrap">
            <table class="table table-hover align-middle attendance-table">
                <colgroup><col style="width:5%"><col style="width:24%"><col style="width:20%"><col style="width:21%"><col style="width:19%"><col style="width:11%"></colgroup>
                <thead><tr><th scope="col">No.</th><th scope="col">Peserta</th><th scope="col">Absensi (WIB)</th><th scope="col">Keterangan</th><th scope="col">Nilai &amp; Predikat</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                    @forelse($participants as $participant)
                        @php
                            $entry = $entries->get($participant->id);
                            $status = \App\Services\LearningAttendance::status($entry);
                            $recap = $recaps->get($participant->id);
                        @endphp
                        <tr>
                            <td class="number-cell text-muted">{{ $participants->firstItem() + $loop->index }}</td>
                            <td class="participant-cell" data-label="Peserta"><span class="fw-semibold">{{ $participant->name }}</span><span class="participant-nip text-muted">{{ $participant->nip_nik }}</span></td>
                            <td data-label="Absensi (WIB)"><span class="badge bg-label-{{ ['hadir' => 'success', 'izin' => 'warning', 'sakit' => 'danger'][$status] ?? 'secondary' }}">{{ ucfirst($status ?? 'belum mengisi') }}</span><small class="d-block mt-1 text-muted">{{ $entry?->automatic_completed_at?->format('d/m/Y H:i') ?? '-' }}</small></td>
                            <td class="reason-cell" data-label="Keterangan">{{ $entry?->result['keterangan'] ?? '-' }}</td>
                            <td data-label="Nilai &amp; Predikat"><div class="attendance-metrics"><span class="text-muted">Hadir {{ $recap['present'] }}/{{ $columns->count() }}</span><strong>{{ $recap['score'] }}/100</strong></div><span class="badge bg-label-{{ match($recap['predicate']) {'SANGAT BAIK', 'BAIK' => 'success', 'CUKUP' => 'warning', default => 'danger'} }}">{{ $recap['predicate'] }}</span></td>
                            <td data-label="Aksi">
                                @if($status)
                                    <button type="button" class="btn btn-sm btn-outline-danger attendance-action" data-bs-toggle="modal" data-bs-target="#resetAttendanceModal" data-reset-url="{{ route($training->classroomRoute('attendance.reset'), [$training, $activity, $participant]) }}" data-participant-name="{{ $participant->name }}"><i class="bx bx-reset" aria-hidden="true"></i> Reset</button>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-cell text-center text-muted">Belum ada peserta.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">{{ $participants->links() }}</div>
    </div>
    <div class="modal fade" id="resetAttendanceModal" tabindex="-1" aria-labelledby="resetAttendanceTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content">
                @csrf
                @method('DELETE')
                <div class="modal-header"><h5 class="modal-title" id="resetAttendanceTitle">Reset Absensi Peserta</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                <div class="modal-body">
                    <p>Reset absensi <strong data-reset-name></strong>?</p>
                    <p class="text-muted mb-0">Status, waktu, keterangan, dan penyelesaian absensi {{ $training->isPublicProgram() ? 'aktivitas ini' : 'pada tanggal ini' }} akan dihapus. Peserta dapat mengisi ulang selama jadwal absensi dibuka.</p>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger" disabled>Reset Absensi</button></div>
            </form>
        </div>
    </div>
</div>
@endsection
@push('js')
<script>
    document.getElementById('resetAttendanceModal').addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        const modal = event.currentTarget;
        if (!button?.dataset.resetUrl) return;
        modal.querySelector('form').action = button.dataset.resetUrl;
        modal.querySelector('[data-reset-name]').textContent = button.dataset.participantName;
        modal.querySelector('button[type="submit"]').disabled = false;
    });
</script>
@endpush
