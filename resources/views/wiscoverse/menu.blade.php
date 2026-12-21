<li class="menu-item {{ request()->routeIs('wiscoverse.*') ? 'active' : '' }}">
                <a href="{{ route('wiscoverse.index') }}" class="menu-link">
                    <img class="menu-icon flex-shrink-0" src="{{ asset('assets/img/icons/wiscoverse.png') }}" alt="" width="22" height="22" style="object-fit:contain">
                    <div>Wiscoverse</div>@if($menuNoticeCount('wiscoverse'))<span class="badge bg-danger rounded-pill ms-auto menu-notification-badge">{{ $menuNoticeCount('wiscoverse') }}</span>@endif
                </a>
            </li>