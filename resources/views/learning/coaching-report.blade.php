@extends('layouts.master')
@section('title', 'Hasil Coaching')
@section('content')
<div class="container-xxl container-p-y">
    <a class="small" href="{{ $coachView ? route('pengajar.pkp.index') : route($training->classroomRoute('manage'), $training) }}"><i class="bx bx-arrow-back me-1"></i>{{ $coachView ? 'Penilaian Coaching' : 'Kelola Ruang Belajar' }}</a>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <h4 class="mt-2 mb-1">{{ $activity->title }}</h4>
            <p class="text-muted mb-0">{{ $training->nama_pelatihan }} &middot; {{ count($activity->coaching_dates ?? []) }} pertemuan &middot; {{ $participants->total() }} peserta</p>
        </div>
        @unless($coachView)
            <a href="{{ route($training->classroomRoute('coaching.export'), [$training, $activity]) }}" class="btn btn-outline-primary">
                <i class="bx bx-download me-1" aria-hidden="true"></i>Ekspor Hasil Coaching
            </a>
        @endunless
    </div>
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @forelse($participants as $participant)
        @php
            $reports = $entries->get($participant->id)?->result['meetings'] ?? [];
            $group = $groupByParticipant[$participant->id] ?? null;
            $approved = collect($reports)->where('status', 'approved')->count();
        @endphp
        <details class="card mb-3">
            <summary class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2" style="cursor:pointer">
                <div>
                    <h5 class="mb-1">{{ $participant->name }}</h5>
                    <small class="text-muted">Coach {{ $group?->grader?->name ?? 'Belum ditetapkan' }}</small>
                </div>
                <span class="badge bg-label-{{ $approved === count($activity->coaching_dates ?? []) ? 'success' : 'warning' }}">{{ $approved }}/{{ count($activity->coaching_dates ?? []) }} selesai</span>
            </summary>
            <div class="card-body pt-0">
                @foreach($activity->coaching_dates ?? [] as $date)
                    @php $report = $reports[$loop->iteration] ?? null; @endphp
                    @php $number = $loop->iteration; @endphp
                    <section class="border rounded p-3 mb-2">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                            <div><strong>Pertemuan {{ $number }}</strong><small class="d-block text-muted">Jadwal {{ \Carbon\Carbon::parse($date)->format('d/m/Y') }}</small></div>
                            <span class="badge bg-label-{{ ($report['status'] ?? '') === 'approved' ? 'success' : 'warning' }}">
                                {{ match($report['status'] ?? null) {'approved' => !empty($report['approval_skipped']) ? 'Selesai otomatis' : 'Disetujui', 'pending' => 'Menunggu konfirmasi', 'rejected' => 'Perlu perbaikan', default => 'Belum dikirim'} }}
                            </span>
                        </div>
                        @if($report)
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <p class="mb-1"><strong>Tanggal pelaksanaan</strong> {{ \Carbon\Carbon::parse($report['date'])->format('d/m/Y') }}</p>
                                    <p class="mb-1 fw-semibold">Rangkuman</p>
                                    <p class="text-break" style="white-space:pre-wrap">{{ $report['summary'] }}</p>
                                    @if(filled($report['note'] ?? null))<p>Catatan coach: {{ $report['note'] }}</p>@endif
                                    @if(isset($report['reviewed_at']))<small class="text-muted">Diperiksa {{ $report['reviewed_at'] }}</small>@endif
                                </div>
                                <div class="col-md-4">
                                    @php $evidence = route($coachView ? 'pengajar.coaching.evidence' : $training->classroomRoute('coaching.evidence'), [$training, $activity, $participant, $number]); @endphp
                                    <a href="{{ $evidence }}" target="_blank" rel="noopener"><img src="{{ $evidence }}" alt="Bukti coaching" loading="lazy" class="img-fluid rounded" style="max-height:160px;object-fit:contain"><span class="d-block small mt-1">Lihat bukti foto</span></a>
                                </div>
                            </div>
                            @if($coachView && $activity->requiresCoachingApproval() && $report['status'] === 'pending')
                                <form method="POST" action="{{ route('pengajar.coaching.review', [$training, $activity, $participant, $number]) }}" class="mt-3 border-top pt-3">
                                    @csrf
                                    <label class="form-label d-block">Catatan Coach (wajib jika perlu perbaikan)
                                        <textarea name="note" class="form-control" maxlength="2000" rows="2"></textarea>
                                    </label>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button name="decision" value="approved" class="btn btn-sm btn-success">Konfirmasi Benar</button>
                                        <button name="decision" value="rejected" class="btn btn-sm btn-outline-warning">Minta Perbaikan</button>
                                    </div>
                                </form>
                            @endif
                        @endif
                    </section>
                @endforeach
            </div>
        </details>
    @empty
        <div class="card card-body text-muted">Belum ada peserta bimbingan.</div>
    @endforelse
    {{ $participants->links() }}
</div>
@endsection
