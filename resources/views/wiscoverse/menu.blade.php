<li class="menu-item {{ request()->routeIs('wiscoverse.*') ? 'active' : '' }}">
                <a href="{{ route('wiscoverse.index') }}" class="menu-link">
                    <img class="menu-icon flex-shrink-0" src="{{ asset('assets/img/icons/wiscoverse.png') }}?v=928d067c519e" alt="" width="22" height="22" style="object-fit:contain">
                    <div>Wiscoverse</div><span class="badge bg-danger rounded-pill ms-auto menu-notification-badge" data-wiscoverse-menu-badge data-base-count="{{ $menuNoticeCount('wiscoverse') }}" @if(!$menuNoticeCount('wiscoverse') && !$menuNoticeCount('wiscoverse_feed')) hidden @endif>{{ min(99,$menuNoticeCount('wiscoverse') + $menuNoticeCount('wiscoverse_feed')) }}{{ $menuNoticeCount('wiscoverse') + $menuNoticeCount('wiscoverse_feed') > 99 ? '+' : '' }}</span>
                </a>
            </li>