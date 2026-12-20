(() => {
    const board = document.getElementById('learningOrder');
    if (!board) return;

    const save = document.getElementById('saveLearningOrder');
    const status = document.getElementById('learningOrderStatus');
    const snapshot = () => [...board.querySelectorAll('[data-section]')].map(section => ({
        id: Number(section.dataset.section),
        activities: [...section.querySelectorAll('[data-activity]')].map(item => Number(item.dataset.activity)),
    }));
    let saved = JSON.stringify(snapshot());
    let moving = null;
    let cue = null;
    let busy = false;
    let conflict = false;

    function showStatus(message, error = false) {
        status.textContent = message;
        status.className = 'small mb-2 ' + (error ? 'text-danger' : 'text-muted');
        status.hidden = !message;
    }

    function refresh() {
        for (const section of board.querySelectorAll('[data-section]')) {
            const count = section.querySelector('[data-builder-count]');
            if (count) count.textContent = section.querySelectorAll('[data-activity]').length + ' aktivitas';
        }
        const dirty = JSON.stringify(snapshot()) !== saved;
        save.hidden = !dirty;
        save.disabled = !dirty || busy || conflict;
        for (const button of board.querySelectorAll('[data-order-step]')) {
            const item = button.closest('[data-activity], [data-section]');
            const adjacent = button.dataset.orderStep === '-1' ? item.previousElementSibling : item.nextElementSibling;
            const selector = item.hasAttribute('data-section') ? '[data-section]' : '[data-activity]';
            button.disabled = busy || conflict || !adjacent?.matches(selector);
        }
        for (const handle of board.querySelectorAll('[data-drag-handle]')) {
            handle.draggable = !busy && !conflict;
        }
    }

    function clearCue() {
        if (!cue) return;
        cue.element.removeAttribute(cue.attribute);
        cue = null;
    }

    board.addEventListener('dragstart', event => {
        const handle = event.target.closest('[data-drag-handle]');
        if (!handle || busy || conflict) return;
        moving = handle.closest('[data-' + handle.dataset.dragHandle + ']');
        event.dataTransfer.setData('text/plain', handle.dataset.dragHandle);
        event.dataTransfer.effectAllowed = 'move';
        moving.setAttribute('data-dragging', '');
    });

    board.addEventListener('dragover', event => {
        if (!moving) return;
        clearCue();
        const section = event.target.closest('[data-section]');
        if (!section) return;
        const sectionMove = moving.hasAttribute('data-section');
        const target = sectionMove ? section : event.target.closest('[data-activity]');
        if (target === moving) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        if (target) {
            const bounds = target.getBoundingClientRect();
            const before = event.clientY < bounds.top + bounds.height / 2;
            cue = {element: target, attribute: before ? 'data-drop-before' : 'data-drop-after', before};
        } else {
            cue = {element: section.querySelector('[data-items]'), attribute: 'data-drop-list'};
        }
        cue.element.setAttribute(cue.attribute, '');
    });

    board.addEventListener('drop', event => {
        if (!moving || !cue) return;
        event.preventDefault();
        if (cue.attribute === 'data-drop-list') cue.element.append(moving);
        else if (cue.before) cue.element.before(moving);
        else cue.element.after(moving);
        moving.removeAttribute('data-dragging');
        moving = null;
        clearCue();
        showStatus('Simpan susunan untuk menerapkan perubahan.');
        refresh();
    });

    board.addEventListener('dragend', () => {
        moving?.removeAttribute('data-dragging');
        moving = null;
        clearCue();
    });

    board.addEventListener('click', event => {
        const button = event.target.closest('[data-order-step]');
        if (!button || button.disabled) return;
        const item = button.closest('[data-activity], [data-section]');
        if (button.dataset.orderStep === '-1') item.previousElementSibling.before(item);
        else item.nextElementSibling.after(item);
        showStatus('Simpan susunan untuk menerapkan perubahan.');
        refresh();
        const otherButton = button.parentElement.querySelector('[data-order-step]:not(:disabled)');
        (button.disabled ? otherButton : button)?.focus();
    });

    save.addEventListener('click', async () => {
        busy = true;
        refresh();
        showStatus('Menyimpan susunan...');
        try {
            const payload = snapshot();
            const response = await fetch(board.dataset.url, {
                method: 'PUT',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': board.dataset.csrf},
                body: JSON.stringify({version: board.dataset.version, sections: payload}),
            });
            conflict = response.status === 409;
            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                throw new Error(body.message || 'Susunan gagal disimpan. Coba lagi.');
            }
            board.dataset.version = (await response.json()).version;
            saved = JSON.stringify(payload);
            showStatus('Susunan kelas sudah disimpan.');
        } catch (error) {
            showStatus(conflict ? 'Susunan kelas sudah berubah. Muat ulang halaman untuk melihat susunan terbaru.' : error.message, true);
        } finally {
            busy = false;
            refresh();
        }
    });
    refresh();
})();
