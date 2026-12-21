(() => {
    const form = document.getElementById('wis-feed-form');
    if (!form) return;

    const wrapper = document.getElementById('wis-editor');
    const editor = document.getElementById('wis-feed-editor');
    const source = document.getElementById('wis-feed-body');
    const format = document.getElementById('wis-feed-format');
    const counter = document.getElementById('wis-editor-count');
    const heading = document.getElementById('wis-editor-heading');
    const buttons = wrapper.querySelectorAll('[data-command]');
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
        source.value = editor.innerHTML;
        const length = Array.from(editor.innerText.trim()).length;
        counter.textContent = length.toLocaleString('id-ID') + ' / 10.000 karakter';
        counter.classList.toggle('text-danger', length > 10000);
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

    editor.addEventListener('input', update);
    editor.addEventListener('paste', event => {
        event.preventDefault();
        const text = event.clipboardData.getData('text/plain');
        document.execCommand('insertText', false, text);
        update();
    });
    editor.addEventListener('drop', event => event.preventDefault());

    form.addEventListener('submit', event => {
        update();
        const length = Array.from(editor.innerText.trim()).length;
        if (!length || length > 10000) {
            event.preventDefault();
            editor.focus();
            counter.textContent = length ? 'Deskripsi melebihi 10.000 karakter.' : 'Deskripsi wajib diisi.';
            counter.classList.add('text-danger');
        }
    });

    update();

    const photo = document.getElementById('wis-feed-photo');
    const preview = document.getElementById('wis-thumbnail-preview');
    const image = document.getElementById('wis-thumbnail-image');
    let objectUrl = null;

    function clearPreview() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
        image.removeAttribute('src');
        preview.hidden = true;
    }

    photo.addEventListener('change', () => {
        clearPreview();
        photo.setCustomValidity('');
        const file = photo.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024 || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            photo.setCustomValidity('Pilih foto JPG, PNG, atau WebP dengan ukuran maksimal 5 MB.');
            photo.reportValidity();
            return;
        }
        photo.setCustomValidity('');
        objectUrl = URL.createObjectURL(file);
        image.src = objectUrl;
        preview.hidden = false;
    });

    document.getElementById('wis-thumbnail-remove').addEventListener('click', () => {
        photo.value = '';
        photo.setCustomValidity('');
        clearPreview();
    });
})();