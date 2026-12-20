@php
    $window = app(\App\Services\LearningAttendance::class)->window($activity, $training);
    $status = \App\Services\LearningAttendance::status($entry);
    $modalId = 'attendance-modal-'.$activity->id;
    $reopen = (string) old('attendance_activity') === (string) $activity->id && $errors->any();
@endphp
<div class="border rounded p-3 mb-2">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div>
            <div class="fw-semibold"><i class="bx bx-calendar-check me-1" aria-hidden="true"></i>{{ $window['date'] ? \Carbon\Carbon::parse($window['date'])->format('d/m/Y') : 'Jadwal belum tersedia' }}</div>
            @if($window['open'] && $window['close'])
                <small class="text-muted">{{ substr($window['open'], 0, 5) }}–{{ substr($window['close'], 0, 5) }} WIB</small>
            @endif
        </div>
        @if($status)
            <span class="badge bg-label-{{ ['hadir' => 'success', 'izin' => 'warning', 'sakit' => 'danger'][$status] ?? 'secondary' }}"><i class="bx bx-check-circle me-1"></i>{{ ucfirst($status) }}</span>
        @else
            <span class="badge bg-label-{{ $window['status'] === 'open' ? 'success' : 'warning' }}">{{ match($window['status']) {'open' => 'Absensi dibuka', 'upcoming' => 'Belum dibuka', 'closed' => 'Sudah ditutup', default => 'Jadwal belum diatur'} }}</span>
        @endif
    </div>
    @if($status)
        <small class="text-success">Kehadiran tercatat{{ $entry?->automatic_completed_at ? ' pada '.$entry->automatic_completed_at->format('d/m/Y H:i').' WIB' : '' }}.</small>
        @if(filled($entry->result['keterangan'] ?? null))<p class="small text-muted mb-0 mt-1">{{ $entry->result['keterangan'] }}</p>@endif
    @elseif($simulate || (!$preview && $window['status'] === 'open'))
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#{{ $modalId }}"><i class="bx bx-check me-1" aria-hidden="true"></i>{{ $simulate ? 'Simulasikan Kehadiran' : 'Isi Absensi' }}</button>
        <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}-title" aria-hidden="true" @if($reopen) data-attendance-reopen @endif>
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <form class="modal-content" method="POST" data-attendance-form action="{{ $simulate ? route($training->classroomRoute('preview.complete'), [$training, $activity]) : route('participant.learning.attendance.submit', [$training, $activity]) }}">
                    @csrf
                    <input type="hidden" name="attendance_activity" value="{{ $activity->id }}">
                    <div class="modal-header">
                        <div><h5 class="modal-title" id="{{ $modalId }}-title">Isi Absensi</h5><small class="text-muted">{{ $activity->title }}</small></div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        @if($reopen)<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
                        <fieldset>
                            <legend class="fs-6 fw-semibold">Status kehadiran</legend>
                            <div class="row g-2">
                                @foreach(['hadir' => ['success', 'bx-check-circle'], 'izin' => ['warning', 'bx-calendar-exclamation'], 'sakit' => ['danger', 'bx-plus-medical']] as $choice => [$color, $icon])
                                    <div class="col-4">
                                        <input type="radio" class="btn-check" name="status" id="{{ $modalId }}-{{ $choice }}" value="{{ $choice }}" @checked(($reopen ? old('status', 'hadir') : 'hadir') === $choice) required>
                                        <label for="{{ $modalId }}-{{ $choice }}" class="btn btn-outline-{{ $color }} w-100 d-flex flex-column gap-1 align-items-center py-3"><i class="bx {{ $icon }} fs-4" aria-hidden="true"></i>{{ ucfirst($choice) }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="mt-3" data-attendance-reason hidden>
                            <label for="{{ $modalId }}-reason" class="form-label">Keterangan</label>
                            <textarea id="{{ $modalId }}-reason" class="form-control" rows="3" name="keterangan" minlength="10" maxlength="500">{{ $reopen ? old('keterangan') : '' }}</textarea>
                            <small class="text-muted">Wajib untuk izin atau sakit, minimal 10 karakter.</small>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit">Simpan Absensi</button></div>
                </form>
            </div>
        </div>
        @if($simulate)<small class="text-muted d-block mt-2">Simulasi tersedia di luar jadwal absensi.</small>@endif
    @endif
</div>
