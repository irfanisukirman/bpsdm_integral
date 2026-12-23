@extends('layouts.master')
@section('title','Buat Pengetahuan')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-pdf">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @include('wiscoverse.nav')
    <form method="post" enctype="multipart/form-data" action="{{ $knowledge ? route('wiscoverse.update',$knowledge) : route('wiscoverse.store') }}">@csrf @if($knowledge)@method('patch')@endif
        <div class="card card-body mb-3"><h5>Identitas Pengetahuan</h5>
            <div class="row g-3">
                <div class="col-12"><label class="form-label">Judul Pengetahuan</label><input name="title" required maxlength="255" class="form-control" value="{{ old('title',$knowledge?->title) }}"></div>
                <div class="col-12">
                    <label class="form-label" for="knowledge-thumbnail">Thumbnail Pengetahuan (opsional)</label>
                    <div class="wis-knowledge-thumb-input">
                        <img id="knowledge-thumbnail-preview" src="{{ $knowledge?->thumbnailUrl() ?? asset('assets/img/illustrations/wiscoverse-knowledge-default.jpg') }}" alt="Pratinjau thumbnail">
                        <div class="flex-grow-1">
                            <input id="knowledge-thumbnail" name="thumbnail" type="file" class="form-control" accept="image/jpeg,image/png,image/webp">
                            <small class="text-muted">JPG, PNG atau WebP · Maks. 5 MB. Disarankan gambar landscape 16:9.</small>
                            @if($knowledge?->thumbnail_path)
                                <div class="form-check mt-2"><input id="remove-knowledge-thumbnail" name="remove_thumbnail" value="1" type="checkbox" class="form-check-input" @checked(old('remove_thumbnail'))><label for="remove-knowledge-thumbnail" class="form-check-label">Gunakan thumbnail standar</label></div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    @include('wiscoverse.rich-editor',[
                        'editorField'=>'summary',
                        'editorLabel'=>'Rangkuman',
                        'editorInitial'=>$knowledge?->summary_html ?? $knowledge?->summary ?? '',
                        'editorFormatted'=>$knowledge?->summary_html !== null,
                        'editorSources'=>$knowledge?->summaryImageSources() ?? [],
                        'editorLimit'=>15000,
                        'editorPlaceholder'=>'Tuliskan rangkuman pengetahuan...',
                    ])
                </div>
                <div class="col-md-4"><label class="form-label">Tanggal Pengetahuan</label><input type="date" name="knowledge_date" class="form-control" value="{{ old('knowledge_date',$knowledge?->knowledge_date?->format('Y-m-d') ?? today()->format('Y-m-d')) }}" required></div>
                <div class="col-md-4"><label class="form-label">Kategori</label><select class="form-select" name="category_id"><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id',$knowledge?->category_id)==$category->id)>{{ $category->name }}</option>@endforeach</select></div>
                <div class="col-md-4">
                    <label class="form-label" for="wis-keyword-draft">Kata kunci</label>
                    <input id="wis-keyword-source" name="keywords" class="form-control" maxlength="255" value="{{ old('keywords',$knowledge?->keywords) }}">
                    <div id="wis-keyword-editor" class="wis-keyword-editor" hidden>
                        <div id="wis-keyword-chips" class="wis-keyword-chips"></div>
                        <input id="wis-keyword-draft" type="text" class="wis-keyword-draft" placeholder="Ketik kata kunci, lalu Enter" aria-label="Tambah tagar" autocomplete="off">
                    </div>
                    <small class="text-muted">Tekan Enter untuk menambahkan tagar.</small>
                    <small id="wis-keyword-error" class="text-danger d-block" role="alert" hidden></small>
                </div>
                <div class="col-md-6"><label class="form-label">Pembuat tambahan</label><input type="search" class="form-control mb-2" placeholder="Cari nama pembuat" data-filter-list="authors"><div class="wis-people" id="authors">@foreach($people as $person)<label class="d-flex gap-2 align-items-start py-1"><input class="form-check-input" type="checkbox" name="authors[]" value="{{ $person->id }}" @checked(in_array($person->id,old('authors',$knowledge?->authors->pluck('id')->all() ?? [auth()->id()])) )><span>{{ $person->name }} <small class="text-muted">{{ $person->instansi }}</small></span></label>@endforeach</div></div>
                <div class="col-md-6"><label class="form-label">Visibilitas</label><select id="visibility" class="form-select" name="visibility">@foreach(\App\Models\WiscoverseKnowledge::VISIBILITIES as $key=>$label)<option value="{{ $key }}" @selected(old('visibility',$knowledge?->visibility ?? 'public')===$key)>{{ $label }}</option>@endforeach</select>
                    <div id="audience-box" class="mt-3"><label class="form-label">Pilih pengguna yang dapat mengakses</label><input type="search" class="form-control mb-2" placeholder="Cari pengguna" data-filter-list="audience"><div class="wis-people" id="audience">@foreach($people as $person)<label class="d-flex gap-2 align-items-start py-1"><input class="form-check-input" type="checkbox" name="audience[]" value="{{ $person->id }}" @checked(in_array($person->id,old('audience',$knowledge?->audience->pluck('id')->all() ?? [])))><span>{{ $person->name }} <small class="text-muted">{{ $person->instansi }}</small></span></label>@endforeach</div></div>
                </div>
            </div>
        </div>
        @php
            $contents = $knowledge?->contents ?? [];
            $contentTypes = [
                'documents'=>'Dokumen',
                'text'=>'Tulisan',
                'video'=>'Video / YouTube',
                'article'=>'Artikel / Tautan',
                'regulation'=>'Peraturan Pemerintah',
                'innovation'=>'Inovasi',
                'materials'=>'Materi Ruang Belajar',
            ];
            $fileKinds = ['documents'=>['documents'],'video'=>['video_file'],'innovation'=>['innovation','innovation_proof'],'materials'=>['material']];
            $fieldsByType = [
                'text'=>['text'],
                'video'=>['video'],
                'article'=>['article'],
                'regulation'=>['pp_number','pp_year','pp_subject','pp_reference','pp_derivative'],
            ];
            $filledTypes = collect($contentTypes)->keys()->filter(function ($type) use ($contents,$fileKinds,$fieldsByType) {
                return collect($fieldsByType[$type] ?? [])->contains(fn ($field) => filled(old($field,$contents[$field] ?? null)))
                    || collect($contents['files'] ?? [])->contains(fn ($file) => in_array($file['kind'],$fileKinds[$type] ?? [],true))
                    || ($type === 'materials' && (filled($contents['materials'] ?? []) || filled(old('materials'))));
            })->all();
            $selectedType = old('content_type',reset($filledTypes) ?: '');
            if (!is_string($selectedType) || !isset($contentTypes[$selectedType])) $selectedType = '';
        @endphp
        <div class="card card-body mb-3">
            <h5>Konten Pengetahuan</h5>
            <label for="content-type" class="form-label">Jenis Konten</label>
            <select id="content-type" name="content_type" class="form-select">
                <option value="">Pilih jenis konten</option>
                @foreach($contentTypes as $type=>$label)
                    <option value="{{ $type }}" data-label="{{ $label }}" @selected($selectedType===$type)>{{ $label }}{{ in_array($type,$filledTypes,true) ? ' (sudah diisi)' : '' }}</option>
                @endforeach
            </select>
            <small class="text-muted mt-2">Anda dapat berpindah pilihan untuk menambahkan jenis lain. Konten yang sudah diisi tetap tersimpan saat menyimpan draft.</small>
            <div id="content-types" class="mt-3">
                @foreach($contentTypes as $type=>$label)
                    <section class="wis-content-panel" data-content-panel="{{ $type }}" @if($type==='materials' && !empty($contents['materials'])) data-stored-materials @endif @if($selectedType!==$type) hidden @endif>
                        <h6 class="mb-3">{{ $label }}</h6>
                        @switch($type)
                            @case('documents')<label class="form-label">Unggah dokumen PDF (maks. 20 MB per file)</label><input type="file" class="form-control" name="documents[]" multiple accept=".pdf,application/pdf">@break
                            @case('text')<textarea name="text" class="form-control" rows="8" placeholder="Tuliskan pengetahuan di sini...">{{ old('text',$contents['text'] ?? '') }}</textarea>@break
                            @case('video')<label class="form-label" for="knowledge-youtube">Tautan YouTube</label><input id="knowledge-youtube" name="video" type="url" class="form-control" placeholder="https://www.youtube.com/watch?v=..." value="{{ old('video',$contents['video'] ?? '') }}"><small class="form-text">Salin tautan video YouTube. Video akan ditampilkan langsung di halaman pengetahuan.</small>@break
                            @case('article')<input name="article" type="url" class="form-control" placeholder="https://..." value="{{ old('article',$contents['article'] ?? '') }}">@break
                            @case('regulation')<div class="row g-3">@foreach(['pp_number'=>'Nomor PP','pp_year'=>'Tahun PP','pp_subject'=>'Tentang PP','pp_reference'=>'Referensi peraturan (opsional)','pp_derivative'=>'Turunan peraturan (opsional)'] as $field=>$caption)<div class="{{ in_array($field,['pp_number','pp_year'])?'col-md-6':'col-12' }}"><label class="form-label">{{ $caption }}</label><input name="{{ $field }}" class="form-control" value="{{ old($field,$contents[$field] ?? '') }}"></div>@endforeach</div>@break
                            @case('innovation')<div class="row g-3"><div class="col-md-6"><label class="form-label">File Inovasi (PDF)</label><input type="file" name="innovation" class="form-control" accept=".pdf,application/pdf"></div><div class="col-md-6"><label class="form-label">File Bukti Inovasi (PDF)</label><input type="file" name="innovation_proof" class="form-control" accept=".pdf,application/pdf"></div></div>@break
                            @case('materials')<p class="small text-muted">Materi disalin dari pelatihan yang Anda kelola. Pilih materi yang boleh dibagikan.</p><input type="search" class="form-control mb-2" placeholder="Cari materi atau pelatihan" data-filter-list="materials"><div id="materials" class="wis-people">@forelse($materials as $material)<label class="d-flex gap-2 py-1"><input type="checkbox" class="form-check-input" name="materials[]" value="{{ $material->id }}" @checked(in_array($material->id,(array) old('materials',[])))><span>{{ $material->title }} <small class="text-muted">{{ $material->training_title }}</small></span></label>@empty<p class="text-muted mb-0">Belum ada materi yang dapat dipublikasikan.</p>@endforelse</div>@break
                        @endswitch
                        @php
                            $storedFiles = collect($contents['files'] ?? [])->filter(fn ($file) => in_array($file['kind'],$fileKinds[$type] ?? [],true));
                        @endphp
                        @if($storedFiles->isNotEmpty())
                            <div class="mt-3 pt-3 border-top"><h6 class="mb-2">Berkas tersimpan</h6>
                                @foreach($storedFiles as $index=>$file)
                                    <label class="d-flex gap-2 mb-2"><input type="checkbox" name="remove_files[]" value="{{ $index }}" class="form-check-input" @checked(in_array($index,(array) old('remove_files',[])))><span class="text-break">Hapus {{ $file['name'] }}</span></label>
                                @endforeach
                            </div>
                        @endif
                        @if($type==='materials' && !empty($contents['materials']))
                            <div class="mt-3 pt-3 border-top"><h6>Materi tersimpan</h6>@foreach($contents['materials'] as $material)<p class="mb-1">{{ $material['title'] }} — {{ $material['training'] }}</p>@endforeach</div>
                        @endif
                    </section>
                @endforeach
            </div>
        </div>
        <div class="d-flex gap-2"><button type="submit" class="btn btn-success">Simpan Draft</button><a href="{{ route('wiscoverse.index',['tab'=>'mine']) }}" class="btn btn-outline-secondary">Batal</a></div>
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
const contentType = document.getElementById('content-type');
const contentPanels = document.querySelectorAll('[data-content-panel]');

function showContentType(type) {
    contentPanels.forEach(panel => {
        panel.hidden = panel.dataset.contentPanel !== type;
    });
}

function updateContentOptions() {
    contentPanels.forEach(panel => {
        const type = panel.dataset.contentPanel;
        const hasInput = Array.from(panel.querySelectorAll('input[name],textarea[name]')).some(input => {
            if (input.name === 'remove_files[]') return false;
            if (input.type === 'checkbox') return input.checked;
            if (input.type === 'file') return input.files.length > 0;
            return input.value.trim() !== '';
        });
        const option = Array.from(contentType.options).find(item => item.value === type);
        const hasStoredContent = panel.hasAttribute('data-stored-materials') ||
            Array.from(panel.querySelectorAll('input[name="remove_files[]"]')).some(input => !input.checked);
        option.textContent = option.dataset.label + (hasInput || hasStoredContent ? ' (sudah diisi)' : '');
    });
}

contentType.addEventListener('change', () => showContentType(contentType.value));
contentPanels.forEach(panel => {
    panel.addEventListener('input', updateContentOptions);
    panel.addEventListener('change', updateContentOptions);
});

// Reveal a hidden content panel if browser validation flags one of its fields.
let handlingInvalid = false;
contentType.closest('form').addEventListener('invalid', event => {
    const panel = event.target.closest('[data-content-panel]');
    if (panel && !handlingInvalid) {
        handlingInvalid = true;
        contentType.value = panel.dataset.contentPanel;
        showContentType(contentType.value);
        queueMicrotask(() => { handlingInvalid = false; });
    }
}, true);
showContentType(contentType.value);
updateContentOptions();
const knowledgeThumbnail = document.getElementById('knowledge-thumbnail');
const knowledgeThumbnailPreview = document.getElementById('knowledge-thumbnail-preview');
const removeKnowledgeThumbnail = document.getElementById('remove-knowledge-thumbnail');
const defaultKnowledgeThumbnail = @json(asset('assets/img/illustrations/wiscoverse-knowledge-default.jpg'));
const originalKnowledgeThumbnail = knowledgeThumbnailPreview.src;
let knowledgeThumbnailObjectUrl = null;
function showKnowledgeThumbnail() {
    if (knowledgeThumbnailObjectUrl) URL.revokeObjectURL(knowledgeThumbnailObjectUrl);
    knowledgeThumbnailObjectUrl = null;
    const file = knowledgeThumbnail.files[0];
    if (file) {
        knowledgeThumbnailObjectUrl = URL.createObjectURL(file);
        knowledgeThumbnailPreview.src = knowledgeThumbnailObjectUrl;
    } else {
        knowledgeThumbnailPreview.src = removeKnowledgeThumbnail?.checked ? defaultKnowledgeThumbnail : originalKnowledgeThumbnail;
    }
}
knowledgeThumbnail.addEventListener('change', () => {
    if (knowledgeThumbnail.files.length && removeKnowledgeThumbnail) removeKnowledgeThumbnail.checked = false;
    showKnowledgeThumbnail();
});
removeKnowledgeThumbnail?.addEventListener('change', () => {
    if (removeKnowledgeThumbnail.checked) knowledgeThumbnail.value = '';
    showKnowledgeThumbnail();
});
showKnowledgeThumbnail();
const keywordSource = document.getElementById('wis-keyword-source');
const keywordEditor = document.getElementById('wis-keyword-editor');
const keywordChips = document.getElementById('wis-keyword-chips');
const keywordDraft = document.getElementById('wis-keyword-draft');
const keywordError = document.getElementById('wis-keyword-error');
let keywordTags = [];

function parseKeywordTags(value) {
    return value.split(/[,;\r\n]+|\s+(?=#)/u).map(part => {
        const word = part.trim().replace(/[^\p{L}\p{N}_]+/gu,'_').replace(/^_+|_+$/g,'');
        return word ? '#' + word : '';
    }).filter(Boolean);
}

function renderKeywordTags() {
    keywordSource.value = keywordTags.join(', ');
    keywordChips.replaceChildren();
    keywordTags.forEach((tag,index) => {
        const chip = document.createElement('span');
        chip.className = 'wis-keyword-chip';
        const text = document.createElement('span');
        text.textContent = tag;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'wis-keyword-remove';
        remove.setAttribute('aria-label','Hapus ' + tag);
        const icon = document.createElement('i');
        icon.className = 'bx bx-x';
        remove.append(icon);
        remove.addEventListener('click', () => {
            keywordTags.splice(index,1);
            renderKeywordTags();
            keywordDraft.focus();
        });
        chip.append(text,remove);
        keywordChips.append(chip);
    });
}

function commitKeywords() {
    const next = [...keywordTags];
    const known = new Set(next.map(tag => tag.toLocaleLowerCase('id')));
    parseKeywordTags(keywordDraft.value).forEach(tag => {
        if (!known.has(tag.toLocaleLowerCase('id'))) {
            next.push(tag);
            known.add(tag.toLocaleLowerCase('id'));
        }
    });
    if (Array.from(next.join(', ')).length > 255) {
        keywordError.textContent = 'Jumlah karakter semua tagar maksimal 255.';
        keywordError.hidden = false;
        return false;
    }
    keywordTags = next;
    keywordDraft.value = '';
    keywordError.hidden = true;
    renderKeywordTags();
    return true;
}

keywordDraft.value = keywordSource.value;
keywordSource.hidden = true;
keywordEditor.hidden = false;
commitKeywords();
keywordDraft.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault();
        commitKeywords();
    }
    if (event.key === 'Backspace' && !keywordDraft.value && keywordTags.length) {
        keywordTags.pop();
        renderKeywordTags();
    }
});
keywordDraft.addEventListener('blur', commitKeywords);
keywordSource.closest('form').addEventListener('submit', event => {
    if (!commitKeywords()) {
        event.preventDefault();
        event.stopImmediatePropagation();
        keywordDraft.focus();
    }
},true);
const visibility = document.getElementById('visibility');
function updateAudience(){document.getElementById('audience-box').hidden=visibility.value!=='individual';}
visibility.addEventListener('change',updateAudience);updateAudience();
</script>
@endpush
