document.querySelectorAll('[data-forum-conversation]').forEach(conversation => {
    const modal = conversation.closest('.modal');
    const list = conversation.querySelector('[data-forum-messages]');
    const form = conversation.querySelector('[data-forum-form]');
    const input = conversation.querySelector('[data-forum-input]');
    const send = conversation.querySelector('[data-forum-send]');
    const errorBox = conversation.querySelector('[data-forum-error]');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const headers = { Accept: 'application/json' };
    let active = false;
    let unavailable = false;
    let lastId = 0;
    let sending = false;
    let timer;
    let pendingLoad;

    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
    }

    function stop() {
        active = false;
        clearInterval(timer);
        pendingLoad?.abort();
        pendingLoad = null;
    }

    function closeForum() {
        unavailable = true;
        stop();
        input.disabled = true;
        send.disabled = true;
        showError('Forum pelatihan tidak tersedia.');
        conversation.dispatchEvent(new Event('forum:unavailable', { bubbles: true }));
    }

    function isUnavailable(response) {
        if (![401, 403, 404].includes(response.status)) return false;
        closeForum();
        return true;
    }

    function escapeHtml(value) {
        const element = document.createElement('div');
        element.textContent = value ?? '';
        return element.innerHTML;
    }

    function renderMessage(message) {
        const id = Number(message.id);
        if (!Number.isSafeInteger(id) || list.querySelector(`[data-message-id="${id}"]`)) return;
        list.querySelector('[data-forum-loading]')?.remove();
        list.querySelector('[data-forum-empty]')?.remove();

        const wrapper = document.createElement('div');
        wrapper.dataset.messageId = String(id);
        wrapper.className = `d-flex mb-3 ${message.mine ? 'justify-content-end' : 'justify-content-start'}`;
        const deleteButton = message.can_delete ? `
            <span data-forum-delete-controls>
                <button type="button" class="btn btn-sm p-0 ${message.mine ? 'text-white' : 'text-danger'}" data-forum-delete aria-label="Hapus pesan"><i class="bx bx-trash" aria-hidden="true"></i></button>
                <span data-forum-delete-confirm hidden>
                    <button type="button" class="btn btn-sm btn-danger py-0 px-1" data-forum-confirm>Hapus</button>
                    <button type="button" class="btn btn-sm btn-light py-0 px-1" data-forum-cancel>Batal</button>
                </span>
            </span>` : '';
        wrapper.innerHTML = `<div class="forum-message">
            <div class="small mb-1 ${message.mine ? 'text-end' : ''}"><strong>${escapeHtml(message.name)}</strong><span class="badge bg-label-secondary ms-1">${escapeHtml(message.role)}</span></div>
            <div class="p-3 rounded shadow-sm ${message.mine ? 'bg-primary text-white' : 'bg-white border'}">
                <div class="forum-message-text">${escapeHtml(message.message)}</div>
                <div class="forum-message-actions mt-2"><small class="${message.mine ? 'opacity-75' : 'text-muted'}">${escapeHtml(message.time)}</small>${deleteButton}</div>
            </div>
        </div>`;

        const later = [...list.querySelectorAll('[data-message-id]')].find(element => Number(element.dataset.messageId) > id);
        list.insertBefore(wrapper, later ?? null);
    }

    function showEmpty() {
        if (list.querySelector('[data-message-id]')) return;
        list.innerHTML = '<div class="text-center text-muted py-5" data-forum-empty><i class="bx bx-message-rounded-dots fs-1 d-block" aria-hidden="true"></i>Belum ada pesan. Mulai percakapan pertama.</div>';
    }

    async function loadMessages(initial = false) {
        if (!active || unavailable || document.hidden || pendingLoad) return;
        const request = new AbortController();
        pendingLoad = request;
        try {
            const response = await fetch(`${conversation.dataset.messagesUrl}?after_id=${initial ? 0 : lastId}`, { headers, signal: request.signal, cache: 'no-store' });
            if (!active || request.signal.aborted) return;
            if (isUnavailable(response)) return;
            if (!response.ok) throw new Error('Percakapan tidak dapat dimuat.');
            const messages = await response.json();
            if (!active || request.signal.aborted) return;
            const nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 120;
            messages.forEach(message => {
                renderMessage(message);
                lastId = Math.max(lastId, Number(message.id));
            });
            if (initial || nearBottom) list.scrollTop = list.scrollHeight;
            if (initial && !messages.length) showEmpty();
            errorBox.hidden = true;
            conversation.dispatchEvent(new Event('forum:read', { bubbles: true }));
        } catch (error) {
            if (active && error.name !== 'AbortError') showError(error.message);
        } finally {
            if (pendingLoad === request) pendingLoad = null;
        }
    }

    function start() {
        if (active || unavailable) return;
        active = true;
        lastId = 0;
        list.innerHTML = '<div class="text-center text-muted py-5" data-forum-loading><span class="spinner-border spinner-border-sm me-2"></span>Memuat percakapan...</div>';
        errorBox.hidden = true;
        loadMessages(true);
        timer = setInterval(() => loadMessages(lastId === 0), 5000);
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        const message = input.value.trim();
        if (!active || unavailable || sending || !message) return;
        sending = send.disabled = true;
        try {
            const response = await fetch(conversation.dataset.storeUrl, { method: 'POST', headers: { ...headers, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ message }) });
            if (isUnavailable(response)) return;
            if (!response.ok) throw new Error('Pesan gagal dikirim.');
            const saved = await response.json();
            if (input.value.trim() === message) input.value = '';
            if (active) {
                renderMessage(saved);
                list.scrollTop = list.scrollHeight;
                errorBox.hidden = true;
                conversation.dispatchEvent(new Event('forum:read', { bubbles: true }));
            }
        } catch (error) {
            if (active) showError(error.message);
        } finally {
            sending = false;
            send.disabled = unavailable;
            if (active && !unavailable) input.focus();
        }
    });

    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    list.addEventListener('click', async event => {
        const button = event.target.closest('button');
        const controls = button?.closest('[data-forum-delete-controls]');
        if (!active || unavailable || !controls) return;
        const confirm = controls.querySelector('[data-forum-delete-confirm]');
        const remove = controls.querySelector('[data-forum-delete]');
        if (button.matches('[data-forum-delete],[data-forum-cancel]')) {
            const open = button.matches('[data-forum-delete]');
            confirm.hidden = !open;
            remove.hidden = open;
            return;
        }
        if (!button.matches('[data-forum-confirm]')) return;
        const row = button.closest('[data-message-id]');
        button.disabled = true;
        try {
            const response = await fetch(conversation.dataset.deleteUrl.replace('__MESSAGE__', row.dataset.messageId), { method: 'DELETE', headers: { ...headers, 'X-CSRF-TOKEN': csrf } });
            if (isUnavailable(response)) return;
            if (!response.ok) throw new Error('Pesan gagal dihapus.');
            row.remove();
            showEmpty();
        } catch (error) {
            if (active) showError(error.message);
        } finally {
            button.disabled = false;
        }
    });

    if (modal) {
        modal.addEventListener('shown.bs.modal', start);
        modal.addEventListener('hide.bs.modal', stop);
    } else {
        start();
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) loadMessages(lastId === 0); });
    window.addEventListener('pagehide', stop);
    window.addEventListener('pageshow', event => { if (event.persisted && (!modal || modal.classList.contains('show'))) start(); });
});
