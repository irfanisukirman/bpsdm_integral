@php
    $scope = old('institution_scope', $user->institution_scope ?? ($user->institution_id ? 'province' : ''));
    if (!is_string($scope) || !isset(\App\Support\ProfileInstitution::SCOPES[$scope])) $scope = '';
    $externalOptions = \App\Support\ProfileInstitution::externalOptions($user);
@endphp
<div class="col-12 mb-3" data-profile-institution>
    <label for="institution_scope" class="form-label">Lingkup Instansi <span class="required-star">*</span></label>
    <select id="institution_scope" name="institution_scope" class="form-select" required>
        <option value="">-- Pilih Lingkup Instansi --</option>
        @foreach(\App\Support\ProfileInstitution::SCOPES as $value => $label)
            <option value="{{ $value }}" @selected($scope === $value)>{{ $label }}</option>
        @endforeach
    </select>

    @if($scope === '' && filled($user->instansi) && !$user->institution_id)
        <div class="small text-muted mt-2">Instansi sebelumnya: {{ $user->instansi }}. Pilih kembali lingkup instansi yang sesuai.</div>
    @endif
    <div class="mt-3" data-institution-scopes="province" @if($scope !== 'province') hidden @endif>
        <label for="institution_id" class="form-label">Instansi / Unit Kerja <span class="required-star">*</span></label>
        <select id="institution_id" name="institution_id" class="form-select" @if($scope === 'province') required @else disabled @endif>
            <option value="">-- Pilih Instansi --</option>
            @foreach($institutions as $institution)
                <option value="{{ $institution->id }}" @selected((string) old('institution_id', $user->institution_id) === (string) $institution->id)>{{ $institution->name }}</option>
            @endforeach
        </select>
        @include('profile.partials.institution-units')
    </div>

    <div class="mt-3" data-institution-scopes="municipality" @if($scope !== 'municipality') hidden @endif>
        <label for="institution_municipality_id" class="form-label">Kabupaten / Kota <span class="required-star">*</span></label>
        <select id="institution_municipality_id" name="institution_municipality_id" class="form-select" @if($scope === 'municipality') required @else disabled @endif>
            <option value="">-- Pilih Kabupaten / Kota --</option>
            @foreach($municipalities as $municipality)
                <option value="{{ $municipality->id }}" @selected((string) old('institution_municipality_id', $user->institution_municipality_id) === (string) $municipality->id)>{{ $municipality->name }}</option>
            @endforeach
        </select>
    </div>

    @foreach(['ministry' => 'Nama Kementerian', 'outside_province' => 'Provinsi Instansi'] as $kind => $label)
        <div class="mt-3" data-institution-scopes="{{ $kind }}" @if($scope !== $kind) hidden @endif>
            <label for="institution_external_{{ $kind }}" class="form-label">{{ $label }} <span class="required-star">*</span></label>
            <select id="institution_external_{{ $kind }}" name="institution_external_option_id" class="form-select" @if($scope === $kind) required @else disabled @endif>
                <option value="">-- Pilih {{ $label }} --</option>
                @foreach($externalOptions->where('kind', $kind) as $option)
                    <option value="{{ $option->id }}" @selected((string) old('institution_external_option_id', $user->institution_external_option_id) === (string) $option->id)>{{ $option->name }}{{ $option->is_active ? '' : ' (nonaktif)' }}</option>
                @endforeach
            </select>
        </div>
    @endforeach

    @php $manual = in_array($scope, ['municipality', 'outside_province'], true); @endphp
    <div class="mt-3" data-institution-scopes="municipality outside_province" @unless($manual) hidden @endunless>
        <label for="institution_name" class="form-label">Nama Instansi / Unit Kerja <span class="required-star">*</span></label>
        <input id="institution_name" name="institution_name" class="form-control" maxlength="255"
               value="{{ old('institution_name', !$user->institution_id && $user->institution_scope !== 'ministry' ? $user->instansi : '') }}"
               @if($manual) required @else disabled @endif>
    </div>
</div>
<script>
    (() => {
        const group = document.currentScript.previousElementSibling;
        const scope = group.querySelector('[name="institution_scope"]');
        const fields = group.querySelectorAll('[data-institution-scopes]');
        const sync = () => fields.forEach(section => {
            const active = section.dataset.institutionScopes.split(' ').includes(scope.value);
            const field = section.querySelector('select, input');
            section.hidden = !active;
            field.disabled = !active;
            field.required = active;
        });
        scope.addEventListener('change', sync);
        window.addEventListener('pageshow', sync);
        sync();
    })();
</script>
