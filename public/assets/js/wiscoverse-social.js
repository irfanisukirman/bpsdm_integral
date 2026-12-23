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