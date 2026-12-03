@php($accessRoles = auth()->user()->assignedRoles())
@if(count($accessRoles) > 1)
    <li class="menu-role-hint sidebar-role-access">
        <form action="{{ route('roles.switch') }}" method="POST">
            @csrf
            <label for="sidebarAccessRole" class="form-label sidebar-role-label">Akses Peran</label>
            <select id="sidebarAccessRole" name="role" class="form-select" onchange="this.form.requestSubmit()">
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
