@extends(auth()->check() ? 'layouts.master' : 'layouts.training-overview')
@section('title', $training->nama_pelatihan)

@push('css')
<style>
    .training-overview { max-width:1440px; margin:auto; }
    .training-overview .overview-grid { display:grid; grid-template-columns:minmax(0, 1fr); gap:1rem; align-items:start; }
    .training-overview .overview-panel { border:1px solid var(--integral-border,#e0e8e3); border-radius:14px; }
    .training-overview .overview-cover { display:block; width:100%; aspect-ratio:16/9; object-fit:cover; border-radius:10px; background:#e8f4ed; }
    .training-overview h1 { font-size:clamp(1.3rem,2.4vw,1.85rem); line-height:1.3; overflow-wrap:anywhere; }
    .training-overview .overview-facts { display:grid; gap:.65rem; margin:0; }
    .training-overview .overview-facts > div { display:flex; justify-content:space-between; gap:.75rem; align-items:start; }
    .training-overview .overview-facts dt { font-weight:400; flex-shrink:0; }
    .training-overview .overview-facts dd { font-weight:600; text-align:right; margin:0; overflow-wrap:anywhere; }
    .training-overview .overview-section { border:1px solid var(--integral-border,#e0e8e3); border-radius:10px; overflow:hidden; cursor:default; }
    .training-overview .overview-section-title { display:flex; align-items:center; gap:.65rem; padding:.85rem 1rem; cursor:pointer; list-style:none; user-select:none; }
    .training-overview .overview-activity { cursor:default; }
    .training-overview .overview-section-title::-webkit-details-marker { display:none; }
    .training-overview .overview-section-title:focus-visible { outline:2px solid #00864d; outline-offset:-3px; }
    .training-overview .overview-section-title:hover,
    .training-overview .overview-section[open] > summary { background:rgba(0,135,76,.075); }
    .training-overview .overview-section[open] > summary { border-bottom:1px solid var(--integral-border,#e0e8e3); }
    .training-overview .overview-chevron { transition:transform .18s ease; font-size:1.3rem; flex-shrink:0; }
    .training-overview details[open] .overview-chevron { transform:rotate(90deg); }
    .training-overview .overview-activity + .overview-activity { border-top:1px solid var(--integral-border,#edf0ee); }
    .training-overview .overview-icon { display:grid; place-items:center; width:32px; height:32px; flex-shrink:0; border-radius:8px; background:#e4f5eb; color:#087943; font-size:1.15rem; }
    .training-overview .overview-type-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(135px,1fr)); gap:.65rem .9rem; }
    .training-overview .overview-type-item { display:flex; align-items:center; gap:.55rem; min-width:0; }
    .training-overview .overview-organizer-logo { width:68px; height:52px; object-fit:contain; }
    .training-overview .overview-cover-wrap { position:relative; }
    .training-overview .overview-status { position:absolute; left:10px; top:10px; }
    @media (min-width:992px) {
        .training-overview .overview-grid { grid-template-columns:minmax(235px, 32fr) minmax(0, 68fr); gap:1.15rem; }
    }
    @media (prefers-reduced-motion:reduce) {
        .training-overview .overview-chevron { transition:none; }
    }
</style>
@endpush

@section('content')
@php
    $thumbnail = $training->thumbnail_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($training->thumbnail_path) : asset('assets/img/illustrations/man-with-laptop-light.png');
    $type = $training->isPublicProgram() ? (\App\Models\Training::PROGRAM_SPACE_METHODS[$training->metode] ?? $training->metode) : 'Blended Learning';
    [$periodLabel, $periodTone] = match($training->registrationPeriodStatus()) {
        'upcoming' => ['Mendatang', 'warning'],
        'closed' => ['Selesai', 'secondary'],
        default => ['Berlangsung', 'success'],
    };
    $itemsByType = $items->groupBy('type');
@endphp
<div class="container-fluid training-overview py-3 py-md-4 px-3">
    <a href="{{ $backUrl }}" class="btn btn-sm btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali ke Daftar Pelatihan</a>
    <div class="overview-grid">
        <aside class="card overview-panel shadow-sm">
            <div class="card-body p-3">
                <div class="overview-cover-wrap mb-3">
                    <img class="overview-cover" src="{{ $thumbnail }}" alt="">
                    <span class="badge bg-label-{{ $periodTone }} overview-status">{{ $periodLabel }}</span>
                </div>
                <div class="d-flex justify-content-center align-items-center gap-2 mb-3">
                    <i class="bx bx-group fs-4 text-success" aria-hidden="true"></i>
                    <div><strong>{{ number_format($training->approved_participants_count,0,',','.') }}</strong> <span class="text-muted small">peserta terdaftar</span></div>
                </div>
                <dl class="overview-facts small border-top pt-3">
                    <div>
                        <dt class="text-muted">Jenis pembelajaran</dt>
                        <dd>{{ $type }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted">Jumlah JP</dt>
                        <dd>{{ $training->jp ?? '–' }} JP</dd>
                    </div>
                    <div>
                        <dt class="text-muted">Pelaksanaan</dt>
                        <dd>{{ \Carbon\Carbon::parse($training->tgl_mulai)->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($training->tgl_selesai)->translatedFormat('d M Y') }}</dd>
                    </div>
                </dl>
                <div class="text-center border-top mt-3 pt-3">
                    <img src="{{ $organizer?->logo_url ?? asset('assets/img/favicon/inte.png') }}" alt="" class="overview-organizer-logo mb-1">
                    <div class="small text-muted">Penyelenggara</div>
                    <div class="fw-semibold">{{ $organizer?->name ?? 'Integral' }}</div>
                </div>
                <div class="border-top mt-3 pt-3">
                    <p class="text-muted small mb-2">{{ $message }}</p>
                    @if($actionUrl)
                        <a href="{{ $actionUrl }}" class="btn btn-success w-100"><i class="bx {{ $actionLabel === 'Daftar dengan Token' ? 'bx-key' : ($actionLabel === 'Buka Ruang Belajar' ? 'bx-play-circle' : 'bx-right-arrow-alt') }} me-1"></i>{{ $actionLabel }}</a>
                    @elseif($switchToParticipant)
                        <form method="POST" action="{{ route('roles.switch') }}">
                            @csrf
                            <input type="hidden" name="role" value="participant">
                            <button type="submit" class="btn btn-success w-100"><i class="bx bx-user me-1"></i>Masuk sebagai Peserta</button>
                        </form>
                    @endif
                </div>
            </div>
        </aside>
        <div class="card overview-panel shadow-sm">
            <div class="card-body p-3 p-md-4">
                <h1 class="fw-bold mb-3">{{ $training->nama_pelatihan }}</h1>
                @if($itemsByType->isNotEmpty())
                    <div class="border-top pt-3 mb-4">
                        <h2 class="h6 fw-bold mb-3">Pelatihan ini mencakup</h2>
                        <div class="overview-type-grid">
                            @foreach($itemsByType as $activityType => $activitiesOfType)
                                @php
                                    $iconsOfType = $activitiesOfType->map(fn ($item) => \App\Support\LearningActivityIcon::for($activityType, $item))->unique();
                                    $summaryIcon = $iconsOfType->count() === 1 ? $iconsOfType->first() : \App\Support\LearningActivityIcon::for($activityType);
                                @endphp
                                <div class="overview-type-item">
                                    @include('learning.activity-icon', ['iconOverride' => $summaryIcon, 'iconClass' => 'overview-icon'])
                                    <span><strong>{{ $activitiesOfType->count() }}</strong> {{ \App\Models\LearningActivity::TYPES[$activityType] ?? 'Aktivitas' }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h5 fw-bold mb-0">Isi Pelatihan</h2>
                    @if($items->isNotEmpty())
                        <span class="badge bg-label-success">{{ $sections->count() }} bagian · {{ $items->count() }} aktivitas</span>
                    @endif
                </div>
                <div class="d-grid gap-2">
                    @foreach($sections as $section)
                        @php($sectionItems = $children->get($section->id, collect()))
                        <details class="overview-section">
                            <summary class="overview-section-title">
                                <span class="fw-semibold flex-grow-1 text-break">{{ $section->title }}</span>
                                <small class="text-muted text-nowrap">{{ $sectionItems->count() }} aktivitas</small>
                                <i class="bx bx-chevron-right overview-chevron text-muted" aria-hidden="true"></i>
                            </summary>
                            @forelse($sectionItems as $activity)
                                @include('trainings.overview-activity')
                            @empty
                                <p class="text-muted small p-3 mb-0">Belum ada aktivitas.</p>
                            @endforelse
                        </details>
                    @endforeach
                    @if($unsectioned->isNotEmpty())
                        <details class="overview-section">
                            <summary class="overview-section-title">
                                <span class="fw-semibold flex-grow-1">Aktivitas Pembelajaran</span>
                                <small class="text-muted text-nowrap">{{ $unsectioned->count() }} aktivitas</small>
                                <i class="bx bx-chevron-right overview-chevron text-muted" aria-hidden="true"></i>
                            </summary>
                            @foreach($unsectioned as $activity)
                                @include('trainings.overview-activity')
                            @endforeach
                        </details>
                    @endif
                    @if($scheduleTopics->isNotEmpty())
                        <details class="overview-section">
                            <summary class="overview-section-title">
                                <span class="fw-semibold flex-grow-1">Agenda Pembelajaran</span>
                                <small class="text-muted text-nowrap">{{ $scheduleTopics->count() }} agenda</small>
                                <i class="bx bx-chevron-right overview-chevron text-muted" aria-hidden="true"></i>
                            </summary>
                            @foreach($scheduleTopics as $topic)
                                <div class="overview-activity d-flex align-items-center gap-3 px-3 py-2"><span class="overview-icon"><i class="bx bx-calendar" aria-hidden="true"></i></span><span class="text-break">{{ $topic }}</span></div>
                            @endforeach
                        </details>
                    @elseif($items->isEmpty() && $sections->isEmpty())
                        <div class="text-center text-muted py-4"><i class="bx bx-book-open fs-2 d-block mb-2"></i>Materi pembelajaran sedang disiapkan.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection