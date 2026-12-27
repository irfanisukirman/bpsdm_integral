(() => {
    const notice = document.getElementById('wis-social-notice');
    let noticeTimer;
    function showNotice(message) {
        clearTimeout(noticeTimer);
        notice.textContent = message;
        notice.hidden = false;
        noticeTimer = setTimeout(() => { notice.hidden = true; }, 3000);
    }

    document.querySelectorAll('[data-feed-reaction]').forEach(form => {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('button');
            if (button.disabled) return;
            button.disabled = true;
            try {
                const response = await fetch(form.action, {method:'POST', body:new FormData(form), headers:{Accept:'application/json'}});
                if (!response.ok) throw new Error('Reaction failed');
                const data = await response.json();
                const like = form.dataset.feedReaction === 'like';
                button.classList.toggle('is-active', data.active);
                button.setAttribute('aria-pressed', String(data.active));
                button.querySelector('i').className = 'bx ' + (like ? (data.active ? 'bxs-heart' : 'bx-heart') : (data.active ? 'bxs-bookmark' : 'bx-bookmark'));
                button.querySelector('span').textContent = like ? (data.active ? 'Disukai' : 'Suka') : (data.active ? 'Tersimpan' : 'Simpan');
                if (like) form.closest('article').querySelector('[data-like-count]').textContent = Number(data.count).toLocaleString('id-ID');
                else {
                    document.querySelector('[data-saved-count]').textContent = Number(data.count).toLocaleString('id-ID');
                    showNotice(data.active ? 'Feed disimpan.' : 'Feed dihapus dari koleksi.');
                }
            } catch {
                showNotice('Aksi belum berhasil. Silakan coba lagi.');
            } finally {
                button.disabled = false;
            }
        });
    });

    document.querySelectorAll('[data-feed-comments]').forEach(panel => {
        const list = panel.querySelector('[data-comment-list]');
        const status = panel.querySelector('[data-comment-status]');
        const endpoint = panel.dataset.feedComments;
        const count = panel.parentElement.querySelector('[data-comment-count]');
        let loaded = panel.hasAttribute('data-comments-loaded');
        let currentUrl = endpoint;
        let latestRequest = 0;

        function message(text, error = false) {
            status.textContent = text;
            status.classList.toggle('text-danger', error);
            status.hidden = !text;
        }

        async function load(url = endpoint) {
            const requestId = ++latestRequest;
            message('Memuat komentar...');
            try {
                const response = await fetch(url, {headers:{Accept:'application/json'}});
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (requestId !== latestRequest) return;
                list.innerHTML = data.html;
                count.textContent = Number(data.count).toLocaleString('id-ID');
                currentUrl = url;
                loaded = true;
                message('');
            } catch {
                if (requestId === latestRequest) {
                    loaded = false;
                    message('Komentar belum dapat dimuat. Tutup dan buka kembali untuk mencoba lagi.', true);
                }
            }
        }

        panel.addEventListener('show.bs.collapse', () => { if (!loaded) load(); });
        panel.addEventListener('click', event => {
            const page = event.target.closest('[data-comment-page]');
            if (page) load(page.dataset.commentPage);
            const reply = event.target.closest('[data-comment-reply]');
            if (reply) {
                const form = document.getElementById(reply.getAttribute('aria-controls'));
                form.hidden = !form.hidden;
                reply.setAttribute('aria-expanded', String(!form.hidden));
                if (!form.hidden) form.querySelector('textarea').focus();
            }
        });
        panel.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.shiftKey || event.isComposing
                || !event.target.matches('[data-comment-create] textarea[name="body"]')) return;
            event.preventDefault();
            if (!event.repeat) event.target.form.requestSubmit();
        });
        panel.addEventListener('submit', async event => {
            const form = event.target;
            if (!form.matches('[data-comment-create], [data-comment-delete], [data-comment-like]')) return;
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            if (button.disabled) return;
            const input = form.querySelector('[name="body"]');
            if (input && !input.value.trim()) {
                message('Tulis komentar terlebih dahulu.', true);
                input.focus();
                return;
            }
            const original = input?.value;
            button.disabled = true;

            try {
                const response = await fetch(form.action, {method:'POST',body:new FormData(form),headers:{Accept:'application/json'}});
                if (!response.ok) {
                    const error = await response.json().catch(() => null);
                    throw new Error(error?.errors?.body?.[0] || 'Komentar belum dapat diproses. Silakan coba lagi.');
                }
                if (form.matches('[data-comment-like]')) {
                    const data = await response.json();
                    button.setAttribute('aria-pressed', String(data.active));
                    button.classList.toggle('btn-success', data.active);
                    button.classList.toggle('btn-outline-success', !data.active);
                    button.querySelector('i').className = 'bx ' + (data.active ? 'bxs-heart' : 'bx-heart');
                    button.querySelector('[data-comment-likes]').textContent = data.count;
                    message('');
                } else {
                    if (input && input.value === original) input.value = '';
                    await load(form.querySelector('[name="parent_id"]') ? currentUrl : endpoint);
                }
            } catch (error) {
                message(error.message || 'Komentar belum dapat diproses. Silakan coba lagi.', true);
            } finally {
                button.disabled = false;
            }
        });
    });

    document.querySelectorAll('[data-feed-share]').forEach(button => {
        button.addEventListener('click', async () => {
            const url = button.dataset.feedShare;
            try {
                if (navigator.share) {
                    await navigator.share({title:button.dataset.shareTitle,url});
                    return;
                }
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(url);
                } else {
                    const input = document.createElement('textarea');
                    input.value = url;
                    input.style.position = 'fixed';
                    input.style.opacity = '0';
                    document.body.appendChild(input);
                    input.select();
                    const copied = document.execCommand('copy');
                    input.remove();
                    if (!copied) throw new Error('Copy failed');
                }
                showNotice('Tautan feed disalin.');
            } catch (error) {
                if (error.name !== 'AbortError') showNotice('Tautan belum berhasil dibagikan.');
            }
        });
    });
})();