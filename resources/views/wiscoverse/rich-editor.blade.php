    <div class="mb-3">
        <label for="wis-editor-source" class="form-label">{{ $editorLabel }} @unless($editorOptional ?? false)<span class="text-danger">*</span>@endunless</label>
        @php
            $editorLimit = $editorLimit ?? 10000;
            $oldHtml = \App\Support\WiscoverseFeedContent::html(
                (string) old($editorField, $editorInitial ?? ''),
                old($editorField.'_format', ($editorFormatted ?? false) ? 'html' : 'plain') === 'html',
                $editorSources ?? []
            );
        @endphp
        <textarea id="wis-editor-source" name="{{ $editorField }}" class="form-control" rows="7" maxlength="{{ $editorLimit }}" @required(!($editorOptional ?? false))>{{ \App\Support\WiscoverseFeedContent::text($oldHtml) }}</textarea>
        <input type="hidden" name="{{ $editorField }}_format" value="plain" id="wis-editor-format">
        <div class="wis-editor" id="wis-editor" data-limit="{{ $editorLimit }}" data-optional="{{ ($editorOptional ?? false) ? 1 : 0 }}" data-label="{{ $editorLabel }}" hidden>
            <div class="wis-editor-toolbar" role="toolbar" aria-label="Format {{ $editorLabel }}">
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
                <span class="wis-toolbar-divider" aria-hidden="true"></span>
                @unless($editorWithoutInlinePhotos ?? false)
                <button type="button" class="wis-format-button" id="wis-insert-photo" title="Sisipkan foto" aria-label="Sisipkan foto"><i class="bx bx-image-add"></i></button>
                @endunless
                <button type="button" class="wis-format-button" id="wis-insert-table" title="Sisipkan tabel" aria-label="Sisipkan tabel"><i class="bx bx-table"></i></button>
                <button type="button" class="wis-format-button" id="wis-insert-link" title="Sisipkan tautan" aria-label="Sisipkan tautan"><i class="bx bx-link"></i></button>
                <input id="wis-inline-photo-picker" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden>
            </div>
            <div id="wis-table-panel" class="wis-insert-panel" hidden>
                <div><label class="form-label" for="wis-table-rows">Baris</label><input id="wis-table-rows" type="text" inputmode="numeric" value="3" maxlength="2" class="form-control form-control-sm"></div>
                <div><label class="form-label" for="wis-table-cols">Kolom</label><input id="wis-table-cols" type="text" inputmode="numeric" value="3" maxlength="2" class="form-control form-control-sm"></div>
                <button id="wis-table-apply" type="button" class="btn btn-sm btn-success">Sisipkan</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-close-insert>Batal</button>
            </div>
            <div id="wis-link-panel" class="wis-insert-panel" hidden>
                <div class="flex-grow-1"><label for="wis-link-text" class="form-label">Teks tautan</label><input id="wis-link-text" class="form-control form-control-sm" placeholder="Teks yang ditampilkan"></div>
                <div class="flex-grow-1"><label for="wis-link-url" class="form-label">URL</label><input id="wis-link-url" class="form-control form-control-sm" placeholder="https://..." inputmode="url"></div>
                <button id="wis-link-apply" type="button" class="btn btn-sm btn-success">Sisipkan</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-close-insert>Batal</button>
            </div>
            <div id="wis-editor-notice" class="alert alert-danger mx-2 mt-2 mb-0" role="alert" hidden></div>
            <div id="wis-editor-content" class="wis-editor-area" contenteditable="true" role="textbox" aria-label="{{ $editorLabel }}" aria-multiline="true" data-placeholder="{{ $editorPlaceholder ?? 'Tuliskan pengetahuan yang ingin Anda bagikan...' }}">{!! $oldHtml !!}</div>
            <div class="wis-editor-footer"><span @if($editorWithoutInlinePhotos ?? false) hidden @endif>Foto JPG, PNG, WebP · Maks. 5 foto × 5 MB</span><span id="wis-editor-count" aria-live="polite">0 / {{ number_format($editorLimit,0,',','.') }} karakter</span></div>
        </div>
    </div>
    <div id="wis-editor-errors" class="alert alert-danger mt-3" role="alert" hidden></div>
@push('js')
<script src="{{ asset('assets/js/wiscoverse-feed-editor.js') }}?v=5"></script>
@endpush