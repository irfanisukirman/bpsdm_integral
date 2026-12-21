<form action="{{ route('wiscoverse.feed.store') }}" method="post" enctype="multipart/form-data" class="card card-body mb-4 wis-feed-form" id="wis-feed-form">
    @csrf
    <h5 class="mb-3">Buat Postingan Pengetahuan</h5>
    <div class="mb-3">
        <label for="wis-feed-title" class="form-label">Judul <span class="text-danger">*</span></label>
        <input id="wis-feed-title" name="title" class="form-control" placeholder="Masukkan judul pengetahuan" maxlength="255" value="{{ old('title') }}" required>
    </div>
    <div class="mb-3">
        <label for="wis-feed-body" class="form-label">Deskripsi <span class="text-danger">*</span></label>
        @php
            $oldHtml = \App\Support\WiscoverseFeedContent::html((string) old('body', ''), old('body_format') === 'html');
        @endphp
        <textarea id="wis-feed-body" name="body" class="form-control" rows="7" maxlength="10000" required>{{ \App\Support\WiscoverseFeedContent::text($oldHtml) }}</textarea>
        <input type="hidden" name="body_format" value="plain" id="wis-feed-format">
        <div class="wis-editor" id="wis-editor" hidden>
            <div class="wis-editor-toolbar" role="toolbar" aria-label="Format deskripsi">
                <select class="form-select form-select-sm" id="wis-editor-heading" aria-label="Gaya paragraf">
                    <option value="p">Paragraf</option>
                    <option value="h2">Judul 1</option>
                    <option value="h3">Judul 2</option>
                    <option value="h4">Judul 3</option>
                    <option value="blockquote">Kutipan</option>
                </select>
                <span class="wis-toolbar-divider" aria-hidden="true"></span>
                @foreach([
                    ['bold','<strong>B</strong>','Tebal'],
                    ['italic','<em>I</em>','Miring'],
                    ['underline','<u>U</u>','Garis bawah'],
                    ['strikeThrough','<s>S</s>','Coret'],
                    ['insertUnorderedList','<i class="bx bx-list-ul"></i>','Daftar butir'],
                    ['insertOrderedList','<i class="bx bx-list-ol"></i>','Daftar bernomor'],
                    ['justifyLeft','<i class="bx bx-align-left"></i>','Rata kiri'],
                    ['justifyCenter','<i class="bx bx-align-middle"></i>','Rata tengah'],
                    ['justifyRight','<i class="bx bx-align-right"></i>','Rata kanan'],
                    ['justifyFull','<i class="bx bx-align-justify"></i>','Rata kiri kanan'],
                    ['undo','<i class="bx bx-undo"></i>','Urungkan'],
                    ['redo','<i class="bx bx-redo"></i>','Ulangi'],
                    ['removeFormat','<i class="bx bx-eraser"></i>','Hapus format'],
                ] as [$command,$icon,$label])
                    <button type="button" class="wis-format-button" data-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}">{!! $icon !!}</button>
                @endforeach
            </div>
            <div id="wis-feed-editor" class="wis-editor-area" contenteditable="true" role="textbox" aria-label="Deskripsi" aria-multiline="true" data-placeholder="Tuliskan pengetahuan yang ingin Anda bagikan...">{!! $oldHtml !!}</div>
            <div class="wis-editor-footer"><span>Deskripsi artikel</span><span id="wis-editor-count" aria-live="polite">0 / 10.000 karakter</span></div>
        </div>
    </div>
    <div class="row g-3">
        <div class="col-md-6">
            <label for="wis-feed-photo" class="form-label">Thumbnail detail (opsional)</label>
            <input type="file" id="wis-feed-photo" name="photo" accept="image/png,image/jpeg,image/webp" class="form-control">
            <small class="text-muted">JPG, PNG, WebP · Maks. 5 MB</small>
            <div id="wis-thumbnail-preview" class="wis-thumbnail-preview mt-2" hidden>
                <img id="wis-thumbnail-image" alt="Pratinjau thumbnail">
                <button type="button" class="btn btn-sm btn-outline-danger mt-2" id="wis-thumbnail-remove"><i class="bx bx-x"></i> Hapus foto</button>
            </div>
        </div>
        <div class="col-md-6">
            <label for="wis-feed-knowledge" class="form-label">Tautan pengetahuan (opsional)</label>
            <select id="wis-feed-knowledge" name="knowledge_id" class="form-select">
                <option value="">Tanpa tautan</option>
                @foreach($shareable as $item)
                    <option value="{{ $item->id }}" @selected(old('knowledge_id') == $item->id)>{{ $item->title }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="wis-responsibility mt-4">
        <div class="form-check mb-0">
            <input type="checkbox" class="form-check-input" id="wis-responsibility" name="responsibility" value="1" @checked(old('responsibility')) required>
            <label class="form-check-label" for="wis-responsibility">Saya bertanggung jawab terhadap tulisan yang saya buat. <span class="text-danger">*</span></label>
        </div>
    </div>
    <div class="d-flex justify-content-end mt-3">
        <button type="submit" class="btn btn-success px-4"><i class="bx bx-save me-1"></i> Simpan</button>
    </div>
</form>
@push('js')
<script src="{{ asset('assets/js/wiscoverse-feed-editor.js') }}"></script>
@endpush