<a class="dropdown-item px-3 py-3 border-bottom text-wrap" href="{{ $notification['url'] }}" data-notification-id="{{ $notification['id'] }}">
    <div class="d-flex gap-3">
        <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded-circle bg-label-{{ $notification['level'] }}"><i class="bx {{ $notification['icon'] }}"></i></span></span>
        <span>
            <span class="d-block fw-semibold text-dark">{{ $notification['title'] }}</span>
            <small class="text-muted d-block" style="line-height:1.35">{{ $notification['message'] }}</small>
        </span>
    </div>
</a>