@if($training->forum_enabled)
    @php($unread = app(\App\Services\NotificationCenter::class)->unreadCountForTraining(auth()->user(), $training))
    <a href="{{ route('training.forum.index', $training) }}" class="{{ ($forumHero ?? false) ? 'btn learning-forum-button' : 'btn btn-outline-primary position-relative' }}"
       data-bs-toggle="modal" data-bs-target="#learningForumModal" aria-haspopup="dialog"
       data-forum-unread-url="{{ route('training.forum.unread', $training) }}" title="Forum Pelatihan"
       aria-label="Forum Pelatihan{{ $unread ? ', '.$unread.' pesan baru' : '' }}">
        <i class="bx bx-conversation {{ ($forumHero ?? false) ? '' : 'me-1' }}" aria-hidden="true"></i>
        <span @class(['visually-hidden' => $forumHero ?? false])>Forum</span>
        <span class="badge rounded-pill bg-danger forum-unread" data-forum-unread aria-live="polite" @if(!$unread) hidden @endif>{{ $unread > 99 ? '99+' : $unread }}</span>
    </a>
    @once
        @push('css')
            <style>
                [data-forum-unread-url] > .forum-unread {
                    position:absolute; top:-5px; right:-5px; left:auto; bottom:auto; z-index:2;
                    display:inline-flex; align-items:center; justify-content:center;
                    width:auto; min-width:18px; height:18px; padding:0 3px; margin:0;
                    font-size:10px; font-weight:700; line-height:1; border:1.5px solid #fff;
                    border-radius:999px!important; box-sizing:border-box; pointer-events:none;
                }
                .forum-unread[hidden],[data-forum-unread-url][hidden]{display:none!important}
            </style>
        @endpush
        @push('js')
            <script>
                (() => {
                    document.querySelectorAll('[data-forum-unread-url]').forEach(button => {
                        const badge = button.querySelector('[data-forum-unread]');
                        const modal = document.getElementById('learningForumModal');
                        let forumOpen = false;
                        let timer, loading = false, stopped = false;
                        const updateBadge = unread => {
                            badge.textContent = unread > 99 ? '99+' : String(unread);
                            badge.hidden = unread === 0;
                            button.setAttribute('aria-label', 'Forum Pelatihan' + (unread ? `, ${unread} pesan baru` : ''));
                        };
                        const schedule = () => {
                            clearTimeout(timer);
                            if (!stopped && !forumOpen && !document.hidden) timer = setTimeout(refresh, 25000 + Math.random() * 10000);
                        };
                        async function refresh() {
                            if (loading || stopped || forumOpen || document.hidden) return;
                            loading = true;
                            try {
                                const response = await fetch(button.dataset.forumUnreadUrl, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                                if ([401, 403, 404].includes(response.status)) { stopped = true; button.hidden = true; return; }
                                if (!response.ok) return;
                                const {unread} = await response.json();
                                if (!forumOpen) updateBadge(unread);
                            } catch (_) {
                                // Retry when the next polling interval is reached.
                            } finally {
                                loading = false;
                                schedule();
                            }
                        }
                        modal?.addEventListener('show.bs.modal', () => { forumOpen = true; clearTimeout(timer); });
                        modal?.addEventListener('hidden.bs.modal', () => { forumOpen = false; refresh(); });
                        modal?.addEventListener('forum:read', () => updateBadge(0));
                        modal?.addEventListener('forum:unavailable', () => { stopped = true; button.hidden = true; clearTimeout(timer); });
                        document.addEventListener('visibilitychange', () => document.hidden ? clearTimeout(timer) : refresh());
                        window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
                        schedule();
                    });
                })();
            </script>
        @endpush
    @endonce
@endif
