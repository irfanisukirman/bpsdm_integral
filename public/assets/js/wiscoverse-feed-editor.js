(() => {
    const wrapper = document.getElementById('wis-editor');
    if (!wrapper) return;

    const form = wrapper.closest('form');
    const editor = document.getElementById('wis-editor-content');
    const source = document.getElementById('wis-editor-source');
    const format = document.getElementById('wis-editor-format');
    const limit = Number(wrapper.dataset.limit);
    const limitLabel = limit.toLocaleString('id-ID');
    const fieldLabel = wrapper.dataset.label;
    const existingImages = new Set(Array.from(editor.querySelectorAll('img[data-inline-image]'), image => image.dataset.inlineImage));
    const counter = document.getElementById('wis-editor-count');
    const heading = document.getElementById('wis-editor-heading');
    const buttons = wrapper.querySelectorAll('[data-command]');
    const imageFiles = new Map();
    const photoPicker = document.getElementById('wis-inline-photo-picker');
    const tablePanel = document.getElementById('wis-table-panel');
    const linkPanel = document.getElementById('wis-link-panel');
    const notice = document.getElementById('wis-editor-notice');
    const formErrors = document.getElementById('wis-editor-errors');
    let range = null;

    wrapper.hidden = false;
    source.hidden = true;
    source.required = false;
    format.value = 'html';

    function rememberSelection() {
        const selection = window.getSelection();
        if (selection.rangeCount && editor.contains(selection.anchorNode) && editor.contains(selection.focusNode)) {
            range = selection.getRangeAt(0).cloneRange();
        }
    }

    function restoreSelection() {
        editor.focus();
        if (range && editor.contains(range.commonAncestorContainer)) {
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
        }
    }

    function update() {
        const copy = editor.cloneNode(true);
        copy.querySelectorAll('img').forEach(image => image.removeAttribute('src'));
        source.value = copy.innerHTML;
        const length = Array.from(editor.innerText.trim()).length;
        counter.textContent = length.toLocaleString('id-ID') + ' / ' + limitLabel + ' karakter';
        counter.classList.toggle('text-danger', length > limit);
        buttons.forEach(button => {
            const command = button.dataset.command;
            if (['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList', 'justifyLeft', 'justifyCenter', 'justifyRight', 'justifyFull'].includes(command)) {
                const active = document.queryCommandState(command);
                button.classList.toggle('active', active);
                button.setAttribute('aria-pressed', String(active));
            }
        });
    }

    document.addEventListener('selectionchange', () => {
        if (editor.contains(window.getSelection()?.anchorNode)) {
            rememberSelection();
            update();
        }
    });

    buttons.forEach(button => {
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => {
            restoreSelection();
            document.execCommand(button.dataset.command, false);
            rememberSelection();
            update();
        });
    });

    heading.addEventListener('mousedown', rememberSelection);
    heading.addEventListener('change', () => {
        restoreSelection();
        document.execCommand('formatBlock', false, heading.value);
        rememberSelection();
        update();
    });

    function showNotice(message) {
        notice.textContent = message;
        notice.hidden = !message;
    }

    function closePanels() {
        tablePanel.hidden = true;
        linkPanel.hidden = true;
        showNotice('');
    }

    function insertNode(node) {
        restoreSelection();
        document.execCommand('insertHTML', false, node.outerHTML);
        rememberSelection();
        update();
    }

    function activeImageKeys() {
        return [...new Set(Array.from(editor.querySelectorAll('img[data-inline-image]'), image => image.dataset.inlineImage))]
            .filter(key => imageFiles.has(key) || existingImages.has(key));
    }

    document.querySelectorAll('#wis-insert-photo,#wis-insert-table,#wis-insert-link').forEach(button => {
        button.addEventListener('mousedown', event => event.preventDefault());
    });

    document.getElementById('wis-insert-photo')?.addEventListener('click', () => {
        rememberSelection();
        closePanels();
        photoPicker.click();
    });

    photoPicker?.addEventListener('change', () => {
        const files = Array.from(photoPicker.files);
        photoPicker.value = '';
        if (activeImageKeys().length + files.length > 5) {
            showNotice('Maksimal 5 foto dalam deskripsi.');
            return;
        }
        if (files.some(file => !['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024)) {
            showNotice('Pilih JPG, PNG, atau WebP dengan ukuran maksimal 5 MB per foto.');
            return;
        }
        showNotice('');
        files.forEach(file => {
            const key = crypto.randomUUID();
            const url = URL.createObjectURL(file);
            imageFiles.set(key, {file,url});
            const image = document.createElement('img');
            image.src = url;
            image.dataset.inlineImage = key;
            image.alt = file.name;
            const paragraph = document.createElement('p');
            paragraph.append(image);
            insertNode(paragraph);
        });
    });

    document.getElementById('wis-insert-table').addEventListener('click', () => {
        rememberSelection();
        closePanels();
        tablePanel.hidden = false;
        document.getElementById('wis-table-rows').focus();
    });

    document.getElementById('wis-table-apply').addEventListener('click', () => {
        const rows = Number(document.getElementById('wis-table-rows').value);
        const cols = Number(document.getElementById('wis-table-cols').value);
        if (!Number.isInteger(rows) || !Number.isInteger(cols) || rows < 1 || rows > 20 || cols < 1 || cols > 12) {
            showNotice('Masukkan 1–20 baris dan 1–12 kolom.');
            return;
        }
        const table = document.createElement('table');
        const body = table.createTBody();
        for (let row = 0; row < rows; row++) {
            const tr = body.insertRow();
            for (let col = 0; col < cols; col++) {
                const cell = document.createElement(row === 0 ? 'th' : 'td');
                cell.append(document.createElement('br'));
                tr.append(cell);
            }
        }
        const block = document.createElement('div');
        const next = document.createElement('p');
        next.append(document.createElement('br'));
        block.append(table,next);
        closePanels();
        insertNode(block);
    });

    document.getElementById('wis-insert-link').addEventListener('click', () => {
        rememberSelection();
        closePanels();
        linkPanel.hidden = false;
        document.getElementById('wis-link-text').value = range?.toString() || '';
        document.getElementById('wis-link-url').value = '';
        document.getElementById('wis-link-url').focus();
    });

    document.getElementById('wis-link-apply').addEventListener('click', () => {
        const raw = document.getElementById('wis-link-url').value.trim();
        let url;
        try { url = new URL(raw); }
        catch { showNotice('Masukkan tautan http:// atau https:// yang valid.'); return; }
        if (!['http:', 'https:'].includes(url.protocol)) {
            showNotice('Masukkan tautan http:// atau https:// yang valid.');
            return;
        }
        const anchor = document.createElement('a');
        anchor.href = url.href;
        anchor.textContent = document.getElementById('wis-link-text').value.trim() || raw;
        anchor.target = '_blank';
        anchor.rel = 'noopener noreferrer';
        closePanels();
        insertNode(anchor);
    });

    document.querySelectorAll('[data-close-insert]').forEach(button => {
        button.addEventListener('click', () => {
            closePanels();
            restoreSelection();
        });
    });
    editor.addEventListener('input', update);
    editor.addEventListener('paste', event => {
        event.preventDefault();
        const text = event.clipboardData.getData('text/plain');
        document.execCommand('insertText', false, text);
        update();
    });
    editor.addEventListener('drop', event => event.preventDefault());

    form.addEventListener('submit', async event => {
        if (source.disabled) return;
        update();
        const length = Array.from(editor.innerText.trim()).length;
        const keys = activeImageKeys();
        if ((wrapper.dataset.optional !== '1' && !length && !keys.length) || length > limit) {
            event.preventDefault();
            editor.focus();
            counter.textContent = length ? fieldLabel + ' melebihi ' + limitLabel + ' karakter.' : fieldLabel + ' wajib diisi.';
            counter.classList.add('text-danger');
            return;
        }
        const newKeys = keys.filter(key => imageFiles.has(key));
        if (!newKeys.length) return;

        // Upload the selected inline photos together with the article; preserve the
        // editor and its local previews if the server returns validation errors.
        event.preventDefault();
        const submit = form.querySelector('button[type="submit"]');
        if (submit.disabled) return;
        const payload = new FormData(form);
        newKeys.forEach(key => payload.append('inline_images[' + key + ']', imageFiles.get(key).file));
        submit.disabled = true;
        formErrors.hidden = true;
        try {
            const response = await fetch(form.action, {method:'POST',body:payload,headers:{Accept:'application/json'}});
            const result = await response.json();
            if (response.ok && result.redirect) {
                window.location.assign(result.redirect);
                return;
            }
            formErrors.textContent = result.errors ? Object.values(result.errors).flat().join(' ') : (result.message || 'Postingan belum berhasil disimpan.');
            formErrors.hidden = false;
        } catch {
            formErrors.textContent = 'Postingan belum berhasil disimpan. Silakan coba lagi.';
            formErrors.hidden = false;
        } finally {
            submit.disabled = false;
        }
    });

    update();

})();