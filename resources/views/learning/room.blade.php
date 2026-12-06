@extends('layouts.master')
@section('title', 'Ruang Belajar Digital')
@push('styles')
<style>
    .learning-layout { display: grid; grid-template-columns: minmax(14rem, 19rem) minmax(0, 1fr); gap: 1.25rem; align-items: start; }
    .learning-navigation { position: sticky; top: 5rem; max-height: 75vh; overflow: auto; }
    .learning-ring { --ring-color: var(--bs-success, #198754); display: grid; place-items: center; width: 3.25rem; height: 3.25rem; flex: 0 0 3.25rem; border-radius: 50%; background: conic-gradient(var(--ring-color) var(--progress), var(--bs-border-color, #d9dee3) 0); }
    .learning-ring span { display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: 50%; background: var(--integral-surface, #fff); font-weight: 700; font-size: .8rem; }
    .learning-item { scroll-margin-top: 6rem; }
    .learning-nav-item { display: flex; justify-content: space-between; align-items: center; gap: .75rem; padding-block: .35rem; overflow-wrap: anywhere; }
    .learning-check { display: inline-grid; place-items: center; width: 1.35rem; height: 1.35rem; padding: 0; flex: 0 0 auto; border: 2px solid currentColor; border-radius: .25rem; vertical-align: middle; background: transparent; }
    .learning-check-auto { border-style: dashed; }
    button.learning-check:hover { background: var(--bs-success-bg-subtle, #d1e7dd); }
    .learning-embed { display: block; width: 100%; max-width: 48rem; min-height: 200px; aspect-ratio: 16 / 9; border: 0; }
    @media (max-width: 991.98px) { .learning-layout { grid-template-columns: minmax(0, 1fr); } .learning-navigation { position: static; max-height: none; } }
</style>
@endpush
@section('content')
<div class="container-xxl container-p-y">
    @if($training->isPublicProgram())
        <a href="{{ route('participant.trainings') }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Daftar Pelatihan</a>
    @else
        <a href="{{ route('participant.training.show', $training) }}" class="small"><i class="bx bx-arrow-back me-1"></i>Detail Pelatihan</a>
    @endif
    @if($training->learningOrganizer)
        <div class="d-flex align-items-center gap-3 my-3">
            <img src="{{ $training->learningOrganizer->logo_url }}" alt="" width="48" height="48"
                class="rounded border p-1" style="object-fit: contain">
            <div>
                <h4 class="mb-1">{{ $training->nama_pelatihan }}</h4>
                <p class="text-muted mb-0">{{ $training->learningOrganizer->name }} &middot; Ruang Belajar Digital</p>
            </div>
        </div>
    @else
        <h4 class="mt-2 mb-1">Ruang Belajar Digital</h4>
        <p class="text-muted">{{ $training->nama_pelatihan }}</p>
    @endif
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div class="learning-layout">
    <nav class="card learning-navigation" aria-label="Daftar isi ruang belajar">
        <div class="card-body d-flex align-items-center justify-content-between gap-2 border-bottom">
            <div>
                <h5 class="mb-1">Daftar Isi</h5>
                <small class="text-muted">{{ $finishedCount }} dari {{ $countedActivities->count() }} aktivitas selesai</small>
            </div>
            <div class="learning-ring" style="--progress: {{ $percent }}%" role="progressbar" aria-label="Progres kelas" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"><span>{{ $percent }}%</span></div>
        </div>
        @foreach($sections as $section)
            <details class="px-3 py-2 border-bottom" open>
                <summary class="fw-semibold">{{ $section->title }}</summary>
                @foreach($section->children as $activity)
                    @if(isset($blocked[$activity->id]))
                        <span class="learning-nav-item text-muted" aria-disabled="true">
                            <span>{{ $activity->title }}</span>
                            @include('learning.activity-state', ['entry' => null, 'locked' => $blocked[$activity->id]])
                        </span>
                    @else
                        <a class="learning-nav-item" href="#aktivitas-{{ $activity->id }}">
                            <span>{{ $activity->title }}</span>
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
        <div class="alert alert-success" role="status">Semua aktivitas selesai.</div>
    @endif
    @foreach($sections as $section)
        <section class="card mb-4">
            <div class="card-header"><h5 class="mb-1">{{ $section->title }}</h5>@if($section->body)<p class="text-muted mb-0">{{ $section->body }}</p>@endif</div>
            @foreach($section->children as $activity)
                @php($entry = $completed->get($activity->id))
                @php($locked = $blocked[$activity->id] ?? null)
                <article class="card-body border-top learning-item" id="aktivitas-{{ $activity->id }}">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h6 class="mb-0">{{ $activity->title }}</h6>
                        @if($activity->type !== 'label')<span class="small text-muted">{{ \App\Models\LearningActivity::TYPES[$activity->type] }}</span>@endif
                        @if($activity->type === 'mini_project')<span class="badge bg-label-secondary">Opsional</span>@endif
                        <div class="ms-auto">
                            @if(!$locked && $activity->completionMode() === 'manual' && !$activity->isChecked($entry)
                                && ($activity->type !== 'quiz' || $entry)
                                && ($activity->type !== 'assignment' || $entry?->path))
                                <form method="POST" action="{{ route('participant.learning.manual', [$training, $activity]) }}">
                                    @csrf
                                    <button class="learning-check text-success" aria-label="Tandai {{ $activity->title }} selesai" title="Tandai selesai"></button>
                                </form>
                            @else
                                @include('learning.activity-state')
                            @endif
                        </div>
                    </div>
                    @if($locked)
                        <p class="small text-muted mb-0">Selesaikan <strong>{{ $locked }}</strong> terlebih dahulu.</p>
                    @else
                    @if($activity->body)<p class="text-break" style="white-space: pre-line">{{ $activity->body }}</p>@endif
                    @if($activity->type === 'certificate')
                        @if(!$courseComplete)
                            <p class="small text-muted mb-0">Selesaikan aktivitas pembelajaran untuk membuka sertifikat.</p>
                        @elseif($certificate?->final_file_path && $certificate?->sent_at)
                            <a href="{{ route('participant-certificates.download', $certificate) }}" class="btn btn-sm btn-success">
                                <i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Sertifikat
                            </a>
                        @elseif($certificate?->generated_file_path && !$certificate->final_file_path)
                            <p class="small text-muted mb-0">Sertifikat sudah dibuat dan menunggu tanda tangan.</p>
                        @elseif($canRequestCertificate)
                            <form action="{{ route('participant.learning.certificate', [$training, $activity]) }}" method="POST" data-certificate-request>
                                @csrf
                                <button class="btn btn-sm btn-primary" type="submit"><i class="bx bx-medal me-1" aria-hidden="true"></i>Buat Sertifikat</button>
                            </form>
                        @elseif($certificate?->final_file_path)
                            <p class="small text-muted mb-0">Sertifikat sudah terbit dan menunggu pengiriman oleh pengelola.</p>
                        @else
                            <p class="small text-muted mb-0">Pembelajaran selesai. Pengelola masih menyiapkan pengaturan sertifikat.</p>
                        @endif
                    @elseif($activity->type === 'video')
                        @if($activity->path || $activity->video_url)
                            @if($activity->path)
                            <video preload="metadata" playsinline disablepictureinpicture disableremoteplayback
                                   class="w-100 rounded mb-2" style="max-width:48rem" data-learning-video
                                   src="{{ route('participant.learning.material', [$training, $activity]) }}" aria-label="{{ $activity->title }}"></video>
                            <div class="d-flex gap-2 align-items-center mb-2">
                                <button type="button" class="btn btn-sm btn-primary" data-video-play>Putar Video</button>
                                <progress data-video-position max="1" value="0" aria-label="Posisi video"></progress>
                            </div>
                            @else
                                @php($vimeo = parse_url($activity->video_url, PHP_URL_HOST) === 'player.vimeo.com')
                                @php($parameters = $vimeo ? ['controls' => 0, 'dnt' => 1] : ['controls' => 0, 'disablekb' => 1, 'enablejsapi' => 1, 'origin' => request()->getSchemeAndHttpHost(), 'playsinline' => 1])
                                <iframe class="learning-embed rounded mb-2" title="{{ $activity->title }}"
                                        data-learning-embed="{{ $vimeo ? 'vimeo' : 'youtube' }}"
                                        src="{{ $activity->video_url . (str_contains($activity->video_url, '?') ? '&' : '?') . http_build_query($parameters) }}"
                                        allow="autoplay; encrypted-media; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                                <button type="button" class="btn btn-sm btn-primary mb-2" data-embed-play disabled>Putar Video</button>
                            @endif
                            @if($activity->completionMode() === 'auto' && !$activity->isChecked($entry))
                                <form data-video-completion action="{{ route('participant.learning.complete', [$training, $activity]) }}"
                                      data-start="{{ route('participant.learning.video.start', [$training, $activity]) }}">
                                    @csrf
                                </form>
                            @endif
                            <p data-video-message class="small text-muted mb-2" role="status" hidden></p>
                        @else
                            <p class="small text-muted mb-2">Video belum ditambahkan oleh pengelola.</p>
                        @endif
                    @elseif($activity->type === 'image')
                        <img src="{{ route('participant.learning.material', [$training, $activity]) }}" class="img-fluid rounded" alt="{{ $activity->title }}" loading="lazy">
                    @elseif($activity->type === 'link' && $activity->link_url)
                        <a class="btn btn-sm btn-outline-primary" href="{{ $activity->link_url }}" target="_blank" rel="noopener noreferrer">
                            <i class="bx bx-link-external me-1" aria-hidden="true"></i>Buka Link
                        </a>
                    @elseif($activity->type === 'file' && $activity->path)
                        <form method="POST" action="{{ route('participant.learning.material.download', [$training, $activity]) }}" data-learning-download>
                            @csrf
                            <button class="btn btn-sm btn-outline-primary" data-filename="{{ $activity->filename }}"><i class="bx bx-download me-1"></i>{{ $activity->filename }}</button>
                            <p hidden class="text-danger small mt-2 mb-0" role="alert"></p>
                        </form>
                    @elseif($activity->path)
                        <a class="btn btn-sm btn-outline-primary mb-2" href="{{ route('participant.learning.material', [$training, $activity]) }}"><i class="bx bx-download me-1"></i>{{ $activity->filename }}</a>
                    @endif
                    @if($activity->type === 'quiz')
                        <a class="btn btn-sm btn-primary" href="{{ route('participant.learning.quiz', [$training, $activity]) }}">{{ $entry ? 'Lihat Hasil Kuis' : 'Mulai Kuis' }}</a>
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
                        <form method="POST" enctype="multipart/form-data" action="{{ route('participant.learning.assignment', [$training, $activity]) }}"
                              class="d-flex flex-wrap align-items-end gap-2"
                              onsubmit="return confirm('Yakin ingin mengumpulkan laporan ini? Setelah dikirim, unggahan terkunci hingga pengelola melakukan reset.')">
                            @csrf
                            <label>
                                <span class="form-label">Laporan Mini Project (PDF, maks. 20 MB)</span>
                                <input class="form-control form-control-sm" type="file" name="submission" accept=".pdf,application/pdf" required>
                            </label>
                            <button class="btn btn-sm btn-primary">Kirim Laporan</button>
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
                            <form method="POST" enctype="multipart/form-data" action="{{ route('participant.learning.assignment', [$training, $activity]) }}" class="d-flex flex-wrap align-items-end gap-2"
                                  onsubmit="return confirm('Yakin ingin mengumpulkan tugas ini? Setelah dikirim, unggahan terkunci hingga pengelola melakukan reset.')">
                                @csrf
                                <div>
                                    <label class="form-label" for="submission-{{ $activity->id }}">Berkas Jawaban (maks. 20 MB)</label>
                                    <input id="submission-{{ $activity->id }}" class="form-control form-control-sm" type="file" name="submission" required>
                                </div>
                                <button class="btn btn-sm btn-primary">Kirim Tugas</button>
                            </form>
                        @endif
                    @endif
                    @endif
                </article>
            @endforeach
        </section>
    @endforeach
    </div>
    </div>
</div>
@endsection
@push('js')
<script src="{{ asset('assets/js/learning-video.js') }}?v=3" defer></script>
<script>
document.querySelectorAll('[data-certificate-request]').forEach(form => {
    form.addEventListener('submit', () => {
        const button = form.querySelector('button');
        button.disabled = true;
        button.textContent = 'Membuat sertifikat...';
    });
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
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form)});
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
