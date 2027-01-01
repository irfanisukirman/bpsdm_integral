@extends('layouts.master')
@section('title', 'Ruang Belajar Digital')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/learning-room.css') }}?v=10">
@endpush
@section('content')
@php
    $sectionColors = ['emerald', 'teal', 'violet', 'amber', 'blue', 'rose'];
    $backUrl = $preview ? route($training->classroomRoute('manage'), $training) : route('participant.history');
    $materialRoute = $preview ? $training->classroomRoute('preview.material') : 'participant.learning.material';
    $completeRoute = $simulate ? $training->classroomRoute('preview.complete') : 'participant.learning.complete';
    $quizRoute = $preview ? $training->classroomRoute('preview.quiz') : 'participant.learning.quiz';
    $nextActivity = $sections->flatMap->children->first(fn ($activity) => ($activity->countsTowardProgress() || $activity->type === 'certificate')
        && !isset($blocked[$activity->id])
        && ($activity->type !== 'certificate' || $learningComplete)
        && !$activity->isChecked($completed->get($activity->id), $certificate));
@endphp
<div class="container-xxl container-p-y learning-room">
    <a class="learning-back" href="{{ $backUrl }}">
        <i class="bx bx-arrow-back" aria-hidden="true"></i>
        {{ $preview ? 'Kembali ke Kelola Ruang Belajar' : 'Kembali ke Riwayat Pelatihan' }}
    </a>
    <header class="learning-hero mb-4">
        <div class="learning-hero-identity">
            @if($training->learningOrganizer)
                <img class="learning-organizer-logo" src="{{ $training->learningOrganizer->logo_url }}" alt="" width="56" height="56">
            @endif
            <div>
                <p class="learning-hero-label">Ruang Belajar Digital</p>
                <div class="d-flex flex-wrap align-items-center gap-2"><h1>{{ $training->nama_pelatihan }}</h1>@if($preview) @include('learning.program-status') @endif</div>
                @if($training->learningOrganizer)
                    <p class="learning-organizer-name">{{ $training->learningOrganizer->name }}</p>
                @endif
            </div>
        </div>
        @if($nextActivity || $training->forum_enabled)
            <div class="learning-hero-actions">
                @if($nextActivity)
                    <a class="learning-resume" href="#aktivitas-{{ $nextActivity->id }}">
                        <div><strong>{{ $finishedCount ? 'Lanjutkan Belajar' : 'Mulai Belajar' }}</strong><span>{{ $nextActivity->title }}</span></div>
                        <i class="bx bx-right-arrow-alt" aria-hidden="true"></i>
                    </a>
                @endif
                @include('learning.forum-button', ['forumHero' => true])
            </div>
        @endif
    </header>
    @if($preview)
        <div class="alert alert-info" role="status">
            <strong>Pratinjau Peserta.</strong> Semua aktivitas ditampilkan, termasuk yang di luar jadwal.
            @if($simulate)
                Progres simulasi berlaku sementara dalam sesi ini.
                <form method="POST" class="d-inline" action="{{ route($training->classroomRoute('preview.reset'), $training) }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-primary ms-2">Reset Simulasi</button>
                </form>
            @else
                Pratinjau hanya untuk melihat aktivitas.
            @endif
        </div>
    @endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="learning-layout">
    <nav class="card learning-navigation" aria-label="Daftar isi ruang belajar">
        <div class="learning-nav-heading d-flex align-items-center justify-content-between gap-2">
            <div>
                <h5 class="mb-1">Daftar Isi</h5>
                <small class="text-muted">{{ $finishedCount }} dari {{ $countedActivities->count() }} aktivitas selesai</small>
            </div>
            <div class="learning-ring" style="--progress: {{ $percent }}%" role="progressbar" aria-label="Progres kelas" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"><span>{{ $percent }}%</span></div>
        </div>
        @foreach($sections as $section)
            <details class="learning-nav-section" data-tone="{{ $sectionColors[$loop->index % count($sectionColors)] }}" open>
                <summary><i class="bx bx-folder" aria-hidden="true"></i><span>{{ $section->title }}</span><i class="bx bx-chevron-down learning-chevron" aria-hidden="true"></i></summary>
                @foreach($section->children as $activity)
                    @if(isset($blocked[$activity->id]) || ($activity->type === 'certificate' && !$learningComplete))
                        <span class="learning-nav-item text-muted" aria-disabled="true">
                            <span class="learning-nav-title">@include('learning.activity-icon', ['iconActivity' => $activity, 'iconClass' => 'learning-nav-icon']){{ $activity->title }}</span>
                            @include('learning.activity-state', ['entry' => null, 'locked' => true])
                        </span>
                    @else
                        <a class="learning-nav-item" href="#aktivitas-{{ $activity->id }}">
                            <span class="learning-nav-title">@include('learning.activity-icon', ['iconActivity' => $activity, 'iconClass' => 'learning-nav-icon']){{ $activity->title }}</span>
                            @include('learning.activity-state', ['entry' => $completed->get($activity->id), 'locked' => null])
                        </a>
                    @endif
                @endforeach
            </details>
        @endforeach
    </nav>
    <div>
    @if($sections->isEmpty())
        <div class="alert alert-info" role="status">Belum ada bagian yang aktif saat ini.</div>
    @endif
    @if($courseComplete)
        <div class="alert alert-success" role="status"><i class="bx bx-check-circle me-2" aria-hidden="true"></i>Semua aktivitas selesai.</div>
    @endif
    @forelse($sections as $section)
        @php($sectionProgress = app(\App\Services\LearningCompletion::class)->summarize($section->children, $completed, $certificate))
        <details class="card learning-section mb-4" open data-tone="{{ $sectionColors[$loop->index % count($sectionColors)] }}" aria-labelledby="bagian-{{ $section->id }}">
            <summary class="learning-section-header">
                <span class="learning-section-icon"><i class="bx bx-folder-open" aria-hidden="true"></i></span>
                <div>
                    <h2 id="bagian-{{ $section->id }}">{{ $section->title }}</h2>
                    @if($section->body)<p>{{ $section->body }}</p>@endif
                </div>
                <span class="learning-section-progress">
                    @if($sectionProgress['total'])
                        <span>{{ $sectionProgress['finished'] }}/{{ $sectionProgress['total'] }} selesai <strong>{{ $sectionProgress['percent'] }}%</strong></span>
                        <progress value="{{ $sectionProgress['finished'] }}" max="{{ $sectionProgress['total'] }}" aria-label="Progres {{ $section->title }}"></progress>
                    @endif
                </span>
                <i class="bx bx-chevron-down learning-section-chevron" aria-hidden="true"></i>
            </summary>
            @foreach($section->children as $activity)
                @php($entry = $completed->get($activity->id))
                @php($locked = $blocked[$activity->id] ?? null)
                <article @class(['learning-item', 'learning-item-locked' => $locked]) id="aktivitas-{{ $activity->id }}">
                    <div class="learning-item-heading">
                        @include('learning.activity-icon', ['iconActivity' => $activity, 'iconClass' => 'learning-activity-icon'])
                        <div class="learning-item-title">
                            <h3>{{ $activity->title }}</h3>
                            @if($activity->type === 'mini_project')<span class="badge bg-label-secondary ms-1">Opsional</span>@endif
                        </div>
                        <div>
                            @if(!$locked && $activity->completionMode() === 'manual' && !$activity->isChecked($entry)
                                && ($activity->type !== 'quiz' || $entry)
                                && ($activity->type !== 'assignment' || $entry?->path))
                                <form method="POST" action="{{ route($simulate ? $completeRoute : 'participant.learning.manual', [$training, $activity]) }}">
                                    @csrf
                                    <button @disabled($preview && !$simulate) class="learning-check text-success" aria-label="Tandai {{ $activity->title }} selesai" title="Tandai selesai"></button>
                                </form>
                            @else
                                @include('learning.activity-state', ['locked' => $locked || ($activity->type === 'certificate' && !$learningComplete)])
                            @endif
                        </div>
                    </div>
                    <div class="learning-item-content">
                    @if($locked)
                        <p class="small text-muted mb-0">Selesaikan <strong>{{ $locked }}</strong> terlebih dahulu.</p>
                    @endif
                    @if(!$locked)
                    @if($activity->body_is_html)
                        <div class="wis-article-content text-break overflow-auto">{!! \App\Support\WiscoverseFeedContent::html($activity->body ?? '', true) !!}</div>
                    @elseif($activity->body)
                        <p class="text-break" style="white-space: pre-line">{{ $activity->body }}</p>
                    @endif
                    @if($activity->type === 'certificate')
                        @if(!$learningComplete)
                            <p class="small text-muted mb-0">Selesaikan aktivitas pembelajaran untuk membuka sertifikat.</p>
                        @elseif($simulate)
                            @if($activity->isChecked($entry, $certificate))
                                <p class="small text-success mb-0">Simulasi sertifikat selesai.</p>
                            @else
                                <form method="POST" action="{{ route($completeRoute, [$training, $activity]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-success">Simulasikan Unduh Sertifikat</button>
                                </form>
                            @endif
                        @elseif($certificate?->final_file_path && $certificate?->sent_at)
                            <form method="GET" action="{{ route('participant-certificates.download', $certificate) }}" data-learning-download>
                                <button class="btn btn-sm btn-success" data-filename="{{ preg_replace('/[^A-Za-z0-9_-]/', '', $certificate->participant->nip_nik) }}.pdf">
                                    <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Sertifikat
                                </button>
                                <p hidden class="text-danger small mt-2 mb-0" role="alert"></p>
                            </form>
                        @elseif($certificate?->generated_file_path && !$certificate->final_file_path)
                            <p class="small text-muted mb-0">Sertifikat sudah dibuat dan menunggu tanda tangan.</p>
                        @elseif($certificate?->generation_status === 'queued')
                            <div class="d-flex align-items-center gap-2 text-success" role="status"
                                 data-certificate-status="{{ route('participant.learning.certificate.status', [$training, $activity]) }}">
                                <span class="spinner-border spinner-border-sm flex-shrink-0" aria-hidden="true"></span>
                                <span class="small">{{ $certificate->generation_requires_signature
                                    ? 'Sertifikat sedang dibuat dan akan menunggu tanda tangan elektronik.'
                                    : 'Sertifikat sedang dibuat. Silakan tunggu.' }}</span>
                            </div>
                        @elseif($canRequestCertificate)
                            @if($certificate?->generation_status === 'failed')
                                <p class="small text-danger mb-2" role="alert">Sertifikat gagal dibuat. Silakan coba lagi.</p>
                            @elseif($certificate?->generation_status === 'template_changed')
                                <p class="small text-muted mb-2">Template sertifikat diperbarui. Buat ulang sertifikat untuk mendapatkan versi terbaru.</p>
                            @endif
                            <form action="{{ route('participant.learning.certificate', [$training, $activity]) }}" method="POST" data-certificate-request>
                                @csrf
                                <button class="btn btn-sm btn-primary" type="submit"><i class="bx bx-medal me-1" aria-hidden="true"></i>{{ match ($certificate?->generation_status) {
                                    'failed' => 'Coba Buat Lagi', 'template_changed' => 'Buat Ulang Sertifikat', default => 'Buat Sertifikat',
                                } }}</button>
                            </form>
                        @elseif($certificate?->final_file_path)
                            <p class="small text-muted mb-0">Sertifikat sudah terbit dan menunggu pengiriman oleh pengelola.</p>
                        @else
                            <p class="small text-muted mb-0">Pembelajaran selesai. Pengelola masih menyiapkan pengaturan sertifikat.</p>
                        @endif
                    @elseif(in_array($activity->type, ['video', 'interactive_video'], true))
                        @if($activity->path || $activity->video_url)
                            @if($activity->path)
                            <video preload="metadata" playsinline disablepictureinpicture disableremoteplayback
                                   class="w-100 rounded mb-2" style="max-width:48rem" data-learning-video
                                   src="{{ route($materialRoute, [$training, $activity]) }}" aria-label="{{ $activity->title }}"></video>
                            <div class="d-flex gap-2 align-items-center mb-2">
                                <button type="button" class="btn btn-sm btn-primary" data-video-play>Putar Video</button>
                                <progress data-video-position max="1" value="0" aria-label="Posisi video"></progress>
                            </div>
                            @else
                                @php($vimeo = parse_url($activity->video_url, PHP_URL_HOST) === 'player.vimeo.com')
                                @php($parameters = $vimeo ? ['controls' => 0, 'dnt' => 1] : ['controls' => 0, 'disablekb' => 1, 'enablejsapi' => 1, 'origin' => request()->getSchemeAndHttpHost(), 'playsinline' => 1])
                                <div class="learning-video-stage mb-2">
                                    <iframe class="learning-embed rounded" title="{{ $activity->title }}"
                                            data-learning-embed="{{ $vimeo ? 'vimeo' : 'youtube' }}"
                                            src="{{ $activity->video_url . (str_contains($activity->video_url, '?') ? '&' : '?') . http_build_query($parameters) }}"
                                            @if($activity->type === 'interactive_video')
                                                allow="autoplay; encrypted-media; fullscreen 'none'"
                                            @else
                                                allow="autoplay; encrypted-media; fullscreen" allowfullscreen
                                            @endif
                                            referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                    @if($activity->type === 'interactive_video' && (!$preview || $simulate))
                                        @include('learning.video-questions')
                                    @endif
                                </div>
                                <button type="button" class="btn btn-sm btn-primary mb-2" data-embed-play disabled>Putar Video</button>
                            @endif
                            @php($videoReady = $activity->type !== 'interactive_video' || !empty($activity->quiz['questions']))
                            @if(!$videoReady)
                                <p class="small text-muted mb-2">Pertanyaan video belum ditambahkan oleh pengelola.</p>
                            @endif
                            @if($videoReady && (!$preview || $simulate) && $activity->completionMode() === 'auto' && ($activity->type === 'interactive_video' || !$activity->isChecked($entry)))
                                <form data-video-completion action="{{ route($completeRoute, [$training, $activity]) }}"
                                      data-start="{{ ($simulate ? route($completeRoute, [$training, $activity, 'mulai' => 1]) : route('participant.learning.video.start', [$training, $activity])) }}">
                                    @csrf
                                </form>
                            @endif
                            <p data-video-message class="small text-muted mb-2" role="status" hidden></p>
                        @else
                            <p class="small text-muted mb-2">Video belum ditambahkan oleh pengelola.</p>
                        @endif
                    @elseif($activity->type === 'label' && $activity->path)
                        <img src="{{ route($materialRoute, [$training, $activity]) }}" class="img-fluid rounded" alt="{{ $activity->title }}" loading="lazy">
                    @elseif($activity->type === 'link' && $activity->link_url)
                        <a class="btn btn-sm btn-outline-primary" href="{{ $activity->link_url }}" target="_blank" rel="noopener noreferrer">
                            <i class="bx bx-link-external me-1" aria-hidden="true"></i>Buka Link
                        </a>
                    @elseif((!$preview || $simulate) && $activity->type === 'file' && $activity->path)
                        <form method="POST" action="{{ route($simulate ? $completeRoute : 'participant.learning.material.download', [$training, $activity]) }}" data-learning-download>
                            @csrf
                            <button class="btn btn-sm btn-outline-primary" data-filename="{{ $activity->filename }}"><i class="bx bx-download me-1"></i>{{ $activity->filename }}</button>
                            <p hidden class="text-danger small mt-2 mb-0" role="alert"></p>
                        </form>
                    @elseif($activity->path)
                        <a class="btn btn-sm btn-outline-primary mb-2" href="{{ route($materialRoute, [$training, $activity]) }}"><i class="bx bx-download me-1"></i>{{ $activity->filename }}</a>
                    @endif
                    @if($activity->type === 'attendance')
                        @include('learning.attendance-participant')
                    @elseif($activity->type === 'coaching')
                        @include('learning.coaching-participant', ['group' => $projectGroups->get($activity->id)])
                    @elseif($activity->type === 'quiz')
                        <a class="btn btn-sm btn-primary" href="{{ route($quizRoute, [$training, $activity]) }}">{{ $entry ? 'Lihat Hasil Kuis' : 'Mulai Kuis' }}</a>
                    @elseif($activity->type === 'mini_project')
                        @php($group = $projectGroups->get($activity->id))
                        @if($group)
                            <p class="small mb-1">Kelompok <strong>{{ $group->name }}</strong></p>
                            <p class="small mb-2">Narasumber penilai {{ $group->grader?->name ?? '-' }}</p>
                        @endif
                        @if(isset($entry->result['score']))
                            <p class="small fw-semibold mb-2">Nilai Mini Project {{ number_format($entry->result['score'], 2, ',', '.') }} / 100</p>
                        @elseif($entry?->path)
                            <p class="small text-muted mb-2">{{ $group ? 'Menunggu penilaian narasumber.' : 'Laporan diterima. Menunggu pembagian kelompok dan penunjukan narasumber.' }}</p>
                        @endif
                        @if($entry?->path)<p class="small mb-2">Laporan terkirim {{ $entry->filename }}</p>@endif
                        @if(!$entry?->path && (!$activity->due_at?->isPast() || ($entry?->submission_reset['status'] ?? null) === 'approved'))
                        @if(($entry?->submission_reset['status'] ?? null) === 'approved')
                            <p class="small text-success mb-2">Pengelola membuka unggahan ulang. Anda dapat mengirim berkas satu kali.</p>
                        @endif
                        <form method="POST" enctype="multipart/form-data" action="{{ route($simulate ? $completeRoute : 'participant.learning.assignment', [$training, $activity]) }}"
                              class="d-flex flex-wrap align-items-end gap-2"
                              onsubmit="return confirm('Yakin ingin mengumpulkan laporan ini? Setelah dikirim, unggahan terkunci hingga pengelola melakukan reset.')">
                            @csrf
                            <label>
                                <span class="form-label">Laporan Mini Project (PDF, maks. 20 MB)</span>
                                <input @disabled($preview && !$simulate) class="form-control form-control-sm" type="file" name="submission" accept=".pdf,application/pdf" required>
                            </label>
                            <button @disabled($preview && !$simulate) class="btn btn-sm btn-primary">Kirim Laporan</button>
                        </form>
                        @endif
                    @elseif($activity->type === 'assignment')
                        @if($activity->due_at)<p class="small text-muted mb-2">Tenggat {{ $activity->due_at->format('d-m-Y H:i') }} WIB</p>@endif
                        @if($entry?->path)
                            <p class="small mb-2">Berkas terkirim {{ $entry->filename }}</p>
                            @php($score = $entry->result['score'] ?? null)
                            @if($score === null)
                                <p class="small text-muted mb-2">Menunggu penilaian</p>
                            @else
                                <p class="small fw-semibold mb-2">Nilai tugas {{ number_format($score, 2, ',', '.') }} / 100</p>
                            @endif
                        @endif
                        @if(!$entry?->path && (!$activity->due_at?->isPast() || ($entry?->submission_reset['status'] ?? null) === 'approved'))
                            @if(($entry?->submission_reset['status'] ?? null) === 'approved')
                                <p class="small text-success mb-2">Pengelola membuka unggahan ulang. Anda dapat mengirim berkas satu kali.</p>
                            @endif
                            <form method="POST" enctype="multipart/form-data" action="{{ route($simulate ? $completeRoute : 'participant.learning.assignment', [$training, $activity]) }}" class="d-flex flex-wrap align-items-end gap-2"
                                  onsubmit="return confirm('Yakin ingin mengumpulkan tugas ini? Setelah dikirim, unggahan terkunci hingga pengelola melakukan reset.')">
                                @csrf
                                <div>
                                    <label class="form-label" for="submission-{{ $activity->id }}">Berkas Jawaban (maks. 20 MB)</label>
                                    <input @disabled($preview && !$simulate) id="submission-{{ $activity->id }}" class="form-control form-control-sm" type="file" name="submission" required>
                                </div>
                                <button @disabled($preview && !$simulate) class="btn btn-sm btn-primary">Kirim Tugas</button>
                            </form>
                        @endif
                    @endif
                    @endif
                    </div>
                </article>
            @endforeach
        </details>
    @empty
        <div class="card card-body text-center py-5">
            <i class="bx bx-book-open fs-3 mb-2" aria-hidden="true"></i>
            <p class="mb-0">Materi pembelajaran belum tersedia.</p>
        </div>
    @endforelse
    </div>
    </div>
</div>
@include('forum.modal')
@endsection
@push('js')
<script src="{{ asset('assets/js/learning-video.js') }}?v=7" defer></script>
<script>
function openLearningSection(fragment) {
    if (!/^#aktivitas-[0-9]+$/.test(fragment)) return;

    const activity = document.getElementById(fragment.slice(1));
    const section = activity?.closest('details.learning-section');
    if (section && !section.open) {
        section.open = true;
        activity.scrollIntoView();
    }
}

document.querySelectorAll('.learning-room a[href^="#aktivitas-"]').forEach(link => {
    link.addEventListener('click', () => openLearningSection(link.hash));
});
window.addEventListener('hashchange', () => openLearningSection(window.location.hash));
openLearningSection(window.location.hash);

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-attendance-form]').forEach(form => {
        const reason = form.querySelector('[data-attendance-reason]');
        const input = reason.querySelector('textarea');
        const update = () => {
            const required = ['izin', 'sakit'].includes(form.querySelector('input[name="status"]:checked')?.value);
            reason.hidden = !required;
            input.required = required;
            input.disabled = !required;
        };
        form.querySelectorAll('input[name="status"]').forEach(radio => radio.addEventListener('change', update));
        update();
    });
    document.querySelectorAll('[data-coaching-summary]').forEach(summary => {
        const counter = summary.closest('label').querySelector('[data-coaching-count]');
        const update = () => {
            const length = Array.from(summary.value.trim()).length;
            counter.textContent = `${length}/150`;
            counter.classList.toggle('text-success', length >= 150);
            summary.setCustomValidity(length < 150 ? 'Rangkuman coaching minimal 150 karakter.' : '');
        };
        summary.addEventListener('input', update);
        update();
    });
    const modal = document.querySelector('[data-coaching-reopen], [data-attendance-reopen]');
    if (modal) {
        const section = modal.closest('details.learning-section');
        if (section) section.open = true;
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
});
document.querySelectorAll('[data-certificate-request]').forEach(form => {
    form.addEventListener('submit', () => {
        const button = form.querySelector('button');
        button.disabled = true;
        button.textContent = 'Mengirim permintaan...';
    });
});
document.querySelectorAll('[data-certificate-status]').forEach(status => {
    async function poll() {
        if (!document.hidden) {
            try {
                const response = await fetch(status.dataset.certificateStatus, {
                    headers: {Accept: 'application/json'}, cache: 'no-store',
                });
                if ([401, 403, 404].includes(response.status)) return;
                if (response.ok && (await response.json()).status !== 'queued') {
                    history.replaceState(null, '', '#' + status.closest('article').id);
                    window.location.reload();
                    return;
                }
            } catch {
                // Wait for the next interval after a transient connection error.
            }
        }
        window.setTimeout(poll, 8000 + Math.random() * 5000);
    }
    window.setTimeout(poll, 4000 + Math.random() * 4000);
});
</script>
<script>
document.querySelectorAll('[data-learning-download]').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        const error = form.querySelector('[role="alert"]');
        button.disabled = true;
        error.hidden = true;
        try {
            const options = form.method === 'post' ? {method: 'POST', body: new FormData(form)} : {};
            const response = await fetch(form.action, options);
            if (!response.ok || !response.headers.has('Content-Disposition')) throw new Error();
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = button.dataset.filename;
            document.body.append(link);
            link.click();
            link.remove();
            window.setTimeout(() => {
                URL.revokeObjectURL(url);
                history.replaceState(null, '', '#' + form.closest('article').id);
                window.location.reload();
            }, 700);
        } catch {
            error.textContent = 'Berkas gagal diunduh. Coba lagi atau hubungi pengelola.';
            error.hidden = false;
            button.disabled = false;
        }
    });
});
</script>
@endpush
