@php($accessRoles = auth()->user()->assignedRoles())
@if(count($accessRoles) > 1)
    <li class="px-3 py-2">
        <form action="{{ route('roles.switch') }}" method="POST">
            @csrf
            <label for="profileAccessRole" class="form-label mb-1">Akses Peran</label>
            <select id="profileAccessRole" name="role" class="form-select form-select-sm" onchange="this.form.requestSubmit()">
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
