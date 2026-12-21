@extends('layouts.master')

@section('title', \App\Models\Training::PROGRAM_SPACES[$programSpace] ?? 'Daftar Pelatihan Khusus')

@section('content')
@php
    $listRoute = \App\Models\Training::programListRoute($programSpace);
    $isProgramSpace = isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]);
    $createUrl = route('trainings.create', $isProgramSpace ? ['program_space' => $programSpace] : ['model' => 'standar']);
    $today = now('Asia/Jakarta');
    $hasFilters = request()->filled('search') || request()->filled('status') || request()->filled('year') || request()->filled('model') || request()->filled('organizer') || request('sort', 'newest') !== 'newest';
@endphp

<div class="training-portfolio">
    <div class="portfolio-header mb-4">
        <div class="min-w-0"><span class="portfolio-kicker">PENGELOLAAN PROGRAM</span><h3 class="fw-bold mb-1">{{ \App\Models\Training::PROGRAM_SPACES[$programSpace] ?? 'Daftar Pelatihan Khusus' }}</h3><p class="text-muted mb-0">Pantau seluruh program pelatihan dan buka pusat kendali dari satu halaman.</p></div>
        <div class="d-flex flex-wrap gap-2">
            @if($organizerParticipantCount !== null)
                <a href="{{ route('organizer.participants') }}" class="btn btn-outline-success">
                    <i class="bx bx-group me-1" aria-hidden="true"></i>Kelola User
                    <span class="badge bg-label-success ms-1">{{ number_format($organizerParticipantCount, 0, ',', '.') }}</span>
                </a>
            @endif
            @if(in_array(auth()->user()->role, ['superadmin', 'admin_bidang'], true))
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#annualTrainingSummary"><i class="bx bx-download me-1" aria-hidden="true"></i>Ekspor Ringkasan Tahunan</button>
            @endif
            @if($isProgramSpace)
                <a class="btn btn-primary px-4" href="{{ $createUrl }}"><i class="bx bx-plus me-1"></i>Buat Pelatihan</a>
            @else
                <div class="dropdown flex-shrink-0"><button class="btn btn-primary dropdown-toggle px-4" data-bs-toggle="dropdown"><i class="bx bx-plus me-1"></i>Buat Pelatihan</button><ul class="dropdown-menu dropdown-menu-end shadow border-0"><li><h6 class="dropdown-header">Pilih model pelatihan</h6></li><li><a class="dropdown-item py-2" href="{{ $createUrl }}"><span class="create-option-icon bg-label-primary"><i class="bx bx-chalkboard"></i></span><span><strong class="d-block">Model Standar</strong><small class="text-muted">Satu metode pelaksanaan</small></span></a></li><li><a class="dropdown-item py-2" href="{{ route('trainings.create', ['model' => 'blended']) }}"><span class="create-option-icon bg-label-warning"><i class="bx bx-sync"></i></span><span><strong class="d-block">Blended Learning</strong><small class="text-muted">Beberapa tahapan pembelajaran</small></span></a></li></ul></div>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success alert-dismissible border-0 shadow-sm"><i class="bx bx-check-circle me-2"></i>{{ session('success') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if(session('error'))<div class="alert alert-danger alert-dismissible border-0 shadow-sm"><i class="bx bx-error-circle me-2"></i>{{ session('error') }}<button class="btn-close" data-bs-dismiss="alert"></button></div>@endif
    @if($errors->hasAny(['destination', 'duplicate_name', 'duplicate']))
        <div class="alert alert-danger" role="alert">
            {{ $errors->first('duplicate') ?: ($errors->first('destination') ?: $errors->first('duplicate_name')) }}
        </div>
    @endif

    <div class="row g-3 mb-4">
        @foreach([
            ['Semua pelatihan',$dashboardStats['total'],'bx-book-open','primary',route($listRoute)],
            ['Sedang berlangsung',$dashboardStats['ongoing'],'bx-pulse','success',route($listRoute,['status'=>'ongoing'])],
            ['Akan datang',$dashboardStats['upcoming'],'bx-calendar-plus','info',route($listRoute,['status'=>'upcoming'])],
            ['Telah selesai',$dashboardStats['completed'],'bx-check-double','secondary',route($listRoute,['status'=>'completed'])],
            ['Peserta aktif',$dashboardStats['participants'],'bx-group','warning',null],
        ] as [$label,$value,$icon,$tone,$url])
            <div class="col-6 col-lg">@if($url)<a href="{{ $url }}" class="portfolio-stat">@else<div class="portfolio-stat">@endif<span class="portfolio-stat__icon bg-label-{{ $tone }}"><i class="bx {{ $icon }}"></i></span><div><strong>{{ number_format($value,0,',','.') }}</strong><small>{{ $label }}</small></div>@if($url)<i class="bx bx-chevron-right ms-auto text-muted"></i></a>@else</div>@endif</div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm filter-card mb-4"><form method="GET" action="{{ route($listRoute) }}" class="card-body p-3"><div class="row g-2 align-items-end"><div class="col-12 col-xl"><label class="form-label small fw-semibold">Cari pelatihan</label><div class="input-group input-group-merge"><span class="input-group-text"><i class="bx bx-search"></i></span><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Nama, lokasi, bidang, atau angkatan..."></div></div><div class="col-6 col-md-3 col-xl-2"><label class="form-label small fw-semibold">Status</label><select name="status" class="form-select"><option value="">Semua status</option><option value="ongoing" @selected(request('status')==='ongoing')>Berlangsung</option><option value="upcoming" @selected(request('status')==='upcoming')>Akan datang</option><option value="completed" @selected(request('status')==='completed')>Selesai</option></select></div><div class="col-6 col-md-3 col-xl-2"><label class="form-label small fw-semibold">Tahun</label><select name="year" class="form-select"><option value="">Semua tahun</option>@foreach($years as $year)<option value="{{ $year }}" @selected((string)request('year')===(string)$year)>{{ $year }}</option>@endforeach</select></div><div class="col-6 col-md-3 col-xl-2"><label class="form-label small fw-semibold">Model</label><select name="model" class="form-select"><option value="">Semua model</option><option value="standar" @selected(request('model')==='standar')>Standar</option><option value="blended" @selected(request('model')==='blended')>Blended</option></select></div><div class="col-6 col-md-3 col-xl-2"><label class="form-label small fw-semibold">Urutkan</label><select name="sort" class="form-select"><option value="newest" @selected(request('sort','newest')==='newest')>Terbaru</option><option value="start_soon" @selected(request('sort')==='start_soon')>Segera dimulai</option><option value="oldest" @selected(request('sort')==='oldest')>Terlama</option><option value="name" @selected(request('sort')==='name')>Nama A–Z</option></select></div>@if($organizers->isNotEmpty())
    <div class="col-6 col-md-3 col-xl-2">
        <label for="training-organizer-filter" class="form-label small fw-semibold">Penyelenggara</label>
        <select id="training-organizer-filter" name="organizer" class="form-select">
            <option value="">Semua penyelenggara</option>
            <option value="integral" @selected(request('organizer') === 'integral')>Integral</option>
            @foreach($organizers as $organizer)
                <option value="{{ $organizer->id }}" @selected((string) request('organizer') === (string) $organizer->id)>{{ $organizer->name }}</option>
            @endforeach
        </select>
    </div>
@endif<div class="col-12 col-md-auto"><div class="d-flex gap-2"><button class="btn btn-primary flex-grow-1"><i class="bx bx-filter-alt me-1"></i>Terapkan</button>@if($hasFilters)<a href="{{ route($listRoute) }}" class="btn btn-outline-secondary"><i class="bx bx-reset"></i></a>@endif</div></div></div></form></div>

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3"><div><h5 class="fw-bold mb-0">Program Pelatihan</h5><small class="text-muted">Menampilkan {{ $trainings->firstItem() ?? 0 }}–{{ $trainings->lastItem() ?? 0 }} dari {{ $trainings->total() }} program</small></div>@if($hasFilters)<span class="badge bg-label-primary align-self-start align-self-sm-center"><i class="bx bx-filter me-1"></i>Filter aktif</span>@endif</div>

    <div class="training-list mb-4">
        @forelse($trainings as $t)
            @php
                $start = \Carbon\Carbon::parse($t->tgl_mulai,'Asia/Jakarta')->startOfDay();
                $end = \Carbon\Carbon::parse($t->tgl_selesai,'Asia/Jakarta')->endOfDay();
                if ($today->lt($start)) { $status='upcoming'; $statusLabel='Akan Datang'; $statusTone='info'; $statusIcon='bx-calendar-plus'; $progress=0; }
                elseif ($today->gt($end)) { $status='completed'; $statusLabel='Selesai'; $statusTone='secondary'; $statusIcon='bx-check-double'; $progress=100; }
                else { $status='ongoing'; $statusLabel='Berlangsung'; $statusTone='success'; $statusIcon='bx-pulse'; $total=max(1,$start->diffInDays($end)+1); $elapsed=$start->diffInDays($today->copy()->startOfDay())+1; $progress=min(100,(int)round($elapsed/$total*100)); }
                if ($isProgramSpace) $statusTone = $t->learning_published ? 'success' : 'warning';
                $current = $t->schedules->first(function($schedule) use ($today) { $from=\Carbon\Carbon::parse($schedule->date.' '.$schedule->start_time,'Asia/Jakarta'); $until=\Carbon\Carbon::parse($schedule->date.' '.$schedule->end_time,'Asia/Jakarta'); return $today->between($from,$until); });
            @endphp
            <article @class(['training-row', 'status-'.$status, 'training-row--active' => $isProgramSpace && $t->learning_published, 'training-row--inactive' => $isProgramSpace && !$t->learning_published])>
                <div class="training-row__line" aria-hidden="true"></div>
                <div class="training-row__content">
                    <div class="training-row__identity">
                        <img class="training-row__thumbnail" loading="lazy" alt=""
                             src="{{ $t->thumbnail_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($t->thumbnail_path) : asset('assets/img/illustrations/man-with-laptop-light.png') }}">
                        <div class="min-w-0">
                            <div class="training-row__badges d-flex flex-wrap align-items-stretch gap-2 mb-2"><span class="badge bg-label-{{ $statusTone }}"><i class="bx {{ $statusIcon }} me-1"></i>{{ $statusLabel }}</span>@if($isProgramSpace)<span class="badge bg-label-{{ $t->learning_published ? 'success' : 'warning' }}">{{ $t->learning_published ? 'Aktif' : 'Nonaktif' }}</span>@endif<span class="badge {{ $isProgramSpace ? 'bg-label-'.$statusTone : ($t->model==='blended' ? 'bg-label-warning':'bg-label-primary') }}">{{ $t->model==='blended' ? 'Blended':'Standar' }}</span>@if($t->pending_participants_count)<span class="badge bg-label-danger">{{ $t->pending_participants_count }} peserta menunggu</span>@endif</div>
                            <span class="training-row__program">{{ $t->program_evaluasi ?: 'PROGRAM PELATIHAN' }} · ANGKATAN {{ $t->angkatan }}</span>
                            <h5 class="training-row__title">{{ $t->nama_pelatihan }}</h5>
                            <div class="training-row__location"><i class="bx bx-map"></i><span>{{ $t->lokasi ?: 'Lokasi belum ditentukan' }}</span></div>
                        </div>
                    </div>

                    <div class="training-row__details">
                        <div class="detail-item"><span><i class="bx bx-calendar"></i>Periode</span><strong>{{ $start->translatedFormat('d M') }}–{{ $end->translatedFormat('d M Y') }}</strong></div>
                        <div class="detail-item"><span><i class="bx bx-buildings"></i>Penyelenggara</span><strong>{{ $t->learningOrganizer?->name ?? $t->bidang }}</strong></div>
                        <div class="compact-metrics"><div><strong>{{ $t->approved_participants_count }}/{{ $t->jumlah_peserta }}</strong><span>Peserta</span></div><div><strong>{{ $t->learning_schedules_count }}</strong><span>Jadwal</span></div><div><strong>{{ $t->jp }}</strong><span>JP</span></div></div>
                    </div>

                    <div class="training-row__monitor">
                        <div class="d-flex justify-content-between align-items-center mb-1"><small>{{ $status==='completed' ? 'Pelaksanaan selesai' : ($status==='upcoming' ? 'Belum dimulai' : 'Progres waktu') }}</small><strong>{{ $progress }}%</strong></div><div class="progress mb-3"><div class="progress-bar bg-{{ $statusTone }}" style="width:{{ $progress }}%"></div></div>
                        @if($current)<div class="compact-live"><span class="live-dot"></span><div><small>SEDANG BERLANGSUNG</small><strong>{{ $current->activity }}</strong><span>{{ substr($current->start_time,0,5) }}–{{ substr($current->end_time,0,5) }} WIB</span></div></div>@elseif($t->pending_participants_count)<div class="compact-alert"><i class="bx bx-user-plus"></i><span>{{ $t->pending_participants_count }} pengajuan perlu diperiksa</span></div>@else<div class="compact-ready"><i class="bx bx-check-circle"></i><span>{{ $status==='completed' ? 'Seluruh agenda telah selesai' : 'Tidak ada perhatian mendesak' }}</span></div>@endif
                    </div>

                    <div class="training-row__actions"><a href="{{ route($isProgramSpace ? 'trainings.program-details' : 'trainings.manage', $t) }}" class="btn {{ $isProgramSpace && !$t->learning_published ? 'btn-warning' : 'btn-primary' }}"><i class="bx bx-grid-alt me-1"></i>Kelola</a><div class="dropdown"><button class="btn btn-icon btn-outline-secondary" data-bs-toggle="dropdown" data-bs-boundary="viewport"><i class="bx bx-dots-vertical-rounded"></i></button><div class="dropdown-menu dropdown-menu-end shadow border-0"><a class="dropdown-item" href="{{ route('trainings.edit',$t) }}"><i class="bx bx-edit-alt me-2 text-warning"></i>Edit Pelatihan</a>@if($isProgramSpace)
    <form method="POST" action="{{ route($t->classroomRoute('publish'), $t) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="published" value="{{ $t->learning_published ? 0 : 1 }}">
        <button type="submit" class="dropdown-item">
            <i class="bx {{ $t->learning_published ? 'bx-hide' : 'bx-show' }} me-2" aria-hidden="true"></i>
            {{ $t->learning_published ? 'Nonaktifkan Pelatihan' : 'Aktifkan Pelatihan' }}
        </button>
    </form>
@endif
    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#duplicateProgramModal"
        data-action="{{ route('trainings.program-duplicate', $t) }}" data-training-name="{{ $t->nama_pelatihan }}"
        data-organizer="{{ $t->learning_organizer_id ?? 'integral' }}" data-bidang="{{ $t->bidang }}">
        <i class="bx bx-copy me-2" aria-hidden="true"></i>Duplikat Pelatihan
    </button>
<div class="dropdown-divider"></div><form action="{{ route('trainings.destroy',$t) }}" method="POST" class="delete-training-form" data-training-name="{{ $t->nama_pelatihan }}">@csrf @method('DELETE')<button class="dropdown-item text-danger"><i class="bx bx-trash me-2"></i>Hapus Pelatihan</button></form></div></div></div>
                </div>
            </article>
        @empty
            <div class="portfolio-empty"><span><i class="bx {{ $hasFilters ? 'bx-search-alt':'bx-book-open' }}"></i></span><h4>{{ $hasFilters ? 'Pelatihan tidak ditemukan':'Belum ada pelatihan' }}</h4><p>{{ $hasFilters ? 'Coba ubah kata kunci atau hapus beberapa filter pencarian.' : 'Buat program pelatihan pertama untuk mulai mengelola peserta dan jadwal.' }}</p>@if($hasFilters)<a href="{{ route($listRoute) }}" class="btn btn-outline-primary"><i class="bx bx-reset me-1"></i>Reset Filter</a>@else<a href="{{ $createUrl }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i>Buat Pelatihan</a>@endif</div>
        @endforelse
    </div>

    @if($trainings->hasPages())<div class="card border-0 shadow-sm"><div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3"><small class="text-muted">Halaman {{ $trainings->currentPage() }} dari {{ $trainings->lastPage() }}</small><div>{{ $trainings->onEachSide(1)->links() }}</div></div></div>@endif
</div>

    @if(in_array(auth()->user()->role, ['superadmin', 'admin_bidang'], true))
    <div class="modal fade" id="annualTrainingSummary" tabindex="-1" aria-labelledby="annualTrainingSummaryTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="GET" action="{{ route('trainings.export-summary') }}" class="modal-content">
                @if(isset(\App\Models\Training::PROGRAM_SPACES[$programSpace]))<input type="hidden" name="program_space" value="{{ $programSpace }}">@endif
                <div class="modal-header">
                    <h5 class="modal-title" id="annualTrainingSummaryTitle">Ekspor Ringkasan Tahunan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="annualTrainingYear">Tahun Mulai Pelatihan</label>
                    @php
                        $exportYears = $years->isEmpty() ? collect([$today->year]) : $years;
                        $exportYear = request()->integer('year') ?: ($exportYears->contains($today->year) ? $today->year : $exportYears->first());
                    @endphp
                    <select id="annualTrainingYear" name="year" class="form-select" required>
                        @foreach($exportYears as $year)
                            <option value="{{ $year }}" @selected((int) $exportYear === (int) $year)>{{ $year }}</option>
                        @endforeach
                    </select>
                    <p class="form-text mb-0">Jumlah peserta dihitung dari pendaftaran yang disetujui.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button class="btn btn-primary" type="submit"><i class="bx bx-download me-1" aria-hidden="true"></i>Unduh Excel</button>
                </div>
            </form>
        </div>
    </div>
    @endif

<div class="modal fade" id="duplicateProgramModal" tabindex="-1" aria-labelledby="duplicateProgramTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="duplicateProgramTitle">Duplikat Pelatihan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="fw-semibold" data-duplicate-source></p>
                @php($chooseOrganizer = in_array(auth()->user()->role, ['superadmin', 'admin_bidang'], true))
                <div class="mb-3">
                    <label for="duplicate-destination" class="form-label">Platform tujuan</label>
                    <select id="duplicate-destination" name="destination" class="form-select" required>
                        @foreach(($chooseOrganizer ? ['pelatihan' => 'Pelatihan Khusus Integral', ...\App\Models\Training::PROGRAM_SPACES] : \App\Models\Training::PROGRAM_SPACES) as $value => $label)
                            <option value="{{ $value }}" @selected($programSpace === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @if($chooseOrganizer)
                    <div class="mb-3">
                        <label for="duplicate-organizer" class="form-label">Penyelenggara tujuan</label>
                        <select id="duplicate-organizer" name="destination_organizer" class="form-select" required>
                            <option value="integral">Internal Integral</option>
                            @foreach($duplicateOrganizers as $destinationOrganizer)
                                <option value="{{ $destinationOrganizer->id }}">{{ $destinationOrganizer->name }} (Kolaborasi)</option>
                            @endforeach
                        </select>
                        <div class="form-text">Pelatihan Khusus dikelola oleh bidang internal Integral.</div>
                    </div>
                    <div class="mb-3" id="duplicate-internal-field">
                        <label for="duplicate-bidang" class="form-label">Bidang internal tujuan</label>
                        @if(auth()->user()->role === 'superadmin')
                            <select id="duplicate-bidang" name="destination_bidang" class="form-select" required>
                                @foreach(\App\Models\Bidang::names() as $bidang)
                                    <option value="{{ $bidang }}">{{ $bidang }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="duplicate-bidang" class="form-control" value="{{ auth()->user()->bidang }}" readonly>
                        @endif
                    </div>
                @else
                    <div class="alert alert-info small">Penyelenggara tujuan mengikuti instansi kolaborasi Anda.</div>
                @endif
                <label for="duplicate-name" class="form-label">Nama salinan (opsional)</label>
                <input id="duplicate-name" name="duplicate_name" class="form-control" maxlength="255" placeholder="Nama pelatihan (Salinan)">
                <p class="form-text mb-0 mt-2">Ruang belajar, jadwal, dan tahapan ikut disalin. Daftar peserta dan progres salinan mulai kosong.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Buat Salinan</button>
            </div>
        </form>
    </div>
</div>
<div class="modal fade" id="deleteTrainingModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content border-0 shadow-lg"><div class="modal-header bg-label-danger border-0 p-4"><div class="d-flex align-items-center gap-3"><span class="delete-icon"><i class="bx bx-trash"></i></span><div><small class="text-danger fw-bold">TINDAKAN PERMANEN</small><h5 class="modal-title fw-bold mb-0">Hapus Pelatihan?</h5></div></div><button class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><p class="text-muted mb-2">Anda akan menghapus pelatihan:</p><div class="delete-target" id="deleteTrainingName">-</div><div class="alert alert-warning border-0 mt-3 mb-0"><i class="bx bx-error-circle me-1"></i>Seluruh data pelatihan terkait akan ikut dihapus. Akun pengguna tetap aman.</div></div><div class="modal-footer"><button class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger" id="confirmDeleteTraining"><i class="bx bx-trash me-1"></i>Ya, Hapus Seluruh Data</button></div></div></div></div>

@push('js')
<script>
    const duplicateModal = document.getElementById('duplicateProgramModal');
    const destination = duplicateModal.querySelector('#duplicate-destination');
    const organizer = duplicateModal.querySelector('#duplicate-organizer');
    const internalField = duplicateModal.querySelector('#duplicate-internal-field');
    const bidang = duplicateModal.querySelector('#duplicate-bidang');

    function refreshDuplicateDestination() {
        if (!organizer) return;
        const special = destination.value === 'pelatihan';
        if (special) organizer.value = 'integral';
        [...organizer.options].forEach(option => {
            option.disabled = special && option.value !== 'integral';
        });
        internalField.hidden = organizer.value !== 'integral';
        bidang.disabled = internalField.hidden;
    }

    destination.addEventListener('change', refreshDuplicateDestination);
    organizer?.addEventListener('change', refreshDuplicateDestination);
    duplicateModal.addEventListener('show.bs.modal', event => {
        const trigger = event.relatedTarget;
        const form = event.target.querySelector('form');
        form.reset();
        form.action = trigger.dataset.action;
        form.querySelector('[data-duplicate-source]').textContent = trigger.dataset.trainingName;
        if (organizer) {
            organizer.value = [...organizer.options].some(option => option.value === trigger.dataset.organizer)
                ? trigger.dataset.organizer : 'integral';
            if (bidang instanceof HTMLSelectElement && [...bidang.options].some(option => option.value === trigger.dataset.bidang)) {
                bidang.value = trigger.dataset.bidang;
            }
        }
        refreshDuplicateDestination();
    });
</script>
<script>
document.addEventListener('DOMContentLoaded',function(){const element=document.getElementById('deleteTrainingModal');const modal=new bootstrap.Modal(element);const name=document.getElementById('deleteTrainingName');const confirm=document.getElementById('confirmDeleteTraining');let form=null;document.querySelectorAll('.delete-training-form').forEach(item=>item.addEventListener('submit',event=>{event.preventDefault();form=item;name.textContent=item.dataset.trainingName||'Pelatihan ini';confirm.disabled=false;confirm.innerHTML='<i class="bx bx-trash me-1"></i>Ya, Hapus Seluruh Data';modal.show()}));confirm.addEventListener('click',function(){if(!form)return;this.disabled=true;this.innerHTML='<span class="spinner-border spinner-border-sm me-1"></span>Menghapus...';form.submit()});element.addEventListener('hidden.bs.modal',()=>form=null)});
</script>
@endpush

@push('css')
<style>
.training-portfolio{width:100%;min-width:0}.min-w-0{min-width:0}.portfolio-header{display:flex;align-items:center;justify-content:space-between;gap:2rem}.portfolio-kicker{display:block;margin-bottom:.35rem;color:#696cff;font-size:.7rem;font-weight:700;letter-spacing:.12em}.create-option-icon{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:10px;font-size:1.15rem}.dropdown-item{display:flex;align-items:center;gap:.7rem}.portfolio-stat{display:flex;align-items:center;gap:.7rem;height:100%;min-width:0;padding:.9rem;border:1px solid #ececf2;border-radius:.8rem;background:#fff;color:inherit;box-shadow:0 .15rem .55rem rgba(67,89,113,.06);transition:.2s}.portfolio-stat:hover{color:inherit;transform:translateY(-1px);box-shadow:0 .35rem .85rem rgba(67,89,113,.1)}.portfolio-stat__icon{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:10px;font-size:1.15rem}.portfolio-stat strong,.portfolio-stat small{display:block}.portfolio-stat strong{font-size:1.2rem;line-height:1.2}.portfolio-stat small{color:#8592a3;white-space:nowrap}.filter-card .form-label{margin-bottom:.3rem}.training-list{display:grid;gap:.8rem}.training-row{position:relative;overflow:visible;border:1px solid #e7e7ed;border-radius:.85rem;background:#fff;box-shadow:0 .15rem .55rem rgba(67,89,113,.05);transition:.2s}.training-row:hover{border-color:#c9cbff;box-shadow:0 .4rem 1rem rgba(67,89,113,.1)}.training-row:focus-within{z-index:5}.training-row__line{position:absolute;top:0;bottom:0;left:0;width:4px;border-radius:.85rem 0 0 .85rem;background:#a1acb8}.status-ongoing .training-row__line{background:#28a66a}.status-upcoming .training-row__line{background:#03c3ec}.training-row__content{display:grid;grid-template-columns:minmax(260px,1.45fr) minmax(235px,1fr) minmax(220px,.9fr) auto;align-items:center;gap:1.25rem;min-width:0;padding:1rem 1.1rem 1rem 1.35rem}.training-row__identity,.training-row__details,.training-row__monitor{min-width:0}.training-row__program{display:block;color:#696cff;font-size:.64rem;font-weight:700;letter-spacing:.06em}.training-row__title{margin:.25rem 0 .3rem;font-size:1rem;font-weight:700;line-height:1.35;overflow-wrap:anywhere}.training-row__location{display:flex;align-items:flex-start;gap:.35rem;color:#697a8d;font-size:.75rem}.training-row__location i{color:#ff5b3d}.training-row__details{display:grid;gap:.5rem}.detail-item span,.detail-item strong{display:block}.detail-item span{color:#8592a3;font-size:.65rem}.detail-item span i{margin-right:.3rem;color:#696cff}.detail-item strong{font-size:.73rem;line-height:1.3}.compact-metrics{display:flex;gap:.45rem}.compact-metrics>div{min-width:58px;padding:.35rem .5rem;border-radius:.5rem;background:#f7f7fa;text-align:center}.compact-metrics strong,.compact-metrics span{display:block}.compact-metrics strong{font-size:.75rem}.compact-metrics span{color:#8592a3;font-size:.6rem}.training-row__monitor .progress{height:5px}.training-row__monitor>div:first-child small{color:#8592a3;font-size:.68rem}.training-row__monitor>div:first-child strong{font-size:.72rem}.compact-live,.compact-alert,.compact-ready{display:flex;align-items:center;gap:.55rem;min-width:0;padding:.55rem .65rem;border-radius:.55rem}.compact-live{background:#f0faf5;color:#24794d}.compact-alert{background:#fff8e8;color:#946b10}.compact-ready{background:#f6f7f8;color:#697a8d}.compact-live small,.compact-live strong,.compact-live span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.compact-live small{font-size:.55rem;font-weight:700}.compact-live strong{font-size:.7rem}.compact-live span{font-size:.62rem}.compact-alert span,.compact-ready span{font-size:.68rem}.live-dot{flex:0 0 8px;width:8px;height:8px;border-radius:50%;background:#28a66a;animation:pulse 1.8s infinite}.training-row__actions{display:flex;align-items:center;justify-content:flex-end;gap:.45rem}.portfolio-empty{padding:4rem 1rem;border:1px dashed #d9dbe0;border-radius:.85rem;background:#fff;text-align:center}.portfolio-empty>span{display:grid;place-items:center;width:70px;height:70px;margin:0 auto 1rem;border-radius:50%;background:#eef0ff;color:#696cff;font-size:2rem}.portfolio-empty p{max-width:520px;margin:0 auto 1.25rem;color:#8592a3}.delete-icon{display:grid;place-items:center;flex:0 0 50px;width:50px;height:50px;border-radius:50%;background:rgba(255,62,29,.14);color:#ff3e1d;font-size:1.5rem}.delete-target{padding:1rem;border:1px solid #ffb8aa;border-radius:.7rem;background:#fff5f3;font-weight:700;overflow-wrap:anywhere}.pagination{margin-bottom:0}@keyframes pulse{0%{box-shadow:0 0 0 0 rgba(40,166,106,.45)}70%{box-shadow:0 0 0 8px rgba(40,166,106,0)}100%{box-shadow:0 0 0 0 rgba(40,166,106,0)}}
html .training-portfolio .training-row.training-row--active > .training-row__line { background: #28a66a !important; }
html .training-portfolio .training-row.training-row--inactive > .training-row__line { background: #e67e22 !important; }
.training-row--active { --program-accent: #008444; }
.training-row--inactive { --program-accent: #c46616; }
html[data-integral-theme="dark"] .training-row--active { --program-accent: #8ce8b0; }
html[data-integral-theme="dark"] .training-row--inactive { --program-accent: #f4ce78; }
html .training-portfolio :is(.training-row--active, .training-row--inactive) :is(.training-row__program, .detail-item i) {
    color: var(--program-accent) !important;
}
html .training-portfolio .training-row--inactive .compact-live {
    background: var(--integral-orange-soft, #fff1df);
    color: var(--integral-orange-ink, #914709);
}
.training-row--inactive .live-dot { background: #e67e22; animation: none; }
[data-integral-theme="dark"] .training-portfolio :is(.training-row,.portfolio-stat,.portfolio-empty) {
    background: var(--integral-surface);
    border-color: var(--integral-border);
    color: var(--integral-text);
}
[data-integral-theme="dark"] .training-row:hover { border-color: var(--integral-brand-accent); }
[data-integral-theme="dark"] .training-portfolio :is(.training-row__program,.portfolio-kicker,.detail-item i) {
    color: var(--integral-brand-ink);
}
[data-integral-theme="dark"] .training-portfolio :is(.training-row__location,.detail-item span,.compact-metrics span,.training-row__monitor small,.portfolio-stat small,.portfolio-empty p) {
    color: var(--integral-muted);
}
[data-integral-theme="dark"] .training-row__location i { color: #ffb184; }
[data-integral-theme="dark"] .training-portfolio :is(.compact-metrics > div,.compact-ready) {
    background: var(--integral-raised);
    color: var(--integral-text);
}
[data-integral-theme="dark"] .compact-live { background: #193c32; color: #a0e4c1; }
[data-integral-theme="dark"] .compact-alert { background: #453920; color: #f5dfa2; }
[data-integral-theme="dark"] .training-row__details { border-color: var(--integral-border); }
.training-row__identity{display:flex;align-items:center;gap:.8rem}
.training-row__badges > .badge{display:inline-flex;align-items:center}
.training-row__thumbnail{width:clamp(4.75rem,8vw,7.5rem);aspect-ratio:16/9;object-fit:cover;flex-shrink:0;border-radius:.65rem;background:#edf5ef}
@media(max-width:1199.98px){.training-row__content{grid-template-columns:minmax(250px,1.3fr) minmax(220px,1fr) auto}.training-row__monitor{display:none}.portfolio-stat small{white-space:normal}}
@media(max-width:991.98px){.training-row__content{grid-template-columns:1fr auto}.training-row__details{grid-column:1/-1;grid-template-columns:1fr 1fr auto;padding-top:.75rem;border-top:1px solid #eee}.compact-metrics{justify-content:flex-end}}
@media(max-width:767.98px){.portfolio-header{align-items:flex-start;flex-direction:column;gap:1rem}.portfolio-header .dropdown,.portfolio-header .dropdown-toggle{width:100%}.training-row__content{grid-template-columns:1fr}.training-row__actions{justify-content:stretch}.training-row__actions .btn-primary{flex:1}.training-row__details{grid-template-columns:1fr}.compact-metrics{justify-content:flex-start}.filter-card .btn{min-height:38px}}
@media(max-width:479.98px){.portfolio-stat{align-items:flex-start;flex-direction:column}.portfolio-stat>.bx-chevron-right{display:none}.training-row__content{padding:.9rem .9rem .9rem 1.15rem}}
</style>
@endpush
@endsection
