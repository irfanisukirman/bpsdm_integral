@extends('layouts.master')
@section('title','Buat Pengetahuan')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @include('wiscoverse.hero')
    @include('wiscoverse.nav')
    <form method="post" enctype="multipart/form-data" action="{{ $knowledge ? route('wiscoverse.update',$knowledge) : route('wiscoverse.store') }}">@csrf @if($knowledge)@method('patch')@endif
        <div class="card card-body mb-3"><h5>Identitas Pengetahuan</h5>
            <div class="row g-3">
                <div class="col-12"><label class="form-label">Judul Pengetahuan</label><input name="title" required maxlength="255" class="form-control" value="{{ old('title',$knowledge?->title) }}"></div>
                <div class="col-12"><label class="form-label">Rangkuman</label><textarea name="summary" class="form-control" rows="4" required>{{ old('summary',$knowledge?->summary) }}</textarea></div>
                <div class="col-md-4"><label class="form-label">Tanggal Pengetahuan</label><input type="date" name="knowledge_date" class="form-control" value="{{ old('knowledge_date',$knowledge?->knowledge_date?->format('Y-m-d') ?? today()->format('Y-m-d')) }}" required></div>
                <div class="col-md-4"><label class="form-label">Kategori</label><select class="form-select" name="category_id"><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id',$knowledge?->category_id)==$category->id)>{{ $category->name }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label">Kata kunci</label><input name="keywords" class="form-control" value="{{ old('keywords',$knowledge?->keywords) }}"></div>
                <div class="col-md-6"><label class="form-label">Pembuat tambahan</label><input type="search" class="form-control mb-2" placeholder="Cari nama pembuat" data-filter-list="authors"><div class="wis-people" id="authors">@foreach($people as $person)<label class="d-flex gap-2 align-items-start py-1"><input class="form-check-input" type="checkbox" name="authors[]" value="{{ $person->id }}" @checked(in_array($person->id,old('authors',$knowledge?->authors->pluck('id')->all() ?? [auth()->id()])) )><span>{{ $person->name }} <small class="text-muted">{{ $person->instansi }}</small></span></label>@endforeach</div></div>
                <div class="col-md-6"><label class="form-label">Visibilitas</label><select id="visibility" class="form-select" name="visibility">@foreach(\App\Models\WiscoverseKnowledge::VISIBILITIES as $key=>$label)<option value="{{ $key }}" @selected(old('visibility',$knowledge?->visibility ?? 'public')===$key)>{{ $label }}</option>@endforeach</select>
                    <div id="audience-box" class="mt-3"><label class="form-label">Pilih pengguna yang dapat mengakses</label><input type="search" class="form-control mb-2" placeholder="Cari pengguna" data-filter-list="audience"><div class="wis-people" id="audience">@foreach($people as $person)<label class="d-flex gap-2 align-items-start py-1"><input class="form-check-input" type="checkbox" name="audience[]" value="{{ $person->id }}" @checked(in_array($person->id,old('audience',$knowledge?->audience->pluck('id')->all() ?? [])))><span>{{ $person->name }} <small class="text-muted">{{ $person->instansi }}</small></span></label>@endforeach</div></div>
                </div>
            </div>
        </div>
        @php $contents = $knowledge?->contents ?? []; @endphp
        <div class="card card-body mb-3"><h5>Konten Pengetahuan</h5><p class="text-muted">Pilih dan isi satu atau beberapa jenis konten.</p>
            <div class="accordion" id="content-types">
                @foreach(['documents'=>'Dokumen','text'=>'Tulisan','video'=>'Video / YouTube','article'=>'Artikel','regulation'=>'Peraturan Pemerintah','innovation'=>'Inovasi','materials'=>'Materi Ruang Belajar'] as $type=>$label)
                    <details class="wis-content mb-2" @if($type==='text' || filled($contents[$type] ?? null)) open @endif><summary>{{ $label }}</summary><div class="p-3">
                        @switch($type)
                            @case('documents')<label class="form-label">Unggah dokumen atau gambar (maks. 20 MB per file)</label><input type="file" class="form-control" name="documents[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.webp">@break
                            @case('text')<textarea name="text" class="form-control" rows="8" placeholder="Tuliskan pengetahuan di sini...">{{ old('text',$contents['text'] ?? '') }}</textarea>@break
                            @case('video')<input name="video" type="url" class="form-control" placeholder="https://www.youtube.com/..." value="{{ old('video',$contents['video'] ?? '') }}"><label class="form-label mt-3">Atau unggah video (MP4/WebM, maks. 20 MB)</label><input type="file" class="form-control" name="video_file" accept="video/mp4,video/webm">@break
                            @case('article')<input name="article" type="url" class="form-control" placeholder="https://..." value="{{ old('article',$contents['article'] ?? '') }}">@break
                            @case('regulation')<div class="row g-3">@foreach(['pp_number'=>'Nomor PP','pp_year'=>'Tahun PP','pp_subject'=>'Tentang PP','pp_reference'=>'Referensi peraturan (opsional)','pp_derivative'=>'Turunan peraturan (opsional)'] as $field=>$caption)<div class="{{ in_array($field,['pp_number','pp_year'])?'col-md-6':'col-12' }}"><label class="form-label">{{ $caption }}</label><input name="{{ $field }}" class="form-control" value="{{ old($field,$contents[$field] ?? '') }}"></div>@endforeach</div>@break
                            @case('innovation')<div class="row g-3"><div class="col-md-6"><label class="form-label">File Inovasi</label><input type="file" name="innovation" class="form-control"></div><div class="col-md-6"><label class="form-label">File Bukti Inovasi</label><input type="file" name="innovation_proof" class="form-control"></div></div>@break
                            @case('materials')<p class="small text-muted">Materi disalin dari pelatihan yang Anda kelola. Pilih materi yang boleh dibagikan.</p><input type="search" class="form-control mb-2" placeholder="Cari materi atau pelatihan" data-filter-list="materials"><div id="materials" class="wis-people">@forelse($materials as $material)<label class="d-flex gap-2 py-1"><input type="checkbox" class="form-check-input" name="materials[]" value="{{ $material->id }}"><span>{{ $material->title }} <small class="text-muted">{{ $material->training_title }}</small></span></label>@empty<p class="text-muted mb-0">Belum ada materi yang dapat dipublikasikan.</p>@endforelse</div>@break
                        @endswitch
                    </div></details>
                @endforeach
            </div>
            @if(!empty($contents['files']))<h6 class="mt-3">Berkas tersimpan</h6>@foreach($contents['files'] as $index=>$file)<label class="d-flex gap-2 mb-2"><input type="checkbox" name="remove_files[]" value="{{ $index }}" class="form-check-input"> Hapus {{ $file['name'] }}</label>@endforeach @endif
            @if(!empty($contents['materials']))<h6 class="mt-3">Materi tersimpan</h6>@foreach($contents['materials'] as $material)<p class="mb-1">{{ $material['title'] }} — {{ $material['training'] }}</p>@endforeach @endif
        </div>
        <div class="d-flex gap-2"><button class="btn btn-success">Simpan Draft</button><a href="{{ route('wiscoverse.index',['tab'=>'mine']) }}" class="btn btn-outline-secondary">Batal</a></div>
    </form>
</div>
@endsection
@push('js')
<script>
document.querySelectorAll('[data-filter-list]').forEach(input => {
    const list = document.getElementById(input.dataset.filterList);
    let timer;
    input.addEventListener('input', () => {
        const term = input.value.toLowerCase().trim();
        list.querySelectorAll('label').forEach(label => {
            label.classList.toggle('d-none', !label.querySelector('input').checked && !label.textContent.toLowerCase().includes(term));
        });
        if (list.id === 'materials') return;
        clearTimeout(timer);
        if (term.length < 2) return;
        timer = setTimeout(async () => {
            const response = await fetch(@json(route('wiscoverse.people')) + '?q=' + encodeURIComponent(term), {headers:{Accept:'application/json'}});
            if (!response.ok || input.value.toLowerCase().trim() !== term) return;
            const people = await response.json();
            list.querySelectorAll('label').forEach(label => { if (!label.querySelector('input').checked) label.remove(); });
            people.forEach(person => {
                if (list.querySelector('input[value="' + person.id + '"]')) return;
                const label = document.createElement('label');
                label.className = 'd-flex gap-2 align-items-start py-1';
                const checkbox = document.createElement('input');
                checkbox.type='checkbox'; checkbox.className='form-check-input'; checkbox.name=list.id+'[]'; checkbox.value=person.id;
                const name = document.createElement('span');
                name.textContent = person.name + (person.instansi ? ' — ' + person.instansi : '');
                label.append(checkbox,name); list.append(label);
            });
        },300);
    });
});
const visibility = document.getElementById('visibility');
function updateAudience(){document.getElementById('audience-box').hidden=visibility.value!=='individual';}
visibility.addEventListener('change',updateAudience);updateAudience();
</script>
@endpush
