@php
    $reports = $entry?->result['meetings'] ?? [];
    $coachingDates = $activity->coaching_dates ?? [];
    $approvedCount = collect($reports)->where('status', 'approved')->count();
@endphp
@if($preview)
    <p class="small text-muted">{{ $simulate ? 'Simulasikan proses coaching. Hasil hanya berlaku sementara di sesi ini.' : 'Pratinjau jadwal coaching dan formulir laporan.' }}</p>
@elseif(!$group)
    <p class="alert alert-warning mb-0">Pembagian coach belum ditetapkan. Hubungi pengelola pelatihan.</p>
@endif
@if($preview || $group)
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div><span class="text-muted small">Coach</span><div class="fw-semibold">{{ $group?->grader?->name ?? 'Sesuai pembagian peserta' }}</div></div>
        <span class="badge bg-label-success">{{ $approvedCount }}/{{ count($coachingDates) }} selesai</span>
    </div>
    <p class="small text-muted">{{ $activity->requiresCoachingApproval() ? 'Setiap laporan memerlukan persetujuan coach sebelum melanjutkan.' : 'Pertemuan langsung selesai setelah laporan dikirim.' }}</p>
    @php $previousApproved = true; @endphp
    @foreach($coachingDates as $planned)
        @php
            $number = $loop->iteration;
            $report = $reports[$number] ?? null;
            $status = $report['status'] ?? null;
            $canSubmit = $previousApproved && !in_array($status, ['pending', 'approved'], true);
        @endphp
        @php
            $modalId = 'coaching-meeting-'.$activity->id.'-'.$number;
            $reopen = (!$preview || $simulate) && $canSubmit && $errors->any()
                && (string) old('coaching_activity') === (string) $activity->id
                && (string) old('coaching_meeting') === (string) $number;
        @endphp
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border rounded p-2 mb-2">
            <div>
                <button type="button" class="btn btn-sm {{ $canSubmit ? 'btn-primary' : 'btn-outline-secondary' }}"
                    @disabled(!$previousApproved && !$report)
                    data-bs-toggle="modal" data-bs-target="#{{ $modalId }}">
                    <i class="bx {{ !$previousApproved && !$report ? 'bx-lock-alt' : ($status === 'approved' ? 'bx-check-circle' : 'bx-conversation') }} me-1" aria-hidden="true"></i>Pertemuan {{ $number }}
                </button>
                <span class="text-muted small ms-1">{{ \Carbon\Carbon::parse($planned)->format('d/m/Y') }}</span>
            </div>
            <span class="badge bg-label-{{ $status === 'approved' ? 'success' : ($status === 'rejected' ? 'danger' : ($status === 'pending' ? 'warning' : 'secondary')) }}">
                {{ match($status) {'approved' => !empty($report['approval_skipped']) ? 'Selesai' : 'Disetujui', 'pending' => 'Menunggu konfirmasi', 'rejected' => 'Perlu perbaikan', default => $previousApproved ? 'Belum diisi' : 'Terkunci'} }}
            </span>
        </div>
        @if($previousApproved || $report)
            <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}-title" aria-hidden="true" @if($reopen) data-coaching-reopen @endif>
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title" id="{{ $modalId }}-title">Pertemuan {{ $number }}</h5>
                                <p class="small text-muted mb-0">Jadwal {{ \Carbon\Carbon::parse($planned)->format('d/m/Y') }}</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body">
                            @if($reopen)<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
                            @if($report)
                                <div class="rounded border p-3 mb-3 small">
                                    <strong>Tanggal pelaksanaan</strong> {{ \Carbon\Carbon::parse($report['date'])->format('d/m/Y') }}
                                    <p class="mt-2 mb-2 text-break" style="white-space:pre-wrap">{{ $report['summary'] }}</p>
                                    @if(!$preview)
                                        <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('participant.learning.coaching.evidence', [$training, $activity, $participant, $number]) }}">Lihat Bukti Foto</a>
                                    @endif
                                    @if(filled($report['note'] ?? null))<p class="mt-2 mb-0">Catatan coach: {{ $report['note'] }}</p>@endif
                                </div>
                            @endif
                            @if($canSubmit)
                                <form method="POST" enctype="multipart/form-data" action="{{ ($simulate ? route($training->classroomRoute('preview.complete'), [$training, $activity]) : route('participant.learning.coaching.submit', [$training, $activity, $number])) }}">
                                    @csrf
                                    <input type="hidden" name="coaching_activity" value="{{ $activity->id }}">
                                    <input type="hidden" name="coaching_meeting" value="{{ $number }}">
                                    <fieldset @disabled($preview && !$simulate)>
                                        <label class="form-label d-block">Tanggal Pelaksanaan
                                            <input type="date" name="date" class="form-control mt-1" max="{{ today('Asia/Jakarta')->toDateString() }}" value="{{ $reopen ? old('date') : ($report['date'] ?? '') }}" required>
                                        </label>
                                        <label class="form-label d-block">Rangkuman Pertemuan
                                            <textarea class="form-control mt-1" name="summary" rows="4" minlength="150" maxlength="10000" required data-coaching-summary aria-describedby="{{ $modalId }}-summary-help">{{ $reopen ? old('summary') : ($report['summary'] ?? '') }}</textarea>
                                            <small id="{{ $modalId }}-summary-help" class="d-block mt-1 text-muted">Minimal 150 karakter. <span data-coaching-count aria-live="polite">0/150</span></small>
                                        </label>
                                        <label class="form-label d-block">Bukti Coaching (1 foto, maks. 5 MB)
                                            <input type="file" name="evidence" class="form-control mt-1" accept=".jpg,.jpeg,.png,.webp" required>
                                        </label>
                                        <button class="btn btn-primary w-100 mt-2">Kirim Laporan</button>
                                    </fieldset>
                                </form>
                            @elseif($simulate && $status === 'pending' && $activity->requiresCoachingApproval())
                                <form method="POST" action="{{ route($training->classroomRoute('preview.complete'), [$training, $activity]) }}">
                                    @csrf
                                    <input type="hidden" name="coaching_meeting" value="{{ $number }}">
                                    <div class="d-flex flex-wrap gap-2">
                                        <button class="btn btn-success" name="preview_decision" value="approve">Simulasikan Persetujuan</button>
                                        <button class="btn btn-outline-warning" name="preview_decision" value="reject">Simulasikan Perbaikan</button>
                                    </div>
                                </form>
                            @else
                                <p class="mb-0 text-muted small">{{ $status === 'approved' ? (!empty($report['approval_skipped']) ? 'Laporan telah selesai dikirim.' : 'Laporan telah disetujui coach.') : 'Laporan sedang menunggu konfirmasi coach.' }}</p>
                            @endif
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button></div>
                    </div>
                </div>
            </div>
        @endif
        @php $previousApproved = $previousApproved && $status === 'approved'; @endphp
    @endforeach
@endif
