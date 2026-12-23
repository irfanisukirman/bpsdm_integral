(() => {
    const list = document.querySelector('[data-feed-notification-list]');
    const badge = document.querySelector('[data-notification-total]');
    if (!list || !badge) return;

    const countLabel = document.querySelector('[data-notification-count]');
    const empty = document.querySelector('[data-notification-empty]');
    const baseCount = Number(list.dataset.baseCount || 0);
    const menuBadges = document.querySelectorAll('[data-wiscoverse-menu-badge]');
    const eventId = id => Number(String(id).split('-').at(-1)) || 0;
    let latestSeen = Math.max(0,...Array.from(list.querySelectorAll('[data-notification-id]'), item => eventId(item.dataset.notificationId)));
    let pending = false;
    let timer;
    const badgeText = count => count > 99 ? '99+' : String(count);

    function entry(item) {
        const anchor = document.createElement('a');
        anchor.className = 'dropdown-item px-3 py-3 border-bottom text-wrap';
        anchor.href = item.url;
        anchor.dataset.notificationId = item.id;
        const row = document.createElement('div');
        row.className = 'd-flex gap-3';
        const avatar = document.createElement('span');
        avatar.className = 'avatar avatar-sm flex-shrink-0';
        const circle = document.createElement('span');
        circle.className = 'avatar-initial rounded-circle bg-label-success';
        const icon = document.createElement('i');
        icon.className = 'bx ' + (item.icon === 'bx-heart' ? 'bx-heart' : 'bx-comment');
        circle.append(icon);
        avatar.append(circle);
        const text = document.createElement('span');
        const title = document.createElement('span');
        title.className = 'd-block fw-semibold text-dark';
        title.textContent = item.title;
        const message = document.createElement('small');
        message.className = 'text-muted d-block';
        message.style.lineHeight = '1.35';
        message.textContent = item.message;
        text.append(title,message);
        row.append(avatar,text);
        anchor.append(row);
        return anchor;
    }

    function updateCounts(count) {
        list.dataset.feedCount = count;
        const otherTotal = baseCount + count;
        const waitingComplaint = Number(document.querySelector('[data-complaint-bell-count]')?.textContent || 0);
        const total = otherTotal + (waitingComplaint ? 1 : 0);
        badge.dataset.notificationTotal = otherTotal;
        badge.textContent = badgeText(total);
        badge.hidden = !total;
        if (countLabel) countLabel.textContent = total;
        if (empty) empty.hidden = total > 0;
        menuBadges.forEach(menu => {
            const sum = Number(menu.dataset.baseCount || 0) + count;
            menu.textContent = badgeText(sum);
            menu.hidden = !sum;
        });
    }

    function showToast(item) {
        if (!window.bootstrap?.Toast) return;
        const old = document.getElementById('wiscoverse-live-toast');
        if (old) { bootstrap.Toast.getInstance(old)?.dispose(); old.remove(); }
        const toast = document.createElement('div');
        toast.id = 'wiscoverse-live-toast';
        toast.className = 'toast position-fixed bottom-0 end-0 m-3 shadow';
        toast.style.zIndex = '1090';
        toast.setAttribute('role','status');
        toast.setAttribute('aria-live','polite');
        const header = document.createElement('div');
        header.className = 'toast-header';
        const brand = document.createElement('strong');
        brand.className = 'me-auto text-success';
        brand.textContent = 'Wiscoverse';
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close';
        close.dataset.bsDismiss = 'toast';
        close.setAttribute('aria-label','Tutup');
        header.append(brand,close);
        const body = document.createElement('div');
        body.className = 'toast-body';
        const link = document.createElement('a');
        link.href = item.url;
        link.textContent = item.message;
        body.append(link);
        toast.append(header,body);
        document.body.append(toast);
        toast.addEventListener('hidden.bs.toast', () => toast.remove(), {once:true});
        bootstrap.Toast.getOrCreateInstance(toast,{delay:5500}).show();
    }

    async function refresh() {
        if (document.hidden || pending) return;
        pending = true;
        try {
            const response = await fetch(list.dataset.endpoint,{headers:{Accept:'application/json'},cache:'no-store'});
            if (!response.ok) return;
            const data = await response.json();
            const fresh = data.items.find(item => eventId(item.id) > latestSeen);
            latestSeen = Math.max(latestSeen,...data.items.map(item => eventId(item.id)));
            list.replaceChildren(...data.items.map(entry));
            updateCounts(Number(data.count));
            if (fresh) showToast(fresh);
        } catch {
            // The next check will retry and retain the current notification display.
        } finally {
            pending = false;
        }
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            await refresh();
            schedule();
        }, 12000 + Math.random() * 3000);
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
    list.closest('.dropdown')?.addEventListener('show.bs.dropdown', refresh);
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
    schedule();
})();