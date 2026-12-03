@php($accessRoles = auth()->user()->assignedRoles())
@if(count($accessRoles) > 1)
    <li class="menu-role-hint px-3 pt-1 pb-3">
        <form action="{{ route('roles.switch') }}" method="POST">
            @csrf
            <label for="sidebarAccessRole" class="form-label small text-muted mb-1">Akses Peran</label>
            <select id="sidebarAccessRole" name="role" class="form-select form-select-sm" onchange="this.form.requestSubmit()">
                @foreach($accessRoles as $accessRole)
                    <option value="{{ $accessRole }}" @selected(auth()->user()->role === $accessRole)>
                        {{ \App\Support\UserRoles::LABELS[$accessRole] ?? $accessRole }}
                    </option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn btn-sm btn-primary mt-2">Ganti Peran</button></noscript>
        </form>
    </li>
@endif
